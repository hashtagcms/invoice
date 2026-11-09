<?php

namespace HashtagCms\Invoice\Contracts;

/**
 * Works out the taxes of a line automatically (for example GST from the supplier's and the
 * customer's state). Applied only to lines that have no taxes of their own.
 */
interface TaxRule
{
    /**
     * @param array<string, mixed> $context seller (PartyContract), buyer (PartyContract), place_of_supply (?string),
     *                                      seller_state_code (?string)
     * @param array<string, mixed> $settings the rule's own settings (`tax.rules.<name>`)
     * @return array<int, TaxContract>
     */
    public function taxesFor(InvoiceItemContract $item, array $context, array $settings): array;
}
