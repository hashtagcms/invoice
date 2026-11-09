<?php

namespace HashtagCms\Invoice\Data;

use HashtagCms\Invoice\Calculation\Rounder;
use HashtagCms\Invoice\Exceptions\InvoiceException;

/**
 * An amount in integer minor units (cents) of one currency. No floats are stored.
 */
final class Money
{
    public function __construct(
        public readonly int $amount,
        public readonly Currency $currency,
    ) {
    }

    public static function zero(Currency $currency): self
    {
        return new self(0, $currency);
    }

    /** From a decimal such as 19.99 (float, int or numeric string). */
    public static function fromDecimal(float|int|string $value, Currency $currency, ?Rounder $rounder = null): self
    {
        if (! is_numeric($value)) {
            throw InvoiceException::notNumeric('Amount', $value);
        }

        $rounder ??= new Rounder();

        return new self($rounder->round((float) $value * $currency->factor()), $currency);
    }

    public function add(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->amount + $other->amount, $this->currency);
    }

    public function subtract(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->amount - $other->amount, $this->currency);
    }

    public function negate(): self
    {
        return new self(-$this->amount, $this->currency);
    }

    public function multiply(float|int $factor, ?Rounder $rounder = null): self
    {
        $rounder ??= new Rounder();

        return new self($rounder->round($this->amount * $factor), $this->currency);
    }

    public function isZero(): bool
    {
        return $this->amount === 0;
    }

    public function isNegative(): bool
    {
        return $this->amount < 0;
    }

    public function equals(self $other): bool
    {
        return $this->amount === $other->amount && $this->currency->code === $other->currency->code;
    }

    /** Decimal value for display math only (19.99). Never use it to compute totals. */
    public function toFloat(): float
    {
        return $this->amount / $this->currency->factor();
    }

    /** Exact decimal string for storage, e.g. 1999 cents => "19.99" (no float involved). */
    public function toDecimalString(): string
    {
        $factor = $this->currency->factor();
        $abs = abs($this->amount);
        $whole = (string) intdiv($abs, $factor);
        $text = $this->currency->decimals > 0
            ? $whole . '.' . str_pad((string) ($abs % $factor), $this->currency->decimals, '0', STR_PAD_LEFT)
            : $whole;

        return ($this->amount < 0 ? '-' : '') . $text;
    }

    public function format(): string
    {
        return $this->currency->format($this->amount);
    }

    public function __toString(): string
    {
        return $this->format();
    }

    private function assertSameCurrency(self $other): void
    {
        if ($this->currency->code !== $other->currency->code) {
            throw InvoiceException::currencyMismatch($this->currency->code, $other->currency->code);
        }
    }
}
