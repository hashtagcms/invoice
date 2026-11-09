<?php

namespace HashtagCms\Invoice\Exceptions;

class MissingPdfDriverException extends InvoiceException
{
    public static function library(string $driver, string $package): self
    {
        return new self("The '{$driver}' PDF driver needs the '{$package}' package. Run: composer require {$package}");
    }
}
