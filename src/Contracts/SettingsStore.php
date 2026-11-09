<?php

namespace HashtagCms\Invoice\Contracts;

/**
 * Per-site setting overrides (the admin Settings page writes through this).
 */
interface SettingsStore
{
    /** @return array<string, mixed> nested overrides for the site */
    public function all(int $siteId): array;

    /**
     * Save overrides.
     *
     * @param array<string, mixed> $values dotted key => value
     */
    public function put(int $siteId, array $values): void;

    /** Remove one override (falls back to the config file). */
    public function forget(int $siteId, string $key): void;
}
