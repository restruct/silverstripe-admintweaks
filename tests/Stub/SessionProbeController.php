<?php

namespace Restruct\Silverstripe\AdminTweaks\Tests\Stub;

use SilverStripe\Control\Controller;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Dev\TestOnly;

/**
 * A page that writes to the session, for the malformed session cookie tests (admintweaks#162).
 */
class SessionProbeController extends Controller implements TestOnly
{
    # Matches the Director rule the test registers; without it the controller warns when it builds its own link.
    private static $url_segment = 'session-probe-test';

    public function index(): HTTPResponse
    {
        # Writing a value makes SessionMiddleware save the session, the same path a login takes.
        $this->getRequest()->getSession()->set('SessionProbe', 'seen');
        return HTTPResponse::create('ok', 200);
    }
}
