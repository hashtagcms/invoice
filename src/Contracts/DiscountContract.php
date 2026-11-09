<?php

namespace HashtagCms\Invoice\Contracts;

interface DiscountContract
{
    /** percent | fixed */
    public function type(): string;

    /** Percentage (0-100) for `percent`, a decimal amount in the invoice currency for `fixed`. */
    public function value(): float;

    public function label(): ?string;
}
