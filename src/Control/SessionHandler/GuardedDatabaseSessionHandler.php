<?php

namespace Restruct\Silverstripe\AdminTweaks\Control\SessionHandler;

use SilverStripe\Control\SessionHandler\DatabaseSessionHandler;

/**
 * The framework's database session handler, with a malformed session id refused in validateId() instead
 * of thrown on in read() (admintweaks#162). See SessionIdGuard.
 *
 * Still a DatabaseSessionHandler, so DbBuildSessionExtension builds its table as before, and its
 * `table_name` config is inherited.
 */
class GuardedDatabaseSessionHandler extends DatabaseSessionHandler
{
    use GuardsSessionId;

    public function __construct()
    {
        SessionIdGuard::enableStrictMode();
    }
}
