<?php

namespace HashtagCms\Invoice\Tests\Unit;

use HashtagCms\Invoice\Calculation\Rounder;
use HashtagCms\Invoice\Exceptions\InvalidConfigurationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RounderTest extends TestCase
{
    #[DataProvider('cases')]
    public function test_modes(string $mode, float $value, int $expected): void
    {
        $this->assertSame($expected, (new Rounder($mode))->round($value));
    }

    public static function cases(): array
    {
        return [
            ['half_up', 2.5, 3], ['half_up', 3.5, 4], ['half_up', -2.5, -3], ['half_up', 2.4, 2], ['half_up', 2.6, 3],
            ['half_down', 2.5, 2], ['half_down', 3.5, 3], ['half_down', -2.5, -2], ['half_down', 2.6, 3],
            ['half_even', 2.5, 2], ['half_even', 3.5, 4], ['half_even', -2.5, -2], ['half_even', 2.6, 3],
            ['up', 2.1, 3], ['up', 2.0, 2], ['up', -2.1, -3],
            ['down', 2.9, 2], ['down', 2.0, 2], ['down', -2.9, -2],
            // binary float noise (a half that is stored as .49999999999999) is still treated as a half
            ['down', 100.00000000000001, 100], ['up', 100.00000000000001, 100], ['half_up', 100.49999999999999, 101], ['half_up', 100.4999, 100],
            ['half_up', 0.0, 0],
        ];
    }

    public function test_unknown_mode_is_rejected(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        new Rounder('banker');
    }

    public function test_mode_is_exposed(): void
    {
        $this->assertSame('half_even', (new Rounder('half_even'))->mode());
    }
}
