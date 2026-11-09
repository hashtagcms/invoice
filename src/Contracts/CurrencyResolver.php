<?php

namespace HashtagCms\Invoice\Contracts;

use HashtagCms\Invoice\Data\Currency;

interface CurrencyResolver
{
    /**
     * @param array<string, mixed> $settings resolved settings (reads currency.definitions)
     */
    public function resolve(string $code, array $settings): Currency;
}
