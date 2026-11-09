<?php

namespace HashtagCms\Invoice\Data;

use HashtagCms\Invoice\Contracts\TaxContract;
use HashtagCms\Invoice\Exceptions\InvoiceException;
use InvalidArgumentException;

final class Tax implements TaxContract
{
    public const PERCENT = 'percent';
    public const FIXED = 'fixed';

    public function __construct(
        private readonly string $label,
        private readonly float $rate,
        private readonly string $type = self::PERCENT,
        private readonly ?bool $compound = null,
    ) {
        if (! in_array($type, [self::PERCENT, self::FIXED], true)) {
            throw new InvalidArgumentException("Tax type must be 'percent' or 'fixed', got '{$type}'.");
        }
        if ($rate < 0) {
            throw new InvalidArgumentException('Tax rate cannot be negative.');
        }
    }

    public static function percent(string $label, float|int|string $rate, ?bool $compound = null): self
    {
        return new self($label, self::number($rate), self::PERCENT, $compound);
    }

    public static function fixed(string $label, float|int|string $amount, ?bool $compound = null): self
    {
        return new self($label, self::number($amount), self::FIXED, $compound);
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) ($data['label'] ?? 'Tax'),
            self::number($data['rate'] ?? 0),
            (string) ($data['type'] ?? self::PERCENT),
            isset($data['compound']) ? (bool) $data['compound'] : null,
        );
    }

    public static function from(TaxContract|array $tax): TaxContract
    {
        return $tax instanceof TaxContract ? $tax : self::fromArray($tax);
    }

    public function label(): string
    {
        return $this->label;
    }

    public function rate(): float
    {
        return $this->rate;
    }

    public function type(): string
    {
        return $this->type;
    }

    public function compound(): ?bool
    {
        return $this->compound;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['label' => $this->label, 'rate' => $this->rate, 'type' => $this->type, 'compound' => $this->compound];
    }

    private static function number(mixed $value): float
    {
        if (! is_numeric($value)) {
            throw InvoiceException::notNumeric('Tax rate', $value);
        }

        return (float) $value;
    }
}
