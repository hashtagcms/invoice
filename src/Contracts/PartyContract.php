<?php

namespace HashtagCms\Invoice\Contracts;

/**
 * A buyer or a seller. Implement this on your own models (Customer, Company ...)
 * and pass them straight to ->buyer() / ->seller().
 */
interface PartyContract
{
    public function name(): ?string;

    /** @return array<int, string> address lines */
    public function address(): array;

    public function email(): ?string;

    public function phone(): ?string;

    public function taxId(): ?string;

    /** @return array<string, string> label => value */
    public function customFields(): array;
}
