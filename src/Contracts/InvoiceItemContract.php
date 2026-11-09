<?php

namespace HashtagCms\Invoice\Contracts;

/**
 * A line on the invoice. Implement it on your own models (OrderLine, Product ...)
 * to pass them straight to ->addItem().
 */
interface InvoiceItemContract
{
    public function getTitle(): string;

    public function getDescription(): ?string;

    /** Price of one unit as a decimal in the invoice currency (19.99). */
    public function getUnitPrice(): float|int|string;

    public function getQuantity(): float|int|string;

    /** Unit label, e.g. "pcs", "hours". */
    public function getUnit(): ?string;

    /** Discount applied to the whole line. */
    public function getDiscount(): ?DiscountContract;

    /** @return array<int, TaxContract> */
    public function getTaxes(): array;

    /** @return array<string, mixed> */
    public function getMeta(): array;
}
