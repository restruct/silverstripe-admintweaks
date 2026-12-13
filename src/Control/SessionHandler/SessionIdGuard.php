<?php

namespace Restruct\Silverstripe\AdminTweaks\Control\SessionHandler;

use SilverStripe\Core\Config\Configurable;

/**
 * Switch and strict-mode helper for the session id guard (admintweaks#162).
 *
 * Since framework 6.1 the session save handlers (FileSessionHandler by default) throw
 * `RuntimeException('Invalid session ID')` from read() for an id outside the PHP session id format
 * (AbstractSessionHandler::checkSessionID()). PHP hands read() whatever the visitor's cookie holds, so a
 * cookie such as `PHPSESSID=abc` from a bot or scanner made every page an HTTP 500 and an error mail.
 *
 * The fix has two parts, and both are needed:
 *  - `session.use_strict_mode = 1`, so PHP asks the handler's validateId() about a cookie id before using
 *    it, and issues a fresh id when the answer is no. PHP's default is 0, in which case validateId() is
 *    never called.
 *  - The Guarded*SessionHandler subclasses, whose validateId() says no to an id the framework's
 *    checkSessionID() refuses, before the parent touches it. The framework's own FileSessionHandler::validateId()
 *    builds a file path from the raw id first, so an id with `..` throws there too.
 *
 * The subclasses replace the framework classes behind their Injector services in `_config/session.yml`.
 * Set `enabled: false` to get the framework's behaviour back without touching that config.
 */
class SessionIdGuard
{
    use Configurable;

    /**
     * @config
     * @var bool Set to false to leave session ids and `session.use_strict_mode` to the framework and PHP.
     */
    private static $enabled = true;

    public static function isEnabled(): bool
    {
        return (bool) static::config()->get('enabled');
    }

    /**
     * Turn on `session.use_strict_mode` for this request, so PHP calls validateId() on a cookie id.
     *
     * Called from the guarded handlers' constructors. Session::start() creates the handler through
     * Session::getSaveHandler() right before session_start(), so this runs only when a session with one
     * of these handlers is about to start, and never for a project on PHP's own handler
     * (`Session.save_handler: null`).
     *
     * An `ini_set()` from code is all that is needed: PHP reads the setting when the session starts.
     * Distribution php.ini files set `session.use_strict_mode = 0` explicitly, so a 0 here cannot be told
     * apart from a deliberate choice; a project that wants strict mode off sets `enabled: false`.
     *
     * @return bool True when strict mode is on after the call.
     */
    public static function enableStrictMode(): bool
    {
        if (!static::isEnabled()) {
            return false;
        }
        if (filter_var(ini_get('session.use_strict_mode'), FILTER_VALIDATE_BOOLEAN)) {
            return true;
        }
        # PHP refuses (with a warning) to change session ini settings while a session is active or once
        # output has started. Neither is the case in Session::start(), but the handler can also be
        # created elsewhere (DbBuildSessionExtension in a `sake db:build`): leave the setting alone then.
        if (session_status() === PHP_SESSION_ACTIVE || headers_sent()) {
            return false;
        }
        return ini_set('session.use_strict_mode', '1') !== false;
    }
}
