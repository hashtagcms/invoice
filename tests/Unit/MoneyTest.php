<?php

namespace HashtagCms\Invoice\Tests\Unit;

use HashtagCms\Invoice\Calculation\Rounder;
use HashtagCms\Invoice\Data\Currency;
use HashtagCms\Invoice\Data\Money;
use HashtagCms\Invoice\Exceptions\InvalidConfigurationException;
use HashtagCms\Invoice\Exceptions\InvoiceException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    private function usd(): Currency
    {
        return new Currency('USD', '$');
    }

    public function test_from_decimal_converts_to_minor_units(): void
    {
        $this->assertSame(1999, Money::fromDecimal(19.99, $this->usd())->amount);
        $this->assertSame(1999, Money::fromDecimal('19.99', $this->usd())->amount);
        $this->assertSame(2000, Money::fromDecimal(20, $this->usd())->amount);
    }

    public function test_float_noise_does_not_change_rounding(): void
    {
        // 1.005 * 100 is 100.49999999999999 in binary floating point; the intended value is a half.
        $this->assertSame(101, Money::fromDecimal(1.005, $this->usd())->amount);
        $this->assertSame(29, Money::fromDecimal(0.29, $this->usd())->amount);
        $this->assertSame(5997, Money::fromDecimal(19.99 * 3, $this->usd())->amount);
    }

    public function test_non_numeric_amount_is_rejected(): void
    {
        $this->expectException(InvoiceException::class);
        Money::fromDecimal('abc', $this->usd());
    }

    public function test_arithmetic_keeps_integers(): void
    {
        $a = new Money(1000, $this->usd());
        $b = new Money(250, $this->usd());

        $this->assertSame(1250, $a->add($b)->amount);
        $this->assertSame(750, $a->subtract($b)->amount);
        $this->assertSame(-1000, $a->negate()->amount);
        $this->assertSame(333, $a->multiply(1 / 3)->amount);
        $this->assertTrue(Money::zero($this->usd())->isZero());
        $this->assertTrue($b->negate()->isNegative());
        $this->assertTrue($a->equals(new Money(1000, $this->usd())));
    }

    public function test_mixing_currencies_is_rejected(): void
    {
        $this->expectException(InvoiceException::class);
        (new Money(1, $this->usd()))->add(new Money(1, new Currency('EUR', '€')));
    }

    #[DataProvider('formats')]
    public function test_formatting(Currency $currency, int $minor, string $expected): void
    {
        $this->assertSame($expected, $currency->format($minor));
        $this->assertSame($expected, (new Money($minor, $currency))->format());
    }

    public static function formats(): array
    {
        $usd = new Currency('USD', '$');
        $eur = new Currency('EUR', '€', 2, 'after', '.', ',', true);
        $jpy = new Currency('JPY', '¥', 0);
        $aed = new Currency('AED', 'AED', 2, 'before', ',', '.', true);

        return [
            'usd' => [$usd, 123456, '$1,234.56'],
            'usd small' => [$usd, 5, '$0.05'],
            'usd zero' => [$usd, 0, '$0.00'],
            'usd negative' => [$usd, -123456, '-$1,234.56'],
            'usd millions' => [$usd, 123456789012, '$1,234,567,890.12'],
            'eur after with nbsp' => [$eur, 123456, "1.234,56\u{00A0}€"],
            'jpy no decimals' => [$jpy, 3300, '¥3,300'],
            'aed spaced before' => [$aed, 1050, "AED\u{00A0}10.50"],
        ];
    }

    public function test_decimal_string_is_exact(): void
    {
        $this->assertSame('19.99', (new Money(1999, $this->usd()))->toDecimalString());
        $this->assertSame('0.05', (new Money(5, $this->usd()))->toDecimalString());
        $this->assertSame('-0.05', (new Money(-5, $this->usd()))->toDecimalString());
        $this->assertSame('3300', (new Money(3300, new Currency('JPY', '¥', 0)))->toDecimalString());
    }

    public function test_currency_validation(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        new Currency('USD', '$', 9);
    }

    public function test_currency_position_validation(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        new Currency('USD', '$', 2, 'middle');
    }

    public function test_currency_from_array_defaults(): void
    {
        $currency = Currency::fromArray('usd', ['symbol' => '$']);

        $this->assertSame('USD', $currency->code);
        $this->assertSame(2, $currency->decimals);
        $this->assertSame('before', $currency->position);
        $this->assertSame(100, $currency->factor());
        $this->assertSame('USD', $currency->toArray()['code']);
    }

    public function test_multiply_uses_given_rounder(): void
    {
        $this->assertSame(3, (new Money(10, $this->usd()))->multiply(0.21, new Rounder('up'))->amount);
        $this->assertSame(3, (new Money(10, $this->usd()))->multiply(0.25, new Rounder('half_up'))->amount);
        $this->assertSame(2, (new Money(10, $this->usd()))->multiply(0.25, new Rounder('half_down'))->amount);
    }
}
