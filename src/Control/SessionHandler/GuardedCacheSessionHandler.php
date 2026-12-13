<?php

namespace Restruct\Silverstripe\AdminTweaks\Control\SessionHandler;

use Psr\SimpleCache\CacheInterface;
use SilverStripe\Control\SessionHandler\CacheSessionHandler;

/**
 * The framework's cache session handler, with a malformed session id refused in validateId() instead of
 * thrown on in read() (admintweaks#162). See SessionIdGuard.
 */
class GuardedCacheSessionHandler extends CacheSessionHandler
{
    use GuardsSessionId;

    /**
     * Same parameter name as the parent: the framework passes the session cache by name
     * (`constructor: cache:` in its `_config/session.yml`).
     */
    public function __construct(CacheInterface $cache)
    {
        parent::__construct($cache);
        SessionIdGuard::enableStrictMode();
    }
}
