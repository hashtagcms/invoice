<?php

namespace HashtagCms\Invoice\Support;

use HashtagCms\Invoice\Contracts\CurrencyResolver;
use HashtagCms\Invoice\Data\Currency;
use HashtagCms\Invoice\Exceptions\InvalidConfigurationException;

final class ConfigCurrencyResolver implements CurrencyResolver
{
    public function resolve(string $code, array $settings): Currency
    {
        $code = strtoupper(trim($code));
        $definitions = (array) ($settings['currency']['definitions'] ?? []);

        if (! isset($definitions[$code]) || ! is_array($definitions[$code])) {
            throw InvalidConfigurationException::unknown('currency', $code, array_keys($definitions));
        }

        return Currency::fromArray($code, $definitions[$code]);
    }
}
