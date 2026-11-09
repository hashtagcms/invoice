<?php

namespace HashtagCms\Invoice\Settings;

use HashtagCms\Invoice\Contracts\SettingsStore;
use HashtagCms\Invoice\Exceptions\InvalidConfigurationException;
use HashtagCms\Invoice\Support\Arr;
use Illuminate\Contracts\Config\Repository;

/**
 * Resolves the effective settings:
 *
 *   config file  <  saved (database) settings for the site  <  profile
 *
 * Fluent setters on the builder are layered on top of this by the builder itself.
 */
final class InvoiceSettings
{
    /** @var array<int, array<string, mixed>> */
    private array $memo = [];

    public function __construct(
        private readonly Repository $config,
        private readonly SettingsStore $store,
    ) {
    }

    public function defaultSiteId(): int
    {
        return (int) $this->config->get('hashtagcms-invoice.site_id', 1);
    }

    /**
     * @return array<string, mixed>
     */
    public function resolve(?string $profile = null, ?int $siteId = null): array
    {
        $settings = $this->forSite($siteId);
        $profiles = (array) ($this->config->get('hashtagcms-invoice.profiles') ?? []);
        $default = (string) $this->config->get('hashtagcms-invoice.default_profile', 'invoice');
        $profile ??= $default;

        if (! array_key_exists($profile, $profiles) && $profile !== $default) {
            throw InvalidConfigurationException::unknown('profile', $profile, array_keys($profiles));
        }

        $settings = Arr::merge($settings, (array) ($profiles[$profile] ?? []));
        unset($settings['profiles']);

        return $settings;
    }

    /**
     * Config file + saved settings, without any profile. Used by the admin Settings form.
     *
     * @return array<string, mixed>
     */
    public function forSite(?int $siteId = null): array
    {
        $siteId ??= $this->defaultSiteId();

        return Arr::merge(
            (array) $this->config->get('hashtagcms-invoice', []),
            $this->overrides($siteId)
        );
    }

    /**
     * Saved overrides only.
     *
     * @return array<string, mixed>
     */
    public function overrides(int $siteId): array
    {
        return $this->memo[$siteId] ??= $this->store->all($siteId);
    }

    /** @return array<int, string> dotted keys the admin may save */
    public function editableKeys(): array
    {
        return array_values(array_map('strval', (array) $this->config->get('hashtagcms-invoice.settings.editable', [])));
    }

    /**
     * Save overrides. Keys outside `settings.editable` are rejected, never silently stored.
     *
     * @param array<string, mixed> $values dotted key => value (null removes the override)
     */
    public function save(int $siteId, array $values): void
    {
        $allowed = $this->editableKeys();
        foreach (array_keys($values) as $key) {
            if (! in_array($key, $allowed, true)) {
                throw InvalidConfigurationException::invalid((string) $key, 'this setting is not editable (see settings.editable)');
            }
        }

        $this->store->put($siteId, $values);
        unset($this->memo[$siteId]);
    }

    public function flush(): void
    {
        $this->memo = [];
    }
}
