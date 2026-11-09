<?php

namespace HashtagCms\Invoice\Data;

use HashtagCms\Invoice\Contracts\DiscountContract;
use HashtagCms\Invoice\Exceptions\InvoiceException;
use InvalidArgumentException;

final class Discount implements DiscountContract
{
    public const PERCENT = 'percent';
    public const FIXED = 'fixed';

    public function __construct(
        private readonly string $type,
        private readonly float $value,
        private readonly ?string $label = null,
    ) {
        if (! in_array($type, [self::PERCENT, self::FIXED], true)) {
            throw new InvalidArgumentException("Discount type must be 'percent' or 'fixed', got '{$type}'.");
        }
        if ($value < 0) {
            throw new InvalidArgumentException('Discount value cannot be negative.');
        }
        if ($type === self::PERCENT && $value > 100) {
            throw new InvalidArgumentException('A percent discount cannot exceed 100.');
        }
    }

    public static function percent(float|int|string $value, ?string $label = null): self
    {
        return new self(self::PERCENT, self::number($value), $label);
    }

    public static function fixed(float|int|string $value, ?string $label = null): self
    {
        return new self(self::FIXED, self::number($value), $label);
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $type = (string) ($data['type'] ?? self::PERCENT);

        return new self($type, self::number($data['value'] ?? 0), $data['label'] ?? null);
    }

    public static function from(DiscountContract|array $discount): DiscountContract
    {
        return $discount instanceof DiscountContract ? $discount : self::fromArray($discount);
    }

    public function type(): string
    {
        return $this->type;
    }

    public function value(): float
    {
        return $this->value;
    }

    public function label(): ?string
    {
        return $this->label;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['type' => $this->type, 'value' => $this->value, 'label' => $this->label];
    }

    private static function number(mixed $value): float
    {
        if (! is_numeric($value)) {
            throw InvoiceException::notNumeric('Discount value', $value);
        }

        return (float) $value;
    }
}
