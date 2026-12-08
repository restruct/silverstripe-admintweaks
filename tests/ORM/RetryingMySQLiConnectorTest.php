<?php

namespace Restruct\Silverstripe\AdminTweaks\Tests\ORM;

use mysqli_driver;
use mysqli_sql_exception;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use ReflectionMethod;
use Restruct\Silverstripe\AdminTweaks\ORM\RetryingMySQLiConnector;
use Restruct\Silverstripe\AdminTweaks\Tests\Stub\RecordingLogger;
use Restruct\Silverstripe\AdminTweaks\Tests\Stub\ScriptedRetryingMySQLiConnector;
use RuntimeException;
use SilverStripe\Core\Environment;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\ORM\Connect\DatabaseException;
use SilverStripe\ORM\Connect\MySQLiConnector;
use SilverStripe\ORM\DB;

/**
 * Retry of the initial database connect while the server restarts (#160).
 *
 * The retry loop runs against ScriptedRetryingMySQLiConnector (scripted failures, fake clock, no real
 * sleep); two tests at the end go through the real parent connect against a socket that does not exist.
 */
class RetryingMySQLiConnectorTest extends SapphireTest
{
    protected $usesDatabase = false;

    private RecordingLogger $logger;

    protected function setUp(): void
    {
        parent::setUp();
        # Pin the defaults the assertions below are written against, whatever a host project sets.
        RetryingMySQLiConnector::config()->set('retry_enabled', true);
        RetryingMySQLiConnector::config()->set('retry_budget_cli', 30);
        RetryingMySQLiConnector::config()->set('retry_budget_web', 3);
        RetryingMySQLiConnector::config()->set('retry_initial_delay', 0.2);
        RetryingMySQLiConnector::config()->set('retry_max_delay', 2);
        RetryingMySQLiConnector::config()->set('retry_log_level', 'notice');
        $this->logger = new RecordingLogger();
    }

    private function connector(array $script, bool $cli = true): ScriptedRetryingMySQLiConnector
    {
        $connector = new ScriptedRetryingMySQLiConnector();
        $connector->script = $script;
        $connector->cli = $cli;
        $connector->setRetryLogger($this->logger);
        return $connector;
    }

    private static function gone(int $code = 2002, string $message = 'No such file or directory'): mysqli_sql_exception
    {
        return new mysqli_sql_exception($message, $code);
    }

    private static function params(): array
    {
        return ['server' => 'localhost', 'username' => 'u', 'password' => 'p', 'database' => 'd'];
    }

    public function testInjectorResolvesTheRetryingConnector(): void
    {
        $this->assertInstanceOf(RetryingMySQLiConnector::class, Injector::inst()->create('MySQLiConnector'));
        # The framework service stays a prototype: every database gets its own connector.
        $this->assertNotSame(
            Injector::inst()->create('MySQLiConnector'),
            Injector::inst()->create('MySQLiConnector')
        );
    }

    public function testTheLiveConnectionUsesTheRetryingConnector(): void
    {
        $conn = DB::get_conn();
        if (!$conn || DB::getConfig()['type'] !== 'MySQLDatabase') {
            $this->markTestSkipped('The test database is not a MySQLDatabase');
        }
        $this->assertInstanceOf(RetryingMySQLiConnector::class, $conn->getConnector());
    }

    public function testPdoConnectorIsUntouched(): void
    {
        # Silverstripe 4 only: the MySQLPDODatabase service; gone in 5 and 6.
        if (!Injector::inst()->has('PDOConnector')) {
            $this->markTestSkipped('No PDOConnector service in this framework version');
        }
        $this->assertNotInstanceOf(RetryingMySQLiConnector::class, Injector::inst()->create('PDOConnector'));
    }

    public function testConnectsOnceWhenTheServerIsThere(): void
    {
        $connector = $this->connector([null]);
        $connector->connect(self::params());

        $this->assertSame(1, $connector->attempts);
        $this->assertSame([], $connector->sleeps);
        $this->assertSame([], $this->logger->records, 'a first-time connect logs nothing');
    }

    public function testRetriesThenSucceeds(): void
    {
        $connector = $this->connector([self::gone(2002), self::gone(2003), self::gone(1053, 'Server shutdown in progress'), null]);
        $connector->connect(self::params());

        $this->assertSame(4, $connector->attempts);
        # Backoff doubles from the initial delay.
        $this->assertEqualsWithDelta([0.2, 0.4, 0.8], $connector->sleeps, 0.0001);
    }

    public function testRecoveryLogsOneLineBelowErrorLevel(): void
    {
        $connector = $this->connector([self::gone(), self::gone(), null]);
        $connector->connect(self::params());

        $this->assertCount(1, $this->logger->records, 'exactly one line on recovery');
        $record = $this->logger->records[0];
        $this->assertSame(LogLevel::NOTICE, $record['level']);
        $this->assertNotContains(
            $record['level'],
            [LogLevel::ERROR, LogLevel::CRITICAL, LogLevel::ALERT, LogLevel::EMERGENCY, LogLevel::WARNING]
        );
        $this->assertStringContainsString('3 attempts', $record['message']);
        $this->assertStringContainsString('waited 0.6s', $record['message']);
        $this->assertStringContainsString('2002', $record['message']);
    }

