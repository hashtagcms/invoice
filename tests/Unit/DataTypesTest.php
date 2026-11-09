<?php

namespace HashtagCms\Invoice\Tests\Unit;

use HashtagCms\Invoice\Data\Buyer;
use HashtagCms\Invoice\Data\Discount;
use HashtagCms\Invoice\Data\InvoiceItem;
use HashtagCms\Invoice\Data\Party;
use HashtagCms\Invoice\Data\Seller;
use HashtagCms\Invoice\Data\Tax;
use HashtagCms\Invoice\Exceptions\InvoiceException;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class DataTypesTest extends TestCase
{
    public function test_party_normalises_address_lines(): void
    {
        $party = new Party(name: 'Acme', address: "  1 Road \n\n Town  ");

        $this->assertSame(['1 Road', 'Town'], $party->address());
        $this->assertSame(['A', 'B'], (new Party(address: ['A', '', ' B ']))->address());
        $this->assertSame([], (new Party())->address());
    }

    public function test_party_from_array_and_export(): void
    {
        $party = Buyer::fromArray([
            'name' => 'Acme', 'address' => ['x'], 'email' => 'a@b.c', 'phone' => '1', 'tax_id' => 'T1',
            'custom_fields' => ['PO' => '9'],
        ]);

        $this->assertInstanceOf(Buyer::class, $party);
        $this->assertSame('T1', $party->taxId());
        $this->assertSame(['PO' => '9'], $party->customFields());
        $this->assertSame(Party::export($party), $party->toArray());
        $this->assertInstanceOf(Seller::class, Seller::fromArray(['name' => 'S']));
    }

    public function test_party_from_accepts_object_or_array(): void
    {
        $party = new Party(name: 'X');

        $this->assertSame($party, Party::from($party));
        $this->assertSame('Y', Party::from(['name' => 'Y'])->name());
    }

    public function test_discount_validation(): void
    {
        $this->assertSame('percent', Discount::percent(10)->type());
        $this->assertSame('fixed', Discount::fixed('5.5', 'Promo')->type());
        $this->assertSame(5.5, Discount::fixed('5.5')->value());
        $this->assertSame('Promo', Discount::fixed(1, 'Promo')->label());

        foreach ([fn () => Discount::percent(101), fn () => Discount::percent(-1), fn () => new Discount('weird', 1)] as $bad) {
            try {
                $bad();
                $this->fail('Expected an exception');
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_discount_non_numeric(): void
    {
        $this->expectException(InvoiceException::class);
        Discount::percent('ten');
    }

    public function test_discount_from_array(): void
    {
        $discount = Discount::from(['type' => 'fixed', 'value' => 3, 'label' => 'L']);

        $this->assertSame('fixed', $discount->type());
        $this->assertSame(['type' => 'fixed', 'value' => 3.0, 'label' => 'L'], $discount->toArray());
    }

    public function test_tax_validation_and_factories(): void
    {
        $this->assertSame('percent', Tax::percent('VAT', 21)->type());
        $this->assertSame('fixed', Tax::fixed('Eco', 0.5)->type());
        $this->assertTrue(Tax::percent('PST', 5, true)->compound());
        $this->assertNull(Tax::percent('VAT', 5)->compound());

        $this->expectException(InvalidArgumentException::class);
        Tax::percent('VAT', -1);
    }

    public function test_tax_from_array(): void
    {
        $tax = Tax::from(['label' => 'GST', 'rate' => '18', 'compound' => true]);

        $this->assertSame('GST', $tax->label());
        $this->assertSame(18.0, $tax->rate());
        $this->assertTrue($tax->compound());
        $this->assertSame('percent', $tax->type());
    }

    public function test_tax_non_numeric(): void
    {
        $this->expectException(InvoiceException::class);
        Tax::percent('VAT', 'x');
    }

    public function test_item_is_fluent_and_readable_through_the_contract(): void
    {
        $item = InvoiceItem::make('Hosting')
            ->description('Annual')
            ->unitPrice(19.99)
            ->quantity(3)
            ->unit('pcs')
            ->discount(Discount::percent(10))
            ->tax(Tax::percent('VAT', 21))
            ->meta(['sku' => 'H1']);

        $this->assertSame('Hosting', $item->getTitle());
        $this->assertSame('Annual', $item->getDescription());
        $this->assertSame(19.99, $item->getUnitPrice());
        $this->assertSame(3, $item->getQuantity());
        $this->assertSame('pcs', $item->getUnit());
        $this->assertSame(10.0, $item->getDiscount()->value());
        $this->assertCount(1, $item->getTaxes());
        $this->assertSame(['sku' => 'H1'], $item->getMeta());
    }

    public function test_item_defaults(): void
    {
        $item = InvoiceItem::make('X');

        $this->assertSame(0, $item->getUnitPrice());
        $this->assertSame(1, $item->getQuantity());
        $this->assertNull($item->getDiscount());
        $this->assertSame([], $item->getTaxes());
    }

    public function test_item_from_array(): void
    {
        $item = InvoiceItem::from([
            'title' => 'A', 'unit_price' => '2.5', 'quantity' => 4,
            'discount' => ['type' => 'percent', 'value' => 5],
            'taxes' => [['label' => 'VAT', 'rate' => 10]],
        ]);

        $this->assertSame('A', $item->getTitle());
        $this->assertSame('2.5', $item->getUnitPrice());
        $this->assertSame(5.0, $item->getDiscount()->value());
        $this->assertSame('VAT', $item->getTaxes()[0]->label());
    }

    public function test_item_rejects_non_numeric_values(): void
    {
        foreach ([fn () => InvoiceItem::make('A')->unitPrice('free'), fn () => InvoiceItem::make('A')->quantity('many')] as $bad) {
            try {
                $bad();
                $this->fail('Expected an exception');
            } catch (InvoiceException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_item_taxes_setter_replaces(): void
    {
        $item = InvoiceItem::make('A')->tax(Tax::percent('X', 1))->taxes([Tax::percent('Y', 2)]);

        $this->assertCount(1, $item->getTaxes());
        $this->assertSame('Y', $item->getTaxes()[0]->label());
    }
}
