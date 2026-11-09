<?php

namespace HashtagCms\Invoice\Contracts;

interface TaxContract
{
    public function label(): string;

    /** Percentage for `percent`, a decimal amount in the invoice currency for `fixed`. */
    public function rate(): float;

    /** percent | fixed */
    public function type(): string;

    /**
     * true = taxed on base + earlier taxes, false = on the base only,
     * null = follow calculation.compound_taxes.
     */
    public function compound(): ?bool;
}
