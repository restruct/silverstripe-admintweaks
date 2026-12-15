<?php

namespace Restruct\Silverstripe\AdminTweaks\Tests\Control\SessionHandler;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Restruct\Silverstripe\AdminTweaks\Control\SessionHandler\GuardedCacheSessionHandler;
use Restruct\Silverstripe\AdminTweaks\Control\SessionHandler\GuardedDatabaseSessionHandler;
use Restruct\Silverstripe\AdminTweaks\Control\SessionHandler\GuardedFileSessionHandler;
use Restruct\Silverstripe\AdminTweaks\Control\SessionHandler\SessionIdGuard;
use SessionUpdateTimestampHandlerInterface;
use SilverStripe\Control\Session;
use SilverStripe\Control\SessionHandler\CacheSessionHandler;
use SilverStripe\Control\SessionHandler\DatabaseSessionHandler;
use SilverStripe\Control\SessionHandler\FileSessionHandler;
use SilverStripe\Core\Cache\CacheFactory;
use SilverStripe\Core\Environment;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Dev\SapphireTest;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Psr16Cache;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The session id guard on the framework's session save handlers (admintweaks#162).
 *
 * The guarded handlers' validateId() refuses an id the framework's read() would throw on, so PHP in
 * strict mode issues a fresh id instead of the request ending in a 500. The request-level proof is in
 * MalformedSessionCookieRequestTest.
 */
class SessionIdGuardTest extends SapphireTest
{
    # The database handler's "valid id" case reads its own table.
    protected $usesDatabase = true;

    private string $savePath;

    private string|false $strictModeBefore;

