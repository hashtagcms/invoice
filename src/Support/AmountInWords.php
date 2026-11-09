<?php

namespace HashtagCms\Invoice\Support;

use HashtagCms\Invoice\Data\Currency;
use HashtagCms\Invoice\Data\Money;

/**
 * "Nineteen Thousand, Four Hundred And Ninety-Eight Rupees Only." (English, British "and").
 *
 * The unit names and the number system (international or Indian lakh/crore) come from the
 * currency definition; a currency without a `name` has no words form.
 */
final class AmountInWords
{
    private const ONES = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve',
        'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];

    private const TENS = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

    private const INTERNATIONAL = ['', 'Thousand', 'Million', 'Billion', 'Trillion'];

    /** Returns null when the currency has no unit name. */
    public static function for(Money $money): ?string
    {
        $currency = $money->currency;
        if ($currency->name === null || $currency->name === '') {
            return null;
        }

        return self::convert($money->amount, $currency);
    }

    public static function convert(int $minor, Currency $currency): string
    {
        $negative = $minor < 0;
        $abs = abs($minor);
        $factor = $currency->factor();
        $whole = intdiv($abs, $factor);
        $fraction = $abs % $factor;

        $major = self::number($whole, $currency->numberSystem) . ' ' . ($whole === 1 ? ($currency->nameOne ?? $currency->name) : $currency->name);
        $hasMinor = $fraction > 0 && $currency->minorName;
        $minor = $hasMinor
            ? self::number($fraction, $currency->numberSystem) . ' ' . ($fraction === 1 ? ($currency->minorNameOne ?? $currency->minorName) : $currency->minorName)
            : '';

        // Only paise/cents: "Five Paise Only." rather than "Zero Rupees And Five Paise Only."
        $body = ($whole === 0 && $hasMinor) ? $minor : $major . ($hasMinor ? ' And ' . $minor : '');

        return $currency->code . ' ' . ($negative ? 'Minus ' : '') . $body . ' Only.';
    }

    public static function number(int $n, string $system = 'international'): string
    {
        if ($n === 0) {
            return 'Zero';
        }

        $groups = $system === 'indian' ? self::indianGroups($n) : self::internationalGroups($n);

        // groups run from the largest to the smallest: [value, unit name]
        $text = '';
        $last = count($groups) - 1;
        foreach ($groups as $i => [$value, $name]) {
            if ($value === 0) {
                continue;
            }

            // A lone final group under 100 after larger ones is joined with "And": "One Thousand And Five".
            $joinWithAnd = $i === $last && $text !== '' && $value < 100;
            $words = $value >= 1000
                ? self::number($value, $system)                      // e.g. 123456 crore is itself written out
                : self::belowThousand($value, $joinWithAnd);
            $part = trim($words . ' ' . $name);

            $text .= $text === '' ? $part : ($joinWithAnd ? ' ' : ', ') . $part;
        }

        return $text;
    }

    /** @return array<int, array{0: int, 1: string}> */
    private static function internationalGroups(int $n): array
    {
        $groups = [];
        $index = 0;
        while ($n > 0) {
            $groups[] = [$n % 1000, self::INTERNATIONAL[$index] ?? ''];
            $n = intdiv($n, 1000);
            $index++;
        }

        return array_reverse($groups);
    }

    /**
     * 1,23,45,678 = 1 crore, 23 lakh, 45 thousand, 678.
     *
     * @return array<int, array{0: int, 1: string}>
     */
    private static function indianGroups(int $n): array
    {
        $groups = [[$n % 1000, '']];
        $n = intdiv($n, 1000);

        foreach (['Thousand', 'Lakh'] as $name) {
            $groups[] = [$n % 100, $name];
            $n = intdiv($n, 100);
        }

        $groups[] = [$n, 'Crore'];   // the crore count may itself be large

        return array_reverse($groups);
    }

    private static function belowThousand(int $n, bool $withAnd): string
    {
        if ($n < 0) {
            return '';
        }

        $words = [];
        if ($n >= 100) {
            $words[] = self::ONES[intdiv($n, 100)] . ' Hundred';
            $n %= 100;
            if ($n > 0) {
                $words[] = 'And';
            }
        } elseif ($withAnd) {
            $words[] = 'And';
        }

        if ($n >= 20) {
            $words[] = self::TENS[intdiv($n, 10)] . ($n % 10 ? '-' . self::ONES[$n % 10] : '');
        } elseif ($n > 0) {
            $words[] = self::ONES[$n];
        }

        return implode(' ', $words);
    }
}
