<?php

namespace Restruct\Silverstripe\AdminTweaks\Tests\Stub;

use Restruct\Silverstripe\AdminTweaks\ORM\RetryingMySQLiConnector;
use SilverStripe\Dev\TestOnly;
use Throwable;

/**
 * RetryingMySQLiConnector with its seams scripted: no real server, no real sleep, a fake clock.
 *
 * Each connect attempt takes the next entry of $script: a Throwable is thrown, null succeeds.
 * Once the script runs out, the last entry repeats (so a single exception means "always fails").
 */
class ScriptedRetryingMySQLiConnector extends RetryingMySQLiConnector implements TestOnly
{
    /** @var array<int, Throwable|null> */
    public array $script = [];

    public int $attempts = 0;

    /** @var float[] every wait asked for, in seconds */
    public array $sleeps = [];

    public float $clock = 0.0;

    /** Seconds each connect attempt takes on the fake clock. */
    public float $attemptDuration = 0.0;

    public bool $cli = true;

    protected function connectOnce($parameters, $selectDB = false): void
    {
        $index = min($this->attempts, count($this->script) - 1);
        $this->attempts++;
        $this->clock += $this->attemptDuration;
        $next = $this->script[$index] ?? null;
        if ($next instanceof Throwable) {
            throw $next;
        }
    }

    protected function sleepSeconds(float $seconds): void
    {
        $this->sleeps[] = $seconds;
        $this->clock += $seconds;
    }

    protected function now(): float
    {
        return $this->clock;
    }

    protected function isCli(): bool
    {
        return $this->cli;
    }
}
