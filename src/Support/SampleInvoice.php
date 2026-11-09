<?php

namespace HashtagCms\Invoice\Support;

use HashtagCms\Invoice\Builder\InvoiceBuilder;
use HashtagCms\Invoice\Data\Buyer;
use HashtagCms\Invoice\Data\Discount;
use HashtagCms\Invoice\Data\InvoiceItem;
use HashtagCms\Invoice\Data\Tax;

/**
 * Throw-away sample data used to preview templates in the admin. Uses a fixed serial so
 * previewing never touches the number counter.
 */
final class SampleInvoice
{
    public static function apply(InvoiceBuilder $builder): InvoiceBuilder
    {
        return $builder
            ->serial('SAMPLE-0001')
            ->buyer(new Buyer(
                name: 'Sample Customer Ltd.',
                address: ['1 Example Street', 'Sampletown'],
                email: 'customer@example.com',
            ))
            ->addItem(InvoiceItem::make('Consulting')->description("Discovery workshop\nTwo days on site")->unitPrice(450)->quantity(2)->unit('days')->tax(Tax::percent('VAT', 20)))
            ->addItem(InvoiceItem::make('Hosting')->unitPrice(19.99)->quantity(12)->unit('months')->discount(Discount::percent(10))->tax(Tax::percent('VAT', 20)))
            ->discount(Discount::fixed(25, 'Loyalty'))
            ->shipping(9.5)
            ->notes('Thank you for your business.');
    }
}
