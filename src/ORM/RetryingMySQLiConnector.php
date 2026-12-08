<?php

namespace Restruct\Silverstripe\AdminTweaks\ORM;

use mysqli;
use mysqli_sql_exception;
use Psr\Log\LoggerInterface;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\ORM\Connect\DatabaseException;
use SilverStripe\ORM\Connect\MySQLiConnector;
use Throwable;

/**
 * MySQLi connector that retries the initial connect for a short while when the database server is
 * not there (restarting), instead of failing the request or CLI run at once.
 *
 * Registered over the framework's `MySQLiConnector` Injector service in `_config/database.yml`.
 *
 * Only `connect()` is retried, and only on the "server not there" error codes in RETRYABLE_CODES.
 * A failed query is never retried or replayed: transactions, locks and session state are lost with
 * the connection, so recovering from a connection that drops mid-run belongs to the code that runs
 * the work (for queued jobs: ReconnectsAfterDbGoneAway in restruct/silverstripe-queuedjobs-enhancements).
 *
 * Repeating connect() is safe: nothing has been sent to the server yet, and the parent creates a
 * new mysqli object on every call.
 *
 * Time budget, per SAPI: when it is used up the FIRST exception is rethrown unchanged, so a real
 * outage is reported exactly as without this class. A recovered connect logs one line at
 * `retry_log_level` (notice by default: below the usual error-mail and Sentry thresholds).
 */
class RetryingMySQLiConnector extends MySQLiConnector
{
    /**
     * mysqli / server error codes that mean "the server is not (yet) accepting connections":
     * 2002 = cannot connect through the socket (socket file missing while the server restarts),
     * 2003 = cannot connect to the TCP port (connection refused),
     * 1053 = server shutdown in progress.
     *
     * Deliberately NOT retried, and not configurable: 1045 (access denied) and 1049 (unknown
     * database) will not fix themselves, and 1040 (too many connections) gets worse when every
     * waiting process keeps knocking.
     */
    public const RETRYABLE_CODES = [2002, 2003, 1053];

    /**
     * @config
     * @var bool Set to false to connect exactly once, as the framework connector does.
     */
    private static $retry_enabled = true;

    /**
     * @config
     * @var float|int Seconds to keep retrying in a CLI process (cron, sake, queue runner). Nothing
     * waits on these but the process itself, so a longer budget is fine.
     */
    private static $retry_budget_cli = 30;

    /**
     * @config
     * @var float|int Seconds to keep retrying in a web request. Keep this short: a waiting request
     * holds a PHP-FPM worker, and a server that is really down would otherwise fill the pool.
     */
    private static $retry_budget_web = 3;

    /**
     * @config
     * @var float|int Seconds to wait before the first retry; doubled after every failed attempt.
     * Never less than 0.05, so a zero here cannot turn the loop into a busy spin.
     */
    private static $retry_initial_delay = 0.2;

    /**
     * @config
     * @var float|int Upper limit, in seconds, for a single wait between two attempts.
     */
    private static $retry_max_delay = 2;

    /**
     * @config
     * @var string PSR-3 level of the one line logged after a recovered connect.
     */
    private static $retry_log_level = 'notice';

    /**
     * @var LoggerInterface|null Logger for the recovery line; the default logger when not set.
     */
    protected $retryLogger = null;

