<?php

namespace Restruct\Silverstripe\AdminTweaks\Control\SessionHandler;

use SilverStripe\Control\SessionHandler\FileSessionHandler;

/**
 * The framework's file session handler (the framework 6.1+ default), with a malformed session id
 * refused in validateId() instead of thrown on in read() (admintweaks#162). See SessionIdGuard.
 */
class GuardedFileSessionHandler extends FileSessionHandler
{
    use GuardsSessionId;

    public function __construct()
    {
        SessionIdGuard::enableStrictMode();
    }
}
