<?php

namespace HashtagCms\Invoice\Tax;

use HashtagCms\Invoice\Contracts\DiscountContract;
use HashtagCms\Invoice\Contracts\InvoiceItemContract;
use HashtagCms\Invoice\Contracts\TaxContract;

/**
 * An item with automatically worked-out taxes; everything else is the original item.
 */
final class TaxedItem implements InvoiceItemContract
{
    /** @param array<int, TaxContract> $taxes */
    public function __construct(private readonly InvoiceItemContract $item, private readonly array $taxes)
    {
    }

    public function getTitle(): string
    {
        return $this->item->getTitle();
    }

    public function getDescription(): ?string
    {
        return $this->item->getDescription();
    }

    public function getUnitPrice(): float|int|string
    {
        return $this->item->getUnitPrice();
    }

    public function getQuantity(): float|int|string
    {
        return $this->item->getQuantity();
    }

    public function getUnit(): ?string
    {
        return $this->item->getUnit();
    }

    public function getDiscount(): ?DiscountContract
    {
        return $this->item->getDiscount();
    }

    public function getTaxes(): array
    {
        return $this->taxes;
    }

    public function getMeta(): array
    {
        return $this->item->getMeta();
    }
}
