<?php

namespace HashtagCms\Invoice\Tests\Unit;

use HashtagCms\Invoice\Data\Buyer;
use HashtagCms\Invoice\Data\InvoiceItem;
use HashtagCms\Invoice\Data\Seller;
use HashtagCms\Invoice\Exceptions\InvoiceException;
use HashtagCms\Invoice\Tax\GstTaxResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GstTaxResolverTest extends TestCase
{
    private const SETTINGS = [
        'default_rate' => 18,
        'rates' => [],
        'labels' => ['igst' => 'IGST', 'cgst' => 'CGST', 'sgst' => 'SGST'],
    ];

    private function ctx(array $override = []): array
    {
        return array_merge([
            'seller' => new Seller(name: 'S', taxId: '09ABCDE1234F1Z5'),      // Uttar Pradesh
            'buyer' => new Buyer(name: 'B'),
            'place_of_supply' => '09-UTTARPRADESH',
            'seller_state_code' => null,
        ], $override);
    }

    /** @return array<int, array{string, float}> */
    private function taxes(InvoiceItem $item, array $context = [], array $settings = []): array
    {
        return array_map(
            fn ($t) => [$t->label(), $t->rate()],
            (new GstTaxResolver())->taxesFor($item, $this->ctx($context), array_replace(self::SETTINGS, $settings))
        );
    }

    private function item(array $meta = []): InvoiceItem
    {
        return InvoiceItem::make('Thing')->unitPrice(100)->meta($meta);
    }

    public function test_same_state_splits_into_cgst_and_sgst(): void
    {
        $this->assertSame([['CGST', 9.0], ['SGST', 9.0]], $this->taxes($this->item()));
    }

    public function test_a_different_state_charges_igst(): void
    {
        $this->assertSame([['IGST', 18.0]], $this->taxes($this->item(), ['place_of_supply' => '29-KARNATAKA']));
    }

    #[DataProvider('rates')]
    public function test_the_split_is_exact_for_every_slab(float $rate, float $half): void
    {
        $this->assertSame([['CGST', $half], ['SGST', $half]], $this->taxes($this->item(['gst_rate' => $rate])));
        $this->assertSame([['IGST', $rate]], $this->taxes($this->item(['gst_rate' => $rate]), ['place_of_supply' => '07-DELHI']));
    }

    public static function rates(): array
    {
        return [[0.0, 0.0], [0.25, 0.125], [3.0, 1.5], [5.0, 2.5], [12.0, 6.0], [18.0, 9.0], [28.0, 14.0]];
    }

    public function test_the_labels_come_from_the_settings(): void
    {
        $taxes = $this->taxes($this->item(), [], ['labels' => ['igst' => 'GST', 'cgst' => 'Central', 'sgst' => 'State']]);

        $this->assertSame([['Central', 9.0], ['State', 9.0]], $taxes);
    }

    public function test_taxes_are_never_compounded(): void
    {
        $taxes = (new GstTaxResolver())->taxesFor($this->item(), $this->ctx(), self::SETTINGS);

        foreach ($taxes as $tax) {
            $this->assertFalse($tax->compound());
            $this->assertSame('percent', $tax->type());
        }
    }

    public function test_the_buyers_gstin_is_used_when_there_is_no_place_of_supply(): void
    {
        $same = new Buyer(name: 'B', taxId: '09AAAAA0000A1Z5');
        $other = new Buyer(name: 'B', taxId: '27AAAAA0000A1Z5');

        $this->assertSame([['CGST', 9.0], ['SGST', 9.0]], $this->taxes($this->item(), ['place_of_supply' => null, 'buyer' => $same]));
        $this->assertSame([['IGST', 18.0]], $this->taxes($this->item(), ['place_of_supply' => '', 'buyer' => $other]));
    }

    public function test_the_place_of_supply_beats_the_buyers_gstin(): void
    {
        // delivered to another state than the buyer's registration
        $this->assertSame([['IGST', 18.0]], $this->taxes($this->item(), ['place_of_supply' => '29-KARNATAKA', 'buyer' => new Buyer(name: 'B', taxId: '09AAAAA0000A1Z5')]));
    }

    public function test_the_configured_state_code_beats_the_gstin(): void
    {
        $this->assertSame([['IGST', 18.0]], $this->taxes($this->item(), ['seller_state_code' => '27']));
        $this->assertSame([['CGST', 9.0], ['SGST', 9.0]], $this->taxes($this->item(), ['seller' => new Seller(name: 'No GSTIN'), 'seller_state_code' => '09']));
    }

    public function test_the_rate_comes_from_the_item_then_the_hsn_table_then_the_default(): void
    {
        $settings = ['default_rate' => 18, 'rates' => ['85' => 12, '8517' => 5, '0402' => '28']];
        $igst = fn (array $meta) => $this->taxes($this->item($meta), ['place_of_supply' => '29-KARNATAKA'], $settings)[0][1];

        $this->assertSame(40.0, $igst(['gst_rate' => 40, 'hsn' => '8517']));   // item beats the table
        $this->assertSame(5.0, $igst(['hsn' => '8517']));
        $this->assertSame(5.0, $igst(['hsn' => '851712']));                  // longest matching prefix: 8517 beats 85
        $this->assertSame(12.0, $igst(['hsn' => '8504']));                   // only '85' matches
        $this->assertSame(28.0, $igst(['hsn' => '0402 10']));                // spaces and symbols ignored
        $this->assertSame(18.0, $igst(['hsn' => '9999']));                   // not listed: default
        $this->assertSame(18.0, $igst([]));
        $this->assertSame(0.0, $igst(['gst_rate' => 0]));                    // an explicit zero is a rate, not "missing"
        $this->assertSame(18.0, $igst(['gst_rate' => '', 'hsn' => '']));
    }

    public function test_a_missing_rate_is_reported_with_the_item_name(): void
    {
        try {
            $this->taxes($this->item(), [], ['default_rate' => null]);
            $this->fail('Expected an exception');
        } catch (InvoiceException $e) {
            $this->assertStringContainsString("'Thing'", $e->getMessage());
            $this->assertStringContainsString('gst_rate', $e->getMessage());
        }
    }

    #[DataProvider('badRates')]
    public function test_an_invalid_rate_is_rejected(mixed $rate): void
    {
        $this->expectException(InvoiceException::class);
        $this->taxes($this->item(['gst_rate' => $rate]));
    }

    public static function badRates(): array
    {
        return [[101], [-1], ['abc'], [150.5]];
    }

    public function test_an_unknown_seller_state_is_reported(): void
    {
        $this->expectException(InvoiceException::class);
        $this->expectExceptionMessage("seller's state is unknown");
        $this->taxes($this->item(), ['seller' => new Seller(name: 'No GSTIN')]);
    }

    public function test_an_unknown_place_of_supply_is_reported(): void
    {
        $this->expectException(InvoiceException::class);
        $this->expectExceptionMessage('place of supply is unknown');
        $this->taxes($this->item(), ['place_of_supply' => null]);
    }

    public function test_a_place_of_supply_without_a_code_is_an_error_not_a_guess(): void
    {
        // "Delhi" has no state code; falling back to the buyer's GSTIN here would silently pick a tax.
        $this->expectException(InvoiceException::class);
        $this->expectExceptionMessage('place of supply is unknown');
        $this->taxes($this->item(), ['place_of_supply' => 'Delhi', 'buyer' => new Buyer(name: 'B', taxId: '09AAAAA0000A1Z5')]);
    }

    public function test_only_the_leading_digits_count(): void
    {
        $this->assertSame([['CGST', 9.0], ['SGST', 9.0]], $this->taxes($this->item(), ['place_of_supply' => '09']));
        $this->assertSame([['CGST', 9.0], ['SGST', 9.0]], $this->taxes($this->item(), ['place_of_supply' => '  09 - Uttar Pradesh']));
    }

    public function test_one_digit_is_not_a_state_code(): void
    {
        $this->expectException(InvoiceException::class);
        $this->expectExceptionMessage('place of supply is unknown');
        $this->taxes($this->item(), ['place_of_supply' => '9-UP']);
    }
}
