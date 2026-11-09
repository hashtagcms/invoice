<?php

namespace HashtagCms\Invoice\Exceptions;

class InvalidConfigurationException extends InvoiceException
{
    public static function unknown(string $what, string $name, array $known = []): self
    {
        $hint = $known ? ' Known: ' . implode(', ', $known) . '.' : '';

        return new self("Unknown {$what} '{$name}'.{$hint}");
    }

    public static function invalid(string $key, string $reason): self
    {
        return new self("Invalid configuration for '{$key}': {$reason}");
    }
}
