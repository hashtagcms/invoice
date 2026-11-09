<?php

namespace HashtagCms\Invoice\Calculation;

use HashtagCms\Invoice\Exceptions\InvalidConfigurationException;

/**
 * Rounds a value expressed in minor units (cents) to a whole number.
 */
final class Rounder
{
    public const MODES = ['half_up', 'half_down', 'half_even', 'up', 'down'];

    public function __construct(private readonly string $mode = 'half_up')
    {
        if (! in_array($mode, self::MODES, true)) {
            throw InvalidConfigurationException::unknown('rounding mode', $mode, self::MODES);
        }
    }

    public function mode(): string
    {
        return $this->mode;
    }

    public function round(float $value): int
    {
        // Strip binary float noise (1.005 * 100 = 100.49999999999999) before applying the mode.
        $value = round($value, 6);

        return match ($this->mode) {
            'half_up' => (int) round($value, 0, PHP_ROUND_HALF_UP),
            'half_down' => (int) round($value, 0, PHP_ROUND_HALF_DOWN),
            'half_even' => (int) round($value, 0, PHP_ROUND_HALF_EVEN),
            'up' => (int) ($value < 0 ? -ceil(-$value) : ceil($value)),
            'down' => (int) ($value < 0 ? -floor(-$value) : floor($value)),
        };
    }
}