    public function testLogLevelIsConfigurable(): void
    {
        RetryingMySQLiConnector::config()->set('retry_log_level', 'info');
        $connector = $this->connector([self::gone(), null]);
        $connector->connect(self::params());

        $this->assertSame(LogLevel::INFO, $this->logger->records[0]['level']);
    }

    public function testALoggerThatThrowsDoesNotBreakARecoveredConnect(): void
    {
        $connector = $this->connector([self::gone(), null]);
        $connector->setRetryLogger(new class extends RecordingLogger {
            public function log($level, $message, array $context = []): void
            {
                throw new \InvalidArgumentException('handler failure');
            }
        });
        $connector->connect(self::params());

        $this->assertSame(2, $connector->attempts);
    }

    /**
     * @return array<string, array{int}>
     */
    public static function nonRetryableCodes(): array
    {
        return [
            'access denied' => [1045],
            'unknown database' => [1049],
            'too many connections' => [1040],
            'server has gone away' => [2006],
            'syntax error' => [1064],
            'no code' => [0],
        ];
    }

    /**
     * @dataProvider nonRetryableCodes
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('nonRetryableCodes')]
    public function testNonRetryableCodeFailsAtOnce(int $code): void
    {
        $original = self::gone($code, 'error ' . $code);
        $connector = $this->connector([$original, null]);

        try {
            $connector->connect(self::params());
            $this->fail('expected the exception to propagate');
        } catch (mysqli_sql_exception $e) {
            $this->assertSame($original, $e);
        }
        $this->assertSame(1, $connector->attempts);
        $this->assertSame([], $connector->sleeps);
        $this->assertSame([], $this->logger->records);
    }

    public function testOtherExceptionsAreNotCaught(): void
    {
        $original = new RuntimeException('something else', 2002);
        $connector = $this->connector([$original, null]);

        try {
            $connector->connect(self::params());
            $this->fail('expected the exception to propagate');
        } catch (RuntimeException $e) {
            $this->assertSame($original, $e);
        }
        $this->assertSame(1, $connector->attempts);
    }

    public function testANonRetryableErrorAfterARetryableOneSurfacesAtOnce(): void
    {
        # The server came back, but now refuses the credentials: that error is the one to report.
        $denied = self::gone(1045, 'Access denied');
        $connector = $this->connector([self::gone(2002), $denied, null]);

        try {
            $connector->connect(self::params());
            $this->fail('expected the exception to propagate');
        } catch (mysqli_sql_exception $e) {
            $this->assertSame($denied, $e);
        }
        $this->assertSame(2, $connector->attempts);
    }

    public function testBudgetExhaustedRethrowsTheOriginalException(): void
    {
        $original = self::gone(2002, 'first');
        $connector = $this->connector([$original, self::gone(2002, 'second'), self::gone(2003, 'later')]);

        try {
            $connector->connect(self::params());
            $this->fail('expected the exception to propagate');
        } catch (mysqli_sql_exception $e) {
            $this->assertSame($original, $e, 'the first exception, unchanged');
        }
        $this->assertSame([], $this->logger->records, 'nothing logged when giving up');
    }

    public function testCliBudget(): void
    {
        $connector = $this->connector([self::gone()], true);
        try {
            $connector->connect(self::params());
            $this->fail('expected the exception to propagate');
        } catch (mysqli_sql_exception $e) {
        }

        $this->assertEqualsWithDelta(30.0, array_sum($connector->sleeps), 0.0001);
        # Backoff is capped at retry_max_delay.
        $this->assertLessThanOrEqual(2.0, max($connector->sleeps));
        # 0.2 + 0.4 + 0.8 + 1.6 = 3.0, then 13 waits of 2 s = 29.0, then the last 1.0: 18 waits,
        # so the first attempt plus one after each wait.
        $this->assertSame(19, $connector->attempts);
    }

    public function testWebBudget(): void
    {
        $connector = $this->connector([self::gone()], false);
        try {
            $connector->connect(self::params());
            $this->fail('expected the exception to propagate');
        } catch (mysqli_sql_exception $e) {
        }

        $this->assertEqualsWithDelta(3.0, array_sum($connector->sleeps), 0.0001);
        # 0.2 + 0.4 + 0.8 + 1.6 (the last one cut to what is left: 1.6) = 3.0
        $this->assertSame(5, $connector->attempts);
    }

    public function testBudgetsFollowConfig(): void
    {
        RetryingMySQLiConnector::config()->set('retry_budget_web', 0.5);
        $this->assertSame(0.5, $this->connector([null], false)->getRetryBudget());
        $this->assertSame(30.0, $this->connector([null], true)->getRetryBudget());
    }

    public function testSlowAttemptsCountAgainstTheBudget(): void
    {
        $connector = $this->connector([self::gone(2003)], false);
        $connector->attemptDuration = 2.0;
        try {
            $connector->connect(self::params());
            $this->fail('expected the exception to propagate');
        } catch (mysqli_sql_exception $e) {
        }

        # 2.0 (attempt) + 0.2 (wait) + 2.0 (attempt) = 4.2 > 3: stop after the second attempt.
        $this->assertSame(2, $connector->attempts);
        $this->assertEqualsWithDelta([0.2], $connector->sleeps, 0.0001);
    }

    public function testDisabledConnectsExactlyOnce(): void
    {
        RetryingMySQLiConnector::config()->set('retry_enabled', false);
        $original = self::gone(2002);
        $connector = $this->connector([$original, null]);

        try {
            $connector->connect(self::params());
            $this->fail('expected the exception to propagate');
        } catch (mysqli_sql_exception $e) {
            $this->assertSame($original, $e);
        }
        $this->assertSame(1, $connector->attempts);
        $this->assertSame([], $connector->sleeps);
    }

    public function testZeroBudgetConnectsExactlyOnce(): void
    {
        RetryingMySQLiConnector::config()->set('retry_budget_cli', 0);
        $connector = $this->connector([self::gone(2002), null]);

        $this->expectException(mysqli_sql_exception::class);
        try {
            $connector->connect(self::params());
        } finally {
            $this->assertSame(1, $connector->attempts);
        }
    }

    public function testAZeroDelayDoesNotSpin(): void
    {
        RetryingMySQLiConnector::config()->set('retry_initial_delay', 0);
        RetryingMySQLiConnector::config()->set('retry_max_delay', 0);
        $connector = $this->connector([self::gone()], false);
        try {
            $connector->connect(self::params());
        } catch (mysqli_sql_exception $e) {
        }

        $this->assertGreaterThan(0.0, min($connector->sleeps));
        $this->assertSame(61, $connector->attempts, '3 s in 50 ms steps');
    }

    public function testQueriesAreNeverRetried(): void
    {
        # Only connect() is overridden; every query path is the framework's own.
        foreach (['query', 'preparedQuery', 'selectDatabase'] as $method) {
            $this->assertSame(
                MySQLiConnector::class,
                (new ReflectionMethod(RetryingMySQLiConnector::class, $method))->getDeclaringClass()->getName(),
                $method
            );
        }
    }

    /**
     * Real parent connect, default mysqli report mode (exceptions): a socket that does not exist is
     * a real 2002, retried until the budget is used up, and the original exception comes back.
     */
    public function testRealConnectToAMissingSocketIsRetried(): void
    {
        $this->assertRealMissingSocketRetried(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT, mysqli_sql_exception::class);
    }

