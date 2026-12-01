<?php

declare(strict_types=1);

namespace RoxDigital\CacheInvalidation\Support;

/**
 * Which content types the addon can observe, and through which driver.
 *
 * Recording works by substituting a tracking subclass for the repository a site
 * has bound. That is only possible for classes the addon knows: Statamic's own
 * file-backed ones and statamic/eloquent-driver's. A site that binds a repository
 * of its own — or a future driver — has reads nobody records, and a page missing
 * a dependency goes stale silently.
 *
 * So an unrecognised binding is never replaced, never guessed at, and never
 * ignored: it is reported here, every cached page is then recorded as depending
 * on everything, and `doctor` says why. Invalidation keeps working, just without
 * precision, until the addon learns the class.
 */
final class Coverage
{
    /** @var array<string, string> content type => driver */
    private array $tracked = [];

    /** @var array<string, string> content type => the class that could not be tracked */
    private array $untracked = [];

    public function tracked(string $type, string $driver): void
    {
        $this->tracked[$type] = $driver;
        unset($this->untracked[$type]);
    }

    public function untracked(string $type, string $class): void
    {
        $this->untracked[$type] = $class;
        unset($this->tracked[$type]);
    }

    public function complete(): bool
    {
        return $this->untracked === [];
    }

    /**
     * @return array<string, string>
     */
    public function drivers(): array
    {
        return $this->tracked;
    }

    /**
     * @return array<string, string>
     */
    public function gaps(): array
    {
        return $this->untracked;
    }
}
