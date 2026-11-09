<?php

namespace HashtagCms\Invoice\Data;

use HashtagCms\Invoice\Exceptions\InvalidConfigurationException;

final class Currency
{
    public function __construct(
        public readonly string $code,
        public readonly string $symbol,
        public readonly int $decimals = 2,
        public readonly string $position = 'before',
        public readonly string $thousands = ',',
        public readonly string $decimalPoint = '.',
        public readonly bool $space = false,
        public readonly ?string $name = null,
        public readonly ?string $minorName = null,
        public readonly string $numberSystem = 'international',
        public readonly ?string $nameOne = null,
        public readonly ?string $minorNameOne = null,
    ) {
        if ($code === '') {
            throw InvalidConfigurationException::invalid('currency', 'code cannot be empty');
        }
        if (! in_array($numberSystem, ['international', 'indian'], true)) {
            throw InvalidConfigurationException::invalid("currency.definitions.{$code}.number_system", "must be 'international' or 'indian'");
        }
        if ($decimals < 0 || $decimals > 8) {
            throw InvalidConfigurationException::invalid("currency.definitions.{$code}.decimals", 'must be between 0 and 8');
        }
        if (! in_array($position, ['before', 'after'], true)) {
            throw InvalidConfigurationException::invalid("currency.definitions.{$code}.position", "must be 'before' or 'after'");
        }
    }

    /** @param array<string, mixed> $definition */
    public static function fromArray(string $code, array $definition): self
    {
        return new self(
            code: strtoupper($code),
            symbol: (string) ($definition['symbol'] ?? $code),
            decimals: (int) ($definition['decimals'] ?? 2),
            position: (string) ($definition['position'] ?? 'before'),
            thousands: (string) ($definition['thousands'] ?? ','),
            decimalPoint: (string) ($definition['decimal_point'] ?? '.'),
            space: (bool) ($definition['space'] ?? false),
            name: isset($definition['name']) ? (string) $definition['name'] : null,
            minorName: isset($definition['minor_name']) ? (string) $definition['minor_name'] : null,
            numberSystem: (string) ($definition['number_system'] ?? 'international'),
            nameOne: isset($definition['name_one']) ? (string) $definition['name_one'] : null,
            minorNameOne: isset($definition['minor_name_one']) ? (string) $definition['minor_name_one'] : null,
        );
    }

    /** Minor units per major unit (100 for 2 decimals). */
    public function factor(): int
    {
        return 10 ** $this->decimals;
    }

    /** Format minor units, e.g. 123456 => "$1,234.56". */
    public function format(int $minor): string
    {
        $negative = $minor < 0;
        $abs = abs($minor);
        $factor = $this->factor();

        $whole = number_format(intdiv($abs, $factor), 0, '', $this->thousands);
        $number = $whole;
        if ($this->decimals > 0) {
            $number .= $this->decimalPoint . str_pad((string) ($abs % $factor), $this->decimals, '0', STR_PAD_LEFT);
        }

        $joiner = $this->space ? "\u{00A0}" : '';
        $text = $this->position === 'before'
            ? $this->symbol . $joiner . $number
            : $number . $joiner . $this->symbol;

        return $negative ? '-' . $text : $text;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'symbol' => $this->symbol,
            'decimals' => $this->decimals,
            'position' => $this->position,
            'thousands' => $this->thousands,
            'decimal_point' => $this->decimalPoint,
            'space' => $this->space,
            'name' => $this->name,
            'minor_name' => $this->minorName,
            'number_system' => $this->numberSystem,
            'name_one' => $this->nameOne,
            'minor_name_one' => $this->minorNameOne,
        ];
    }
}
