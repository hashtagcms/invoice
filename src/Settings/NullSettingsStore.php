<?php

namespace HashtagCms\Invoice\Settings;

use HashtagCms\Invoice\Contracts\SettingsStore;

/** No database overrides: only the config file (and profiles) apply. */
final class NullSettingsStore implements SettingsStore
{
    public function all(int $siteId): array
    {
        return [];
    }

    public function put(int $siteId, array $values): void
    {
    }

    public function forget(int $siteId, string $key): void
    {
    }
}
