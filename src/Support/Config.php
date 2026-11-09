<?php

namespace HashtagCms\Invoice\Support;

use HashtagCms\Invoice\Exceptions\InvalidConfigurationException;
use Illuminate\Support\Arr as LaravelArr;

final class Config
{
    /**
     * Read a setting that must exist. The package never invents a value in code: a missing key
     * (typically an old published config file) fails loudly and says which key to add.
     *
     * @param array<string, mixed> $settings
     */
    public static function need(array $settings, string $key): mixed
    {
        if (! LaravelArr::has($settings, $key)) {
            throw InvalidConfigurationException::invalid(
                $key,
                'the setting is missing. Add it to config/hashtagcms-invoice.php (see the package config for its default).'
            );
        }

        return LaravelArr::get($settings, $key);
    }
}