    /**
     * Same with mysqli_report(MYSQLI_REPORT_OFF): the parent then throws a DatabaseException with no
     * code, and the code is read from the mysqli connection instead.
     */
    public function testRealConnectWithReportingOffIsRetried(): void
    {
        $this->assertRealMissingSocketRetried(MYSQLI_REPORT_OFF, DatabaseException::class);
    }

    private function assertRealMissingSocketRetried(int $reportMode, string $expectedClass): void
    {
        if (!function_exists('mysqli_init')) {
            $this->markTestSkipped('ext-mysqli is not loaded');
        }
        RetryingMySQLiConnector::config()->set('retry_budget_cli', 0.3);
        RetryingMySQLiConnector::config()->set('retry_initial_delay', 0.1);

        # Counts attempts but keeps the real parent connect, real clock and real sleep.
        $connector = new class extends RetryingMySQLiConnector {
            public int $attempts = 0;

            protected function connectOnce($parameters, $selectDB = false): void
            {
                $this->attempts++;
                parent::connectOnce($parameters, $selectDB);
            }
        };
        $connector->setRetryLogger($this->logger);

        # Restore exactly what was there: setEnv() alone would leave the key behind.
        $envBackup = Environment::getVariables()['env'];
        $oldReportMode = (new mysqli_driver())->report_mode;
        mysqli_report($reportMode);
        # With reporting off, real_connect() also raises a PHP warning for each failed attempt.
        set_error_handler(static fn (int $errno, string $errstr): bool => str_contains($errstr, 'real_connect'), E_WARNING);
        Environment::setEnv('SS_DATABASE_SOCKET', '/nonexistent-' . bin2hex(random_bytes(4)) . '/mysqld.sock');
        try {
            $connector->connect(['server' => 'localhost', 'username' => 'u', 'password' => 'p']);
            $this->fail('expected the exception to propagate');
        } catch (mysqli_sql_exception | DatabaseException $e) {
            $this->assertInstanceOf($expectedClass, $e);
        } finally {
            Environment::setVariables(['env' => $envBackup]);
            mysqli_report($oldReportMode);
            restore_error_handler();
        }

        $this->assertGreaterThan(1, $connector->attempts, 'retried');
        $this->assertSame([], $this->logger->records);
    }
}
