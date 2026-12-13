<?php

namespace Restruct\Silverstripe\AdminTweaks\Tests\Control\SessionHandler;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Restruct\Silverstripe\AdminTweaks\Control\SessionHandler\SessionIdGuard;
use Restruct\Silverstripe\AdminTweaks\Tests\Stub\SessionProbeController;
use RuntimeException;
use SilverStripe\Control\Cookie_Backend;
use SilverStripe\Control\CookieJar;
use SilverStripe\Control\Director;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Control\Session;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Dev\SapphireTest;
use Symfony\Component\Filesystem\Filesystem;

/**
 * A request with a malformed session cookie gets a page and a fresh session instead of a 500 (admintweaks#162).
 *
 * Each case runs in its own process because PHP starts a session only once per process, and only before
 * any output: in the main PHPUnit process the progress dots count as sent headers, and Session::start()
 * would then skip session_start() and prove nothing. The request goes through Director with its real
 * middlewares (SessionMiddleware included) and the configured session save handler, as on a live site.
 *
 * PHPUnit 11 reports every isolated SapphireTest test as risky ("removed error handlers other than its
 * own"), an empty one included; that comes from the framework's test bootstrap, not from this code.
 */
class MalformedSessionCookieRequestTest extends SapphireTest
{
    protected $usesDatabase = false;

    protected static $extra_controllers = [SessionProbeController::class];

    private string $savePath;

    protected function setUp(): void
    {
        parent::setUp();
        Director::config()->merge('rules', ['session-probe-test//$Action' => SessionProbeController::class]);
        # Our own save directory: an empty session.save_path would put the files (and the handler's gc walk)
        # in the system temp dir.
        $this->savePath = sys_get_temp_dir() . '/admintweaks-session-test-' . bin2hex(random_bytes(6));
        (new Filesystem())->mkdir($this->savePath);
        ini_set('session.save_path', $this->savePath);
    }

    protected function tearDown(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        (new Filesystem())->remove($this->savePath);
        parent::tearDown();
    }

    /**
     * Cookie values as PHP hands them to the session module, so already URL-decoded
     * (`PHPSESSID=..%2F` arrives as `../`).
     */
    public static function malformedIds(): array
    {
        return [
            'too short (abc)' => ['abc'],
            'path traversal' => ['../../etc/passwd'],
            'encoded slash, decoded' => ['../'],
            # PHP itself drops an id with spaces, quotes or angle brackets before the handler sees it, so this
            # one passes without the guard too; it stays as a check that the guard does not change that.
            'markup' => ['<script>alert(1)</script>'],
            '21 characters' => [str_repeat('a', 21)],
            '257 characters' => [str_repeat('a', 257)],
            'valid characters plus a dot' => ['abcdefghijklmnopqrstuvwxyz.012345'],
        ];
    }

    #[DataProvider('malformedIds')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testMalformedSessionCookieGetsAPageAndANewSession(string $malformedId): void
    {
        $response = $this->requestWithSessionCookie($malformedId);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('ok', $response->getBody());
        $this->assertNotSame($malformedId, session_id(), 'The malformed id must not be adopted');
        $this->assertMatchesRegularExpression('/^[a-zA-Z0-9,-]{22,256}$/', session_id(), 'PHP issues a fresh id');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testExistingSessionKeepsItsId(): void
    {
        $id = str_repeat('0123456789abcdef', 2);
        # A live session: its file exists in the save path and has not expired.
        (new Filesystem())->dumpFile($this->savePath . '/sess_' . $id, 'SessionProbe|s:4:"seen";');

        $response = $this->requestWithSessionCookie($id);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame($id, session_id(), 'A real session keeps its id');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testUnknownWellFormedIdIsReplaced(): void
    {
        # Well-formed but no such session: strict mode refuses to adopt an id the server never issued
        # (PHP's session fixation defence), so the visitor gets a new one.
        $id = str_repeat('fedcba9876543210', 2);

        $response = $this->requestWithSessionCookie($id);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertNotSame($id, session_id());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testSwitchedOffTheFrameworkBehaviourIsBack(): void
    {
        # The opt-out restores the framework as it ships: the malformed id reaches read(), which throws.
        SessionIdGuard::config()->set('enabled', false);
        ini_set('session.use_strict_mode', '0');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid session ID');
        $this->requestWithSessionCookie('abc');
    }

    private function requestWithSessionCookie(string $id): HTTPResponse
    {
        $this->assertFalse(headers_sent($file, $line), "Output started at $file:$line: PHP would not start a session");
        $this->assertSame(PHP_SESSION_NONE, session_status());

        # PHP's session module reads the id from $_COOKIE; Silverstripe decides whether to start the
        # session from its cookie backend. Feed both, as a real request would.
        $_COOKIE[session_name()] = $id;
        Injector::inst()->registerService(new CookieJar([session_name() => $id]), Cookie_Backend::class);

        $request = new HTTPRequest('GET', 'session-probe-test');
        $request->setSession(new Session(null));

        return Director::singleton()->handleRequest($request);
    }
}