    /**
     * Connect, retrying for at most the SAPI's time budget while the server is not there.
     *
     * @param array $parameters
     * @param bool $selectDB
     */
    public function connect($parameters, $selectDB = false)
    {
        $budget = $this->getRetryBudget();
        if (!static::config()->get('retry_enabled') || $budget <= 0) {
            $this->connectOnce($parameters, $selectDB);
            return;
        }

        $start = $this->now();
        # A floor of 50 ms keeps a zero delay from turning the loop into a busy spin.
        $delay = max(0.05, (float) static::config()->get('retry_initial_delay'));
        $maxDelay = max($delay, (float) static::config()->get('retry_max_delay'));
        $attempts = 0;
        $waited = 0.0;
        $firstException = null;
        $firstCode = null;

        while (true) {
            $attempts++;
            try {
                $this->connectOnce($parameters, $selectDB);
            } catch (mysqli_sql_exception | DatabaseException $e) {
                $code = $this->getRetryableCode($e);
                if ($code === null) {
                    # Not a "server not there" error: surface it at once. When an earlier attempt
                    # did fail on a retryable code, this newer error is the one that describes the
                    # server as it is now (for example access denied once it is back up).
                    throw $e;
                }
                if ($firstException === null) {
                    $firstException = $e;
                    $firstCode = $code;
                }

                # The time the attempts themselves take counts against the budget too: slow attempts
                # (a TCP connect that times out) use the budget up instead of adding to it. A single
                # attempt is still bounded only by mysqli's own connect timeout.
                $remaining = $budget - ($this->now() - $start);
                # Less than a millisecond left counts as nothing left (float sums of the waits).
                if ($remaining < 0.001) {
                    # Budget used up: report the outage exactly as the framework connector would.
                    throw $firstException;
                }

                $wait = min($delay, $remaining);
                $this->sleepSeconds($wait);
                $waited += $wait;
                $delay = min($delay * 2, $maxDelay);
                continue;
            }

            if ($attempts > 1) {
                $this->logRecovery($attempts, $waited, $this->now() - $start, $firstCode, $firstException);
            }
            return;
        }
    }

    /**
     * The time budget in seconds for the current SAPI.
     */
    public function getRetryBudget(): float
    {
        $key = $this->isCli() ? 'retry_budget_cli' : 'retry_budget_web';
        return max(0.0, (float) static::config()->get($key));
    }

    /**
     * @param LoggerInterface|null $logger
     * @return $this
     */
    public function setRetryLogger(?LoggerInterface $logger)
    {
        $this->retryLogger = $logger;
        return $this;
    }

    public function getRetryLogger(): LoggerInterface
    {
        return $this->retryLogger ?: Injector::inst()->get(LoggerInterface::class);
    }

    /**
     * The retryable error code of a failed connect, or null when it must not be retried.
     */
    protected function getRetryableCode(Throwable $e): ?int
    {
        if ($e instanceof mysqli_sql_exception) {
            $code = (int) $e->getCode();
        } elseif ($this->dbConn instanceof mysqli) {
            # mysqli_report(MYSQLI_REPORT_OFF): real_connect() does not throw, and the parent
            # turns connect_error into a DatabaseException that carries no code of its own.
            $code = (int) $this->dbConn->connect_errno;
        } else {
            return null;
        }

        return in_array($code, static::RETRYABLE_CODES, true) ? $code : null;
    }

    /**
     * Seam: one plain connect attempt.
     *
     * @param array $parameters
     * @param bool $selectDB
     */
    protected function connectOnce($parameters, $selectDB = false): void
    {
        parent::connect($parameters, $selectDB);
    }

    /**
     * Seam: wait between two attempts.
     */
    protected function sleepSeconds(float $seconds): void
    {
        if ($seconds > 0) {
            usleep((int) round($seconds * 1000000));
        }
    }

    /**
     * Seam: monotonic time in seconds.
     */
    protected function now(): float
    {
        return hrtime(true) / 1e9;
    }

    /**
     * Seam: whether this process is a CLI process (cron, sake, queue runner) rather than a web request.
     */
    protected function isCli(): bool
    {
        return in_array(PHP_SAPI, ['cli', 'phpdbg'], true);
    }

    /**
     * One line after a recovered connect. Never lets the logger break a connection that works:
     * a handler that throws (for example a Sentry handler without request context in CLI) is ignored.
     */
    protected function logRecovery(
        int $attempts,
        float $waited,
        float $elapsed,
        ?int $firstCode,
        ?Throwable $firstException
    ): void {
        try {
            $this->getRetryLogger()->log(
                (string) static::config()->get('retry_log_level'),
                sprintf(
                    'Database connection recovered after %d attempts (waited %.1fs, %.1fs in all; first error %d: %s)',
                    $attempts,
                    $waited,
                    $elapsed,
                    (int) $firstCode,
                    $firstException ? $firstException->getMessage() : ''
                ),
                [
                    'attempts' => $attempts,
                    'waited' => round($waited, 3),
                    'elapsed' => round($elapsed, 3),
                    'code' => $firstCode,
                ]
            );
        } catch (Throwable $e) {
            # Logging is a courtesy here; the connection itself is fine.
        }
    }
}
