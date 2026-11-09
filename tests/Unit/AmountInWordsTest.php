<?php

namespace HashtagCms\Invoice\Tests\Unit;

use HashtagCms\Invoice\Data\Currency;
use HashtagCms\Invoice\Data\Money;
use HashtagCms\Invoice\Exceptions\InvalidConfigurationException;
use HashtagCms\Invoice\Support\AmountInWords;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AmountInWordsTest extends TestCase
{
    private function inr(): Currency
    {
        return Currency::fromArray('INR', ['symbol' => '₹', 'name' => 'Rupees', 'name_one' => 'Rupee', 'minor_name' => 'Paise', 'minor_name_one' => 'Paisa', 'number_system' => 'indian']);
    }

    private function usd(): Currency
    {
        return Currency::fromArray('USD', ['symbol' => '$', 'name' => 'Dollars', 'name_one' => 'Dollar', 'minor_name' => 'Cents', 'minor_name_one' => 'Cent']);
    }

    #[DataProvider('indian')]
    public function test_indian_numbering(int $minor, string $expected): void
    {
        $this->assertSame($expected, AmountInWords::convert($minor, $this->inr()));
    }

    public static function indian(): array
    {
        return [
            'the reference invoice' => [1949800, 'INR Nineteen Thousand, Four Hundred And Ninety-Eight Rupees Only.'],
            'zero' => [0, 'INR Zero Rupees Only.'],
            'one rupee' => [100, 'INR One Rupee Only.'],
            'one paisa' => [1, 'INR One Paisa Only.'],
            'only paise' => [5, 'INR Five Paise Only.'],
            'rupees and paise' => [1999, 'INR Nineteen Rupees And Ninety-Nine Paise Only.'],
            'one rupee one paisa' => [101, 'INR One Rupee And One Paisa Only.'],
            'twenty' => [2000, 'INR Twenty Rupees Only.'],
            'a hundred' => [10000, 'INR One Hundred Rupees Only.'],
            'a hundred and one' => [10100, 'INR One Hundred And One Rupees Only.'],
            'thousand' => [100000, 'INR One Thousand Rupees Only.'],
            'thousand and five hundred' => [150000, 'INR One Thousand, Five Hundred Rupees Only.'],
            'thousand and five' => [100500, 'INR One Thousand And Five Rupees Only.'],
            'thousand and ten' => [101000, 'INR One Thousand And Ten Rupees Only.'],
            'lakh and five' => [10000500, 'INR One Lakh And Five Rupees Only.'],
            'crore and a bit' => [1000000500, 'INR One Crore And Five Rupees Only.'],
            'one lakh' => [10000000, 'INR One Lakh Rupees Only.'],
            'one lakh fifty thousand' => [15000000, 'INR One Lakh, Fifty Thousand Rupees Only.'],
            'one crore' => [1000000000, 'INR One Crore Rupees Only.'],
            'every group' => [1234567800, 'INR One Crore, Twenty-Three Lakh, Forty-Five Thousand, Six Hundred And Seventy-Eight Rupees Only.'],
            'many crore' => [25000000000, 'INR Twenty-Five Crore Rupees Only.'],
            'lakhs of crore' => [123456000000000, 'INR One Lakh, Twenty-Three Thousand, Four Hundred And Fifty-Six Crore Rupees Only.'],
            'negative' => [-1949800, 'INR Minus Nineteen Thousand, Four Hundred And Ninety-Eight Rupees Only.'],
        ];
    }

    #[DataProvider('international')]
    public function test_international_numbering(int $minor, string $expected): void
    {
        $this->assertSame($expected, AmountInWords::convert($minor, $this->usd()));
    }

    public static function international(): array
    {
        return [
            [123456, 'USD One Thousand, Two Hundred And Thirty-Four Dollars And Fifty-Six Cents Only.'],
            [100000000, 'USD One Million Dollars Only.'],
            [100000001, 'USD One Million Dollars And One Cent Only.'],
            [100000100, 'USD One Million And One Dollars Only.'],
            [100000000000, 'USD One Billion Dollars Only.'],
            [2150, 'USD Twenty-One Dollars And Fifty Cents Only.'],
            [100, 'USD One Dollar Only.'],
            [99, 'USD Ninety-Nine Cents Only.'],
            [5000000, 'USD Fifty Thousand Dollars Only.'],
            [1000000, 'USD Ten Thousand Dollars Only.'],
            [1010000, 'USD Ten Thousand, One Hundred Dollars Only.'],
        ];
    }

    public function test_it_follows_the_currency_in_money(): void
    {
        $this->assertSame('INR Twelve Rupees And Fifty Paise Only.', AmountInWords::for(new Money(1250, $this->inr())));
        $this->assertNull(AmountInWords::for(new Money(1250, new Currency('XYZ', 'x'))));
    }

    public function test_zero_decimal_currencies_have_no_minor_part(): void
    {
        $jpy = Currency::fromArray('JPY', ['symbol' => '¥', 'decimals' => 0, 'name' => 'Yen', 'name_one' => 'Yen']);

        $this->assertSame('JPY One Thousand, Two Hundred And Thirty-Four Yen Only.', AmountInWords::convert(1234, $jpy));
        $this->assertSame('JPY One Yen Only.', AmountInWords::convert(1, $jpy));
    }

    public function test_every_number_below_a_thousand_reads_correctly_and_uniquely(): void
    {
        $seen = [];
        for ($n = 1; $n < 1000; $n++) {
            $words = AmountInWords::number($n);
            $this->assertMatchesRegularExpression('/^[A-Z][A-Za-z-]*( [A-Z][A-Za-z-]*)*$/', $words, (string) $n);
            $this->assertArrayNotHasKey($words, $seen, "{$n} repeats the words of another number");
            $seen[$words] = $n;
        }
        $this->assertSame('One Hundred And One', AmountInWords::number(101));
        $this->assertSame('Seven Hundred', AmountInWords::number(700));
        $this->assertSame('Nine Hundred And Ninety-Nine', AmountInWords::number(999));
    }

    public function test_the_number_system_is_validated(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        Currency::fromArray('XXX', ['symbol' => 'x', 'number_system' => 'martian']);
    }

    public function test_unit_names_survive_the_snapshot_round_trip(): void
    {
        $copy = Currency::fromArray('INR', $this->inr()->toArray());

        $this->assertSame($this->inr()->toArray(), $copy->toArray());
        $this->assertSame('Rupee', $copy->nameOne);
    }
}
