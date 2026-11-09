<?php

namespace HashtagCms\Invoice\Tax;

use HashtagCms\Invoice\Contracts\InvoiceItemContract;
use HashtagCms\Invoice\Contracts\PartyContract;
use HashtagCms\Invoice\Contracts\TaxContract;
use HashtagCms\Invoice\Contracts\TaxRule;
use HashtagCms\Invoice\Data\Tax;
use HashtagCms\Invoice\Exceptions\InvoiceException;
use HashtagCms\Invoice\Support\Config;

/**
 * Indian GST.
 *
 *  - Supplier state: first two digits of the seller's GSTIN, or `seller.state_code`.
 *  - Place of supply: the two digits at the start of "09-UTTARPRADESH" (->placeOfSupply()), or, when that is
 *    not given, the first two digits of the buyer's GSTIN.
 *  - Same state: CGST + SGST, each half the rate. Different state: IGST at the full rate.
 *  - Rate of a line: meta `gst_rate` on the item, else the longest matching HSN prefix in `rates`, else `default_rate`.
 *
 * Never guesses: when the states or a rate cannot be worked out it says what is missing.
 */
final class GstTaxResolver implements TaxRule
{
    public function taxesFor(InvoiceItemContract $item, array $context, array $settings): array
    {
        $rate = $this->rate($item, $settings);
        $labels = (array) Config::need($settings, 'labels');
        $sellerState = $this->sellerState($context);
        $supplyState = $this->supplyState($context);

        if ($sellerState === null) {
            throw new InvoiceException("Cannot work out GST: the seller's state is unknown. Set the seller's GSTIN (tax ID) or 'seller.state_code'.");
        }
        if ($supplyState === null) {
            throw new InvoiceException("Cannot work out GST: the place of supply is unknown. Set it (for example '09-UTTARPRADESH') or give the buyer a GSTIN.");
        }

        if ($sellerState !== $supplyState) {
            return [Tax::percent((string) Config::need($labels, 'igst'), $rate, false)];
        }

        $half = $rate / 2;

        return [
            Tax::percent((string) Config::need($labels, 'cgst'), $half, false),
            Tax::percent((string) Config::need($labels, 'sgst'), $half, false),
        ];
    }

    /** @param array<string, mixed> $settings */
    private function rate(InvoiceItemContract $item, array $settings): float
    {
        $meta = $item->getMeta();
        $candidate = $meta['gst_rate'] ?? null;

        if ($candidate === null || $candidate === '') {
            $candidate = $this->rateForHsn((string) ($meta['hsn'] ?? ''), (array) Config::need($settings, 'rates'));
        }
        if ($candidate === null || $candidate === '') {
            $candidate = Config::need($settings, 'default_rate');
        }

        if ($candidate === null || $candidate === '') {
            throw new InvoiceException("Cannot work out GST for '{$item->getTitle()}': give the item a GST rate (meta 'gst_rate'), an HSN listed in tax.rules.gst.rates, or set a default rate.");
        }
        if (! is_numeric($candidate) || (float) $candidate < 0 || (float) $candidate > 100) {
            throw new InvoiceException("The GST rate for '{$item->getTitle()}' must be a number from 0 to 100.");
        }

        return (float) $candidate;
    }

    /**
     * Longest HSN prefix wins: '8517' beats '85'.
     *
     * @param array<string, mixed> $rates
     */
    private function rateForHsn(string $hsn, array $rates): mixed
    {
        $hsn = preg_replace('/\D/', '', $hsn) ?? '';
        $best = null;
        $bestLength = 0;

        foreach ($rates as $prefix => $rate) {
            $prefix = (string) $prefix;
            if ($prefix !== '' && str_starts_with($hsn, $prefix) && strlen($prefix) > $bestLength) {
                $best = $rate;
                $bestLength = strlen($prefix);
            }
        }

        return $best;
    }

    /** @param array<string, mixed> $context */
    private function sellerState(array $context): ?string
    {
        $configured = $context['seller_state_code'] ?? null;
        if ($configured !== null && $configured !== '') {
            return $this->twoDigits((string) $configured);
        }

        $seller = $context['seller'] ?? null;

        return $seller instanceof PartyContract ? $this->twoDigits((string) $seller->taxId()) : null;
    }

    /** @param array<string, mixed> $context */
    private function supplyState(array $context): ?string
    {
        $place = $context['place_of_supply'] ?? null;
        if ($place !== null && trim((string) $place) !== '') {
            return $this->twoDigits(trim((string) $place));   // an unparseable place is an error, not a fallback
        }

        $buyer = $context['buyer'] ?? null;

        return $buyer instanceof PartyContract ? $this->twoDigits((string) $buyer->taxId()) : null;
    }

    private function twoDigits(string $value): ?string
    {
        return preg_match('/^\s*(\d{2})/', $value, $m) ? $m[1] : null;
    }
}
