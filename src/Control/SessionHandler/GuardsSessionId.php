<?php

namespace Restruct\Silverstripe\AdminTweaks\Control\SessionHandler;

use RuntimeException;
use SensitiveParameter;

/**
 * validateId() for a subclass of a framework session handler (AbstractSessionHandler): say no to an id
 * the framework's read() would throw on, then let the parent decide (admintweaks#162).
 *
 * With `session.use_strict_mode` on (SessionIdGuard::enableStrictMode()), PHP calls validateId() before
 * read() and issues a fresh id when it returns false, so the malformed id never reaches read().
 */
trait GuardsSessionId
{
    /**
     * @inheritDoc
     * A malformed id is refused before the parent sees it: FileSessionHandler builds a file path from
     * it, which throws for an id containing `..`, and the other handlers would look it up in storage.
     */
    public function validateId(#[SensitiveParameter] string $id): bool
    {
        if (SessionIdGuard::isEnabled()) {
            # The framework's own rule (AbstractSessionHandler::checkSessionID(), the check read() runs),
            # so the guard and read() can never disagree about what is malformed.
            try {
                $this->checkSessionID($id);
            } catch (RuntimeException) {
                return false;
            }
        }
        return parent::validateId($id);
    }
}
