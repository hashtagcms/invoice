<?php

namespace HashtagCms\Invoice\Exceptions;

use RuntimeException;

class InvoiceException extends RuntimeException
{
    public static function finalized(): self
    {
        return new self('This invoice has already been finalised (a serial number was issued); it can no longer be changed. Create a new builder with Invoices::make().');
    }

    public static function negativeTotal(string $total): self
    {
        return new self("The invoice total is negative ({$total}). Enable calculation.allow_negative_totals (e.g. use the credit_note profile) to allow this.");
    }

    public static function currencyMismatch(string $a, string $b): self
    {
        return new self("Cannot combine amounts in different currencies ({$a} and {$b}).");
    }

    public static function notNumeric(string $what, mixed $value): self
    {
        $shown = is_scalar($value) ? (string) $value : gettype($value);

        return new self("{$what} must be numeric, got '{$shown}'.");
    }

    public static function duplicateSerial(string $serial): self
    {
        return new self("An invoice with serial number '{$serial}' already exists for this site.");
    }

    public static function tableMissing(string $table): self
    {
        return new self("The '{$table}' table does not exist. Run `php artisan migrate` (or disable persistence / use another store in config/hashtagcms-invoice.php).");
    }
}
