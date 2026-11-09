<?php

namespace HashtagCms\Invoice\Tests\Unit;

use HashtagCms\Invoice\Calculation\TotalsCalculator;
use HashtagCms\Invoice\Contracts\DiscountContract;
use HashtagCms\Invoice\Contracts\InvoiceItemContract;
use HashtagCms\Invoice\Contracts\TaxContract;
use HashtagCms\Invoice\Data\Currency;
use HashtagCms\Invoice\Data\Discount;
use HashtagCms\Invoice\Data\InvoiceItem;
use HashtagCms\Invoice\Data\InvoiceTotals;
use HashtagCms\Invoice\Data\Tax;
use HashtagCms\Invoice\Exceptions\InvalidConfigurationException;
use HashtagCms\Invoice\Exceptions\InvoiceException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TotalsCalculatorTest extends TestCase
{
    /** The calculator never invents defaults; tests start from the same values as the package config. */
    private const BASE = [
        'tax_mode' => 'exclusive',
        'tax_order' => 'after_discount',
        'compound_taxes' => false,
        'rounding' => ['mode' => 'half_up', 'scope' => 'line'],
        'allow_negative_totals' => false,
    ];

    private function usd(): Currency
    {
        return new Currency('USD', '$');
    }

    /**
     * @param array<string, mixed> $calculation
     * @param array<int, InvoiceItemContract> $items
     * @param array<int, DiscountContract> $discounts
     * @param array<int, TaxContract> $taxes
     */
    private function calc(array $items, array $calculation = [], array $discounts = [], array $taxes = [], float|int $shipping = 0, ?Currency $currency = null): InvoiceTotals
    {
        return (new TotalsCalculator($currency ?? $this->usd(), array_replace_recursive(self::BASE, $calculation)))->calculate($items, $discounts, $taxes, $shipping);
    }

    private function item(float|int|string $price, float|int $qty = 1, ?DiscountContract $discount = null, array $taxes = []): InvoiceItem
    {
        $item = InvoiceItem::make('Item')->unitPrice($price)->quantity($qty)->discount($discount);
        foreach ($taxes as $tax) {
            $item->tax($tax);
        }

        return $item;
    }

    public function test_exclusive_percent_tax(): void
    {
        $t = $this->calc([$this->item(19.99, 3, null, [Tax::percent('VAT', 21)])]);

        $this->assertSame(5997, $t->gross->amount);
        $this->assertSame(5997, $t->net->amount);
        $this->assertSame(1259, $t->taxTotal->amount); // 1259.37 rounded
        $this->assertSame(7256, $t->total->amount);
        $this->assertSame('VAT', $t->taxes[0]['label']);
        $this->assertSame(21.0, $t->taxes[0]['rate']);
        $this->assertSame(1259, $t->taxes[0]['amount']->amount);
    }

    public function test_no_items_gives_zero_totals(): void
    {
        $t = $this->calc([]);

        $this->assertSame(0, $t->total->amount);
        $this->assertSame([], $t->lines);
        $this->assertSame([], $t->taxes);
    }

    public function test_line_percent_discount_reduces_the_tax_base(): void
    {
        $t = $this->calc([$this->item(19.99, 3, Discount::percent(10), [Tax::percent('VAT', 21)])]);

        $this->assertSame(600, $t->lineDiscounts->amount); // 599.7 rounded
        $this->assertSame(5397, $t->net->amount);
        $this->assertSame(1133, $t->taxTotal->amount);
        $this->assertSame(6530, $t->total->amount);
        $this->assertSame(600, $t->lines[0]->discount->amount);
    }

    public function test_line_fixed_discount_is_capped_at_the_line_value(): void
    {
        $t = $this->calc([$this->item(10, 1, Discount::fixed(15), [Tax::percent('VAT', 20)])]);

        $this->assertSame(1000, $t->lineDiscounts->amount);
        $this->assertSame(0, $t->net->amount);
        $this->assertSame(0, $t->taxTotal->amount);
        $this->assertSame(0, $t->total->amount);
    }

    public function test_invoice_discount_is_shared_so_each_line_is_taxed_on_its_own_rate(): void
    {
        $t = $this->calc(
            [$this->item(100, 1, null, [Tax::percent('A', 10)]), $this->item(50, 1, null, [Tax::percent('B', 20)])],
            [],
            [Discount::percent(10)]
        );

        $this->assertSame(1500, $t->invoiceDiscount->amount);
        $this->assertSame(1000, $t->lines[0]->invoiceDiscount->amount);
        $this->assertSame(500, $t->lines[1]->invoiceDiscount->amount);
        $this->assertSame(900, $t->lines[0]->taxTotal->amount); // 10% of 90.00
        $this->assertSame(900, $t->lines[1]->taxTotal->amount); // 4500 * 20%
        $this->assertSame(13500, $t->net->amount);
        $this->assertSame(1800, $t->taxTotal->amount);
        $this->assertSame(15300, $t->total->amount);
    }

    public function test_invoice_discount_shares_add_up_exactly(): void
    {
        $t = $this->calc(
            [$this->item(10), $this->item(10), $this->item(10)],
            [],
            [Discount::fixed(10)]
        );

        $shares = array_map(fn ($l) => $l->invoiceDiscount->amount, $t->lines);

        $this->assertSame(1000, array_sum($shares));
        $this->assertSame([333, 333, 334], $shares);
        $this->assertSame(2000, $t->net->amount);
    }

    public function test_invoice_discounts_apply_one_after_another(): void
    {
        $t = $this->calc([$this->item(100)], [], [Discount::percent(10), Discount::percent(10)]);

        // 10% of 100 = 10, then 10% of 90 = 9
        $this->assertSame([1000, 900], array_map(fn ($d) => $d['amount']->amount, $t->invoiceDiscounts));
        $this->assertSame(1900, $t->invoiceDiscount->amount);
        $this->assertSame(8100, $t->total->amount);
    }

    public function test_invoice_discount_cannot_exceed_what_is_left(): void
    {
        $t = $this->calc([$this->item(10)], [], [Discount::fixed(8), Discount::fixed(8)]);

        $this->assertSame([800, 200], array_map(fn ($d) => $d['amount']->amount, $t->invoiceDiscounts));
        $this->assertSame(0, $t->total->amount);
    }

    public function test_before_discount_taxes_the_gross_amount(): void
    {
        $t = $this->calc(
            [$this->item(100, 1, Discount::percent(10), [Tax::percent('VAT', 20)])],
            ['tax_order' => 'before_discount']
        );

        $this->assertSame(2000, $t->taxTotal->amount); // 20% of 100.00, not of 90.00
        $this->assertSame(9000, $t->net->amount);
        $this->assertSame(11000, $t->total->amount);
    }

    public function test_inclusive_prices_extract_the_tax(): void
    {
        $t = $this->calc([$this->item(120, 1, null, [Tax::percent('VAT', 20)])], ['tax_mode' => 'inclusive']);

        $this->assertSame(10000, $t->net->amount);
        $this->assertSame(2000, $t->taxTotal->amount);
        $this->assertSame(12000, $t->total->amount);
    }

    public function test_inclusive_with_discount(): void
    {
        $t = $this->calc([$this->item(120, 1, Discount::percent(10), [Tax::percent('VAT', 20)])], ['tax_mode' => 'inclusive']);

        $this->assertSame(10800, $t->total->amount);
        $this->assertSame(1800, $t->taxTotal->amount);
        $this->assertSame(9000, $t->net->amount);
    }

    public function test_inclusive_and_before_discount_cannot_be_combined(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        new TotalsCalculator($this->usd(), array_replace_recursive(self::BASE, ['tax_mode' => 'inclusive', 'tax_order' => 'before_discount']));
    }

    public function test_compound_taxes_exclusive(): void
    {
        $t = $this->calc([$this->item(100, 1, null, [Tax::percent('GST', 10), Tax::percent('PST', 5, true)])]);

        $this->assertSame([1000, 550], array_map(fn ($x) => $x['amount']->amount, $t->taxes));
        $this->assertSame(11550, $t->total->amount);
    }

    public function test_compound_taxes_can_default_from_settings(): void
    {
        $t = $this->calc(
            [$this->item(100, 1, null, [Tax::percent('GST', 10), Tax::percent('PST', 5)])],
            ['compound_taxes' => true]
        );

        $this->assertSame(11550, $t->total->amount);

        $explicitOff = $this->calc(
            [$this->item(100, 1, null, [Tax::percent('GST', 10), Tax::percent('PST', 5, false)])],
            ['compound_taxes' => true]
        );
        $this->assertSame(11500, $explicitOff->total->amount);
    }

    public function test_compound_taxes_inclusive(): void
    {
        $t = $this->calc(
            [$this->item(115.5, 1, null, [Tax::percent('GST', 10), Tax::percent('PST', 5, true)])],
            ['tax_mode' => 'inclusive']
        );

        $this->assertSame([1000, 550], array_map(fn ($x) => $x['amount']->amount, $t->taxes));
        $this->assertSame(10000, $t->net->amount);
        $this->assertSame(11550, $t->total->amount);
    }

    public function test_fixed_taxes(): void
    {
        $exclusive = $this->calc([$this->item(100, 1, null, [Tax::fixed('Eco fee', 5)])]);
        $this->assertSame(500, $exclusive->taxTotal->amount);
        $this->assertSame(10500, $exclusive->total->amount);

        $inclusive = $this->calc([$this->item(105, 1, null, [Tax::fixed('Eco fee', 5)])], ['tax_mode' => 'inclusive']);
        $this->assertSame(10000, $inclusive->net->amount);
        $this->assertSame(500, $inclusive->taxTotal->amount);
        $this->assertSame(10500, $inclusive->total->amount);
    }

    public function test_invoice_level_tax_applies_to_every_line(): void
    {
        $t = $this->calc([$this->item(100), $this->item(50, 1, null, [Tax::percent('Local', 2)])], [], [], [Tax::percent('VAT', 10)]);

        // 10% of 150 plus 2% of 50
        $this->assertSame(1600, $t->taxTotal->amount);
        $this->assertCount(2, $t->taxes);
        $this->assertSame(1500, $t->taxes[0]['amount']->amount);
        $this->assertSame('VAT', $t->taxes[0]['label']);
    }

    public function test_equal_taxes_on_different_lines_are_summed_in_the_breakdown(): void
    {
        $t = $this->calc([
            $this->item(10, 1, null, [Tax::percent('VAT', 20)]),
            $this->item(20, 1, null, [Tax::percent('VAT', 20)]),
        ]);

        $this->assertCount(1, $t->taxes);
        $this->assertSame(600, $t->taxes[0]['amount']->amount);
    }

    public function test_shipping_is_added_untaxed(): void
    {
        $t = $this->calc([$this->item(100, 1, null, [Tax::percent('VAT', 10)])], [], [], [], 4.5);

        $this->assertSame(450, $t->shipping->amount);
        $this->assertSame(10000 + 1000 + 450, $t->total->amount);
    }

    public function test_rounding_scope_line_versus_total(): void
    {
        $items = fn () => [
            $this->item(0.10, 1, null, [Tax::percent('T', 5)]),
            $this->item(0.10, 1, null, [Tax::percent('T', 5)]),
            $this->item(0.10, 1, null, [Tax::percent('T', 5)]),
        ];

        $line = $this->calc($items(), ['rounding' => ['mode' => 'half_up', 'scope' => 'line']]);
        $total = $this->calc($items(), ['rounding' => ['mode' => 'half_up', 'scope' => 'total']]);

        // each line: 0.5 cents -> 1 ; summed 3. Total scope: 1.5 cents -> 2.
        $this->assertSame(3, $line->taxTotal->amount);
        $this->assertSame(2, $total->taxTotal->amount);
        $this->assertSame(33, $line->total->amount);
        $this->assertSame(32, $total->total->amount);
    }

    #[DataProvider('roundingModes')]
    public function test_rounding_modes_on_tax(float $price, string $mode, int $expectedTax): void
    {
        $t = $this->calc([$this->item($price, 1, null, [Tax::percent('T', 1)])], ['rounding' => ['mode' => $mode]]);

        $this->assertSame($expectedTax, $t->taxTotal->amount);
    }

    public static function roundingModes(): array
    {
        // 1% of 2.50 = 2.5 cents ; 1% of 3.50 = 3.5 cents
        return [
            [2.50, 'half_up', 3], [2.50, 'half_down', 2], [2.50, 'half_even', 2], [2.50, 'up', 3], [2.50, 'down', 2],
            [3.50, 'half_up', 4], [3.50, 'half_down', 3], [3.50, 'half_even', 4], [3.50, 'up', 4], [3.50, 'down', 3],
        ];
    }

    public function test_zero_decimal_currency(): void
    {
        $jpy = new Currency('JPY', '¥', 0);
        $t = $this->calc([$this->item(1500, 2, null, [Tax::percent('Tax', 10)])], [], [], [], 0, $jpy);

        $this->assertSame(3300, $t->total->amount);
        $this->assertSame('¥3,300', $t->total->format());
    }

    public function test_negative_total_is_rejected_unless_allowed(): void
    {
        try {
            $this->calc([$this->item(-10)]);
            $this->fail('Expected negative total to be rejected');
        } catch (InvoiceException $e) {
            $this->assertStringContainsString('negative', $e->getMessage());
        }

        $t = $this->calc([$this->item(-10)], ['allow_negative_totals' => true]);
        $this->assertSame(-1000, $t->total->amount);
    }

    public function test_credit_line_against_invoice_line(): void
    {
        $t = $this->calc([$this->item(100, 1, null, [Tax::percent('VAT', 10)]), $this->item(-20, 1, null, [Tax::percent('VAT', 10)])]);

        $this->assertSame(8000, $t->gross->amount);
        $this->assertSame(800, $t->taxTotal->amount);
        $this->assertSame(8800, $t->total->amount);
    }

    public function test_discounts_are_ignored_on_credit_lines(): void
    {
        $t = $this->calc([$this->item(-20, 1, Discount::percent(50))], ['allow_negative_totals' => true]);

        $this->assertSame(0, $t->lineDiscounts->amount);
        $this->assertSame(-2000, $t->total->amount);
    }

    public function test_fractional_quantity(): void
    {
        $t = $this->calc([$this->item(40, 1.5)]);

        $this->assertSame(6000, $t->total->amount);
    }

    public function test_non_numeric_values_from_custom_items_are_rejected(): void
    {
        $item = new class () extends InvoiceItem {
            public function getUnitPrice(): float|int|string
            {
                return 'abc';
            }
        };

        $this->expectException(InvoiceException::class);
        $this->calc([$item]);
    }

    #[DataProvider('invalidSettings')]
    public function test_invalid_settings_are_rejected(array $settings): void
    {
        $this->expectException(InvalidConfigurationException::class);
        new TotalsCalculator($this->usd(), array_replace_recursive(self::BASE, $settings));
    }

    #[DataProvider('requiredKeys')]
    public function test_a_missing_setting_is_reported_not_guessed(string $missing): void
    {
        $settings = self::BASE;
        if (str_contains($missing, '.')) {
            [$group, $key] = explode('.', $missing);
            unset($settings[$group][$key]);
        } else {
            unset($settings[$missing]);
        }

        try {
            new TotalsCalculator($this->usd(), $settings);
            $this->fail("Expected '{$missing}' to be required");
        } catch (InvalidConfigurationException $e) {
            $this->assertStringContainsString(str_contains($missing, '.') ? explode('.', $missing)[1] : $missing, $e->getMessage());
            $this->assertStringContainsString('config/hashtagcms-invoice.php', $e->getMessage());
        }
    }

    public static function requiredKeys(): array
    {
        return array_map(fn ($k) => [$k], ['tax_mode', 'tax_order', 'compound_taxes', 'rounding', 'rounding.mode', 'rounding.scope', 'allow_negative_totals']);
    }

    public static function invalidSettings(): array
    {
        return [
            [['tax_mode' => 'sideways']],
            [['tax_order' => 'whenever']],
            [['rounding' => ['mode' => 'banker']]],
            [['rounding' => ['scope' => 'galaxy']]],
        ];
    }

    public function test_totals_round_trip_through_arrays(): void
    {
        $t = $this->calc(
            [$this->item(19.99, 3, Discount::percent(10), [Tax::percent('VAT', 21)])],
            [],
            [Discount::fixed(2, 'Promo')],
            [],
            3
        );

        $copy = InvoiceTotals::fromArray(json_decode(json_encode($t->toArray()), true), $this->usd());

        $this->assertSame($t->toArray(), $copy->toArray());
        $this->assertSame($t->total->amount, $copy->total->amount);
        $this->assertSame('Promo', $copy->invoiceDiscounts[0]['label']);
    }

    /**
     * The printed figures must always add up, whatever the settings.
     */
    public function test_invariants_hold_for_random_invoices(): void
    {
        mt_srand(20261109);
        $rates = [0, 5, 7.5, 10, 20, 21];

        for ($run = 0; $run < 400; $run++) {
            $inclusive = (bool) mt_rand(0, 1);
            $settings = [
                'tax_mode' => $inclusive ? 'inclusive' : 'exclusive',
                'tax_order' => (! $inclusive && mt_rand(0, 3) === 0) ? 'before_discount' : 'after_discount',
                'compound_taxes' => (bool) mt_rand(0, 1),
                'rounding' => [
                    'mode' => ['half_up', 'half_down', 'half_even', 'up', 'down'][mt_rand(0, 4)],
                    'scope' => mt_rand(0, 1) ? 'line' : 'total',
                ],
                'allow_negative_totals' => true,
            ];

            $items = [];
            for ($i = 0, $n = mt_rand(1, 6); $i < $n; $i++) {
                $taxes = [];
                for ($k = 0, $m = mt_rand(0, 2); $k < $m; $k++) {
                    $taxes[] = mt_rand(0, 5) === 0
                        ? Tax::fixed('F' . $k, mt_rand(1, 300) / 100)
                        : Tax::percent('T' . $k, $rates[mt_rand(0, count($rates) - 1)]);
                }
                $discount = match (mt_rand(0, 3)) {
                    0 => Discount::percent(mt_rand(1, 100)),
                    1 => Discount::fixed(mt_rand(1, 5000) / 100),
                    default => null,
                };
                $items[] = $this->item(mt_rand(1, 100000) / 100, mt_rand(1, 8) / 2, $discount, $taxes);
            }

            $discounts = [];
            for ($d = 0, $nd = mt_rand(0, 2); $d < $nd; $d++) {
                $discounts[] = mt_rand(0, 1) ? Discount::percent(mt_rand(1, 60)) : Discount::fixed(mt_rand(1, 20000) / 100);
            }
            $invoiceTaxes = mt_rand(0, 3) === 0 ? [Tax::percent('Inv', 8)] : [];
            $shipping = mt_rand(0, 2) === 0 ? mt_rand(0, 2000) / 100 : 0;

            $t = $this->calc($items, $settings, $discounts, $invoiceTaxes, $shipping);
            $context = 'run ' . $run . ' ' . json_encode($settings);

            $this->assertSame($t->net->amount + $t->taxTotal->amount + $t->shipping->amount, $t->total->amount, 'total = net + tax + shipping, ' . $context);
            $this->assertSame(array_sum(array_map(fn ($x) => $x['amount']->amount, $t->taxes)), $t->taxTotal->amount, 'tax breakdown sums to tax total, ' . $context);

            $payable = $t->gross->amount - $t->lineDiscounts->amount - $t->invoiceDiscount->amount;
            $this->assertSame($inclusive ? $payable - $t->taxTotal->amount : $payable, $t->net->amount, 'net, ' . $context);
            $this->assertGreaterThanOrEqual(0, $t->invoiceDiscount->amount, $context);
            $this->assertGreaterThanOrEqual(0, $t->lineDiscounts->amount, $context);

            foreach ($t->lines as $line) {
                $this->assertSame($line->net->amount + $line->taxTotal->amount, $line->total->amount, 'line total, ' . $context);
                $this->assertSame(array_sum(array_map(fn ($x) => $x['amount']->amount, $line->taxes)), $line->taxTotal->amount, 'line tax sums, ' . $context);
                $payableLine = $line->gross->amount - $line->discount->amount - $line->invoiceDiscount->amount;
                $this->assertSame($inclusive ? $payableLine - $line->taxTotal->amount : $payableLine, $line->net->amount, 'line net, ' . $context);
                $this->assertGreaterThanOrEqual(0, $line->invoiceDiscount->amount, $context);
                $this->assertLessThanOrEqual($line->gross->amount, $line->discount->amount, $context);
            }

            if ($settings['rounding']['scope'] === 'line') {
                // Rounded per line: the lines add up to the summary exactly.
                $this->assertSame(array_sum(array_map(fn ($l) => $l->gross->amount, $t->lines)), $t->gross->amount, 'gross sum, ' . $context);
                $this->assertSame(array_sum(array_map(fn ($l) => $l->invoiceDiscount->amount, $t->lines)), $t->invoiceDiscount->amount, 'discount shares, ' . $context);
                $this->assertSame(array_sum(array_map(fn ($l) => $l->net->amount, $t->lines)), $t->net->amount, 'net sum, ' . $context);
                $this->assertSame(array_sum(array_map(fn ($l) => $l->taxTotal->amount, $t->lines)), $t->taxTotal->amount, 'tax sum, ' . $context);
                $this->assertSame(array_sum(array_map(fn ($l) => $l->total->amount, $t->lines)) + $t->shipping->amount, $t->total->amount, 'total sum, ' . $context);
            }
        }
    }
}