    protected function setUp(): void
    {
        parent::setUp();
        # Constructing a guarded handler turns strict mode on for the process: put it back afterwards.
        $this->strictModeBefore = ini_get('session.use_strict_mode');
        # Pin the default the assertions are written against, whatever a host project sets.
        SessionIdGuard::config()->set('enabled', true);
        $this->savePath = sys_get_temp_dir() . '/admintweaks-session-guard-' . bin2hex(random_bytes(6));
        (new Filesystem())->mkdir($this->savePath);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->savePath);
        if ($this->strictModeBefore !== false && session_status() !== PHP_SESSION_ACTIVE) {
            ini_set('session.use_strict_mode', $this->strictModeBefore);
        }
        parent::tearDown();
    }

    public static function malformedIds(): array
    {
        return [
            'too short' => ['abc'],
            'path traversal' => ['../../etc/passwd'],
            'encoded slash, as sent' => ['..%2F'],
            'encoded slash, decoded' => ['../'],
            'markup' => ['<script>alert(1)</script>'],
            'empty' => [''],
            '21 characters' => [str_repeat('a', 21)],
            '257 characters' => [str_repeat('a', 257)],
            'valid characters plus a dot' => ['abcdefghijklmnopqrstuvwxyz.012345'],
            'null byte' => ["abcdefghijklmnopqrstuvwxyz\0" . '012345'],
        ];
    }

    #[DataProvider('malformedIds')]
    public function testFileHandlerRefusesMalformedId(string $id): void
    {
        $this->assertFalse($this->openedFileHandler()->validateId($id));
    }

    #[DataProvider('malformedIds')]
    public function testCacheHandlerRefusesMalformedId(string $id): void
    {
        # The id never reaches the cache: it is refused before the parent's has() lookup.
        $this->assertFalse($this->cacheHandler()->validateId($id));
    }

    #[DataProvider('malformedIds')]
    public function testDatabaseHandlerRefusesMalformedId(string $id): void
    {
        $this->assertFalse((new GuardedDatabaseSessionHandler())->validateId($id));
    }

    public function testFileHandlerDefersAWellFormedIdToTheParent(): void
    {
        $id = str_repeat('0123456789abcdef', 2);
        $handler = $this->openedFileHandler();

        # No session file yet: the parent says no.
        $this->assertFalse($handler->validateId($id));

        # A live session file: the parent says yes.
        (new Filesystem())->dumpFile($this->savePath . '/' . FileSessionHandler::SESSION_FILE_PREFIX . $id, '');
        $this->assertTrue($handler->validateId($id));
    }

    public function testCacheHandlerDefersAWellFormedIdToTheParent(): void
    {
        $id = str_repeat('0123456789abcdef', 2);
        $handler = $this->cacheHandler();

        $this->assertFalse($handler->validateId($id));
        $handler->write($id, 'data');
        $this->assertTrue($handler->validateId($id));
    }

    public function testDatabaseHandlerDefersAWellFormedIdToTheParent(): void
    {
        $id = str_repeat('0123456789abcdef', 2);
        $handler = new GuardedDatabaseSessionHandler();
        $handler->requireTable();

        $this->assertFalse($handler->validateId($id));
        $handler->write($id, 'data');
        $this->assertTrue($handler->validateId($id));
    }

    public function testInjectorResolvesTheGuardedHandlers(): void
    {
        # The framework's session cache service is built by the factory named in this env var; a site that
        # uses the cache handler sets it. Any factory will do here.
        $factoryBefore = Environment::getEnv('SS_SESSION_CACHE_FACTORY');
        Environment::setEnv('SS_SESSION_CACHE_FACTORY', CacheFactory::class);
        try {
            $this->assertGuardedServices();
        } finally {
            Environment::setEnv('SS_SESSION_CACHE_FACTORY', $factoryBefore);
        }
    }

    private function assertGuardedServices(): void
    {
        $this->assertInstanceOf(GuardedFileSessionHandler::class, Injector::inst()->get(FileSessionHandler::class));
        # The framework's constructor argument (its session cache) still reaches the subclass.
        $this->assertInstanceOf(GuardedCacheSessionHandler::class, Injector::inst()->get(CacheSessionHandler::class));
        $this->assertInstanceOf(GuardedDatabaseSessionHandler::class, Injector::inst()->get(DatabaseSessionHandler::class));
    }

    public function testDefaultSaveHandlerIsTheGuardedFileHandler(): void
    {
        if (Environment::getEnv('SS_SESSION_SAVE_HANDLER_CLASS')) {
            $this->markTestSkipped('SS_SESSION_SAVE_HANDLER_CLASS overrides Session.save_handler on this host');
        }
        Session::config()->set('save_handler', FileSessionHandler::class);
        $this->assertInstanceOf(GuardedFileSessionHandler::class, Session::getSaveHandler());
    }

    public function testGuardedHandlersStayFrameworkHandlers(): void
    {
        # Code that checks for the framework class (DbBuildSessionExtension uses is_a) keeps working.
        $this->assertInstanceOf(FileSessionHandler::class, new GuardedFileSessionHandler());
        $this->assertInstanceOf(CacheSessionHandler::class, $this->cacheHandler());
        $this->assertInstanceOf(DatabaseSessionHandler::class, new GuardedDatabaseSessionHandler());
        $this->assertInstanceOf(SessionUpdateTimestampHandlerInterface::class, new GuardedFileSessionHandler());
    }

    public function testSwitchedOffTheParentDecidesAlone(): void
    {
        SessionIdGuard::config()->set('enabled', false);

        # The framework's own validateId() builds the file path first, so `..` throws there.
        # No longer from framework 6.3.18 on: silverstripe-framework#12131 (merged upstream, from this
        # module's #162 work) makes the framework's validateId() return false for a malformed id
        # instead of throwing. So the switched-off guard is checked against what the framework's
        # handler itself answers for the same id, on whichever framework version is installed.
        # (From 6.3.18 on both answer false, so for the file handler this no longer tells "off" from
        # "on"; before 6.3.18 it still does, as the guard answers false where the framework throws.)
        // $this->expectException(InvalidArgumentException::class);
        // $this->openedFileHandler()->validateId('../../etc/passwd');
        $id = '../../etc/passwd';
        $parent = new FileSessionHandler();
        $parent->open($this->savePath, 'PHPSESSID');

        $this->assertSame(
            $this->validateIdOutcome($parent, $id),
            $this->validateIdOutcome($this->openedFileHandler(), $id),
            'Switched off, the guarded handler must answer exactly as the framework handler does'
        );
    }

    /**
     * What validateId() did: its return value, or the class of the exception it threw.
     */
    private function validateIdOutcome(FileSessionHandler $handler, string $id): string
    {
        try {
            return var_export($handler->validateId($id), true);
        } catch (InvalidArgumentException $e) {
            return InvalidArgumentException::class;
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testConstructingAGuardedHandlerTurnsOnStrictMode(): void
    {
        # In its own process: nothing has been output yet, so PHP still accepts session ini changes.
        ini_set('session.use_strict_mode', '0');
        new GuardedFileSessionHandler();
        $this->assertSame('1', ini_get('session.use_strict_mode'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testSwitchedOffStrictModeIsLeftAlone(): void
    {
        ini_set('session.use_strict_mode', '0');
        SessionIdGuard::config()->set('enabled', false);
        new GuardedFileSessionHandler();
        $this->assertSame('0', ini_get('session.use_strict_mode'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testStrictModeIsLeftAloneWhileASessionIsActive(): void
    {
        # PHP refuses a session ini change (with a warning) while a session is active, so the guard does
        # not try; the same check covers output already sent.
        ini_set('session.use_strict_mode', '0');
        ini_set('session.save_path', $this->savePath);
        session_start();
        $this->assertFalse(SessionIdGuard::enableStrictMode());
        $this->assertSame('0', ini_get('session.use_strict_mode'));
        session_write_close();
    }

    private function openedFileHandler(): GuardedFileSessionHandler
    {
        $handler = new GuardedFileSessionHandler();
        # open() sets the save path; the parent's validateId() reads it (a typed property, unset before open()).
        $handler->open($this->savePath, 'PHPSESSID');
        return $handler;
    }

    private function cacheHandler(): GuardedCacheSessionHandler
    {
        return new GuardedCacheSessionHandler(new Psr16Cache(new ArrayAdapter()));
    }
}
