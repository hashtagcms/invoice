<?php

namespace HashtagCms\Invoice\Calculation;

use HashtagCms\Invoice\Contracts\DiscountContract;
use HashtagCms\Invoice\Contracts\InvoiceItemContract;
use HashtagCms\Invoice\Contracts\TaxContract;
use HashtagCms\Invoice\Data\Currency;
use HashtagCms\Invoice\Data\InvoiceTotals;
use HashtagCms\Invoice\Data\LineTotals;
use HashtagCms\Invoice\Data\Money;
use HashtagCms\Invoice\Exceptions\InvalidConfigurationException;
use HashtagCms\Invoice\Exceptions\InvoiceException;
use HashtagCms\Invoice\Support\Config;

/**
 * The only place invoice maths happens.
 *
 * Rules (all driven by the `calculation` settings):
 *
 *  - Line:      gross = unit price x quantity; the line discount is taken off (never more than gross).
 *  - Invoice discounts are applied one after another to the sum of the discounted lines and
 *    shared out to the lines in proportion to their value, so tax can be worked out per line.
 *  - tax_order: after_discount taxes the amount after all discounts; before_discount (exclusive
 *    mode only) taxes the gross amount.
 *  - tax_mode:  exclusive adds tax on top of the prices; inclusive treats prices as already
 *    containing tax and extracts it (net = payable - tax, total = payable).
 *  - Percent taxes are charged on the line base; a *compound* tax is charged on base plus the
 *    taxes listed before it. Fixed taxes are a flat amount per line.
 *  - Shipping is added to the total untaxed (add it as a taxed item if tax applies).
 *  - Rounding: scope `line` rounds every amount to the currency's minor unit as it is
 *    computed; scope `total` keeps full precision and rounds once per summary figure. In both
 *    cases the printed figures always add up:  total = net + tax + shipping.
 *
 * Amounts are handled in minor units (cents).
 */
final class TotalsCalculator
{
    private Rounder $rounder;
    private bool $inclusive;
    private bool $beforeDiscount;
    private bool $defaultCompound;
    private bool $lineScope;
    private bool $allowNegative;

    /**
     * @param array<string, mixed> $calculation the `calculation` settings
     */
    public function __construct(private readonly Currency $currency, array $calculation = [])
    {
        $mode = (string) Config::need($calculation, 'tax_mode');
        if (! in_array($mode, ['exclusive', 'inclusive'], true)) {
            throw InvalidConfigurationException::unknown('tax_mode', $mode, ['exclusive', 'inclusive']);
        }

        $order = (string) Config::need($calculation, 'tax_order');
        if (! in_array($order, ['after_discount', 'before_discount'], true)) {
            throw InvalidConfigurationException::unknown('tax_order', $order, ['after_discount', 'before_discount']);
        }

        if ($mode === 'inclusive' && $order === 'before_discount') {
            throw InvalidConfigurationException::invalid(
                'calculation.tax_order',
                "'before_discount' cannot be combined with tax_mode 'inclusive'"
            );
        }

        $rounding = (array) Config::need($calculation, 'rounding');
        $scope = (string) Config::need($rounding, 'scope');
        if (! in_array($scope, ['line', 'total'], true)) {
            throw InvalidConfigurationException::unknown('rounding scope', $scope, ['line', 'total']);
        }

        $this->rounder = new Rounder((string) Config::need($rounding, 'mode'));
        $this->inclusive = $mode === 'inclusive';
        $this->beforeDiscount = $order === 'before_discount';
        $this->defaultCompound = (bool) Config::need($calculation, 'compound_taxes');
        $this->lineScope = $scope === 'line';
        $this->allowNegative = (bool) Config::need($calculation, 'allow_negative_totals');
    }

    /**
     * @param iterable<InvoiceItemContract> $items
     * @param iterable<DiscountContract> $discounts invoice-level discounts, applied in order
     * @param iterable<TaxContract> $taxes invoice-level taxes, applied to every line
     */
    public function calculate(
        iterable $items,
        iterable $discounts = [],
        iterable $taxes = [],
        float|int|string $shipping = 0,
    ): InvoiceTotals {
        $items = array_values(is_array($items) ? $items : iterator_to_array($items, false));
        $discounts = array_values(is_array($discounts) ? $discounts : iterator_to_array($discounts, false));
        $invoiceTaxes = array_values(is_array($taxes) ? $taxes : iterator_to_array($taxes, false));

        // 1. Gross and line discounts.
        $gross = [];
        $lineDiscount = [];
        $afterLine = [];
        foreach ($items as $i => $item) {
            $gross[$i] = $this->r($this->toMinor($item->getUnitPrice(), 'Unit price') * $this->number($item->getQuantity(), 'Quantity'));

            $discount = 0.0;
            $lineDiscountDef = $item->getDiscount();
            if ($lineDiscountDef !== null && $gross[$i] > 0) {
                $discount = $lineDiscountDef->type() === 'percent'
                    ? $gross[$i] * $lineDiscountDef->value() / 100
                    : $this->toMinor($lineDiscountDef->value(), 'Discount');
                $discount = $this->r(min($discount, $gross[$i]));
            }
            $lineDiscount[$i] = $discount;
            $afterLine[$i] = $gross[$i] - $discount;
        }

        // 2. Invoice-level discounts, sequentially.
        $remaining = array_sum($afterLine);
        $invoiceDiscountDetails = [];
        $invoiceDiscountTotal = 0.0;
        foreach ($discounts as $discount) {
            $amount = 0.0;
            if ($remaining > 0) {
                $amount = $discount->type() === 'percent'
                    ? $remaining * $discount->value() / 100
                    : $this->toMinor($discount->value(), 'Discount');
                $amount = $this->r(min($amount, $remaining));
            }
            $remaining -= $amount;
            $invoiceDiscountTotal += $amount;
            $invoiceDiscountDetails[] = [
                'label' => (string) ($discount->label() ?? ''),
                'type' => $discount->type(),
                'value' => $discount->value(),
                'amount' => $amount,
            ];
        }

        $weights = array_map(fn (float $v) => max(0.0, $v), $afterLine);
        $shares = $this->allocate($invoiceDiscountTotal, $weights);

        // 3. Taxes per line.
        $lines = [];
        $sumGross = $sumLineDiscount = 0.0;
        $breakdown = []; // key => ['label','type','rate','amount' (float)]
        foreach ($items as $i => $item) {
            $payable = $afterLine[$i] - $shares[$i];
            $base = $this->beforeDiscount ? $gross[$i] : $payable;
            $lineTaxes = [...array_values($item->getTaxes()), ...$invoiceTaxes];
            $taxAmounts = $this->taxesFor($base, $lineTaxes);

            $sumGross += $gross[$i];
            $sumLineDiscount += $lineDiscount[$i];

            // Display figures for the line are rounded parts that add up exactly.
            $grossR = $this->rounder->round($gross[$i]);
            $discountR = $this->rounder->round($lineDiscount[$i]);
            $shareR = $this->rounder->round($shares[$i]);
            $payableR = $grossR - $discountR - $shareR;

            $taxRows = [];
            $taxTotalR = 0;
            foreach ($lineTaxes as $t => $tax) {
                $amountR = $this->rounder->round($taxAmounts[$t]);
                $taxTotalR += $amountR;
                $taxRows[] = [
                    'label' => $tax->label(),
                    'type' => $tax->type(),
                    'rate' => $tax->rate(),
                    'amount' => new Money($amountR, $this->currency),
                ];

                $key = $tax->label() . '|' . $tax->type() . '|' . $tax->rate();
                $breakdown[$key] ??= ['label' => $tax->label(), 'type' => $tax->type(), 'rate' => $tax->rate(), 'amount' => 0.0];
                $breakdown[$key]['amount'] += $taxAmounts[$t];
            }

            $netR = $this->inclusive ? $payableR - $taxTotalR : $payableR;

            $lines[] = new LineTotals(
                new Money($grossR, $this->currency),
                new Money($discountR, $this->currency),
                new Money($shareR, $this->currency),
                new Money($netR, $this->currency),
                $taxRows,
                new Money($taxTotalR, $this->currency),
                new Money($netR + $taxTotalR, $this->currency),
            );
        }

        // 4. Summary: round each figure once, derive the rest so the page adds up.
        $grossR = $this->rounder->round($sumGross);
        $lineDiscountsR = $this->rounder->round($sumLineDiscount);
        $invoiceDiscountR = $this->rounder->round($invoiceDiscountTotal);
        $payableR = $grossR - $lineDiscountsR - $invoiceDiscountR;

        $taxSummary = [];
        $taxTotalR = 0;
        foreach ($breakdown as $row) {
            $amountR = $this->rounder->round($row['amount']);
            $taxTotalR += $amountR;
            $taxSummary[] = [
                'label' => $row['label'],
                'type' => $row['type'],
                'rate' => $row['rate'],
                'amount' => new Money($amountR, $this->currency),
            ];
        }

        $shippingR = $this->rounder->round($this->toMinor($shipping, 'Shipping'));
        $netR = $this->inclusive ? $payableR - $taxTotalR : $payableR;
        $totalR = $netR + $taxTotalR + $shippingR;

        if ($totalR < 0 && ! $this->allowNegative) {
            throw InvoiceException::negativeTotal($this->currency->format($totalR));
        }

        $discountRows = array_map(fn (array $d) => [
            'label' => $d['label'],
            'type' => $d['type'],
            'value' => $d['value'],
            'amount' => new Money($this->rounder->round($d['amount']), $this->currency),
        ], $invoiceDiscountDetails);

        return new InvoiceTotals(
            $this->currency,
            $lines,
            new Money($grossR, $this->currency),
            new Money($lineDiscountsR, $this->currency),
            new Money($invoiceDiscountR, $this->currency),
            $discountRows,
            new Money($netR, $this->currency),
            $taxSummary,
            new Money($taxTotalR, $this->currency),
            new Money($shippingR, $this->currency),
            new Money($totalR, $this->currency),
        );
    }

    /**
     * Tax amounts (minor units, float) for one line base, in the order of $taxes.
     *
     * @param array<int, TaxContract> $taxes
     * @return array<int, float>
     */
    private function taxesFor(float $base, array $taxes): array
    {
        if ($taxes === []) {
            return [];
        }

        if (abs($base) < 1e-9) {
            return array_fill(0, count($taxes), 0.0);
        }

        $excl = $this->inclusive ? $this->extractExclusive($base, $taxes) : $base;

        $accumulated = 0.0;
        $amounts = [];
        foreach ($taxes as $tax) {
            if ($tax->type() === 'percent') {
                $taxable = $excl + ($this->isCompound($tax) ? $accumulated : 0.0);
                $amount = $this->r($taxable * $tax->rate() / 100);
            } else {
                $amount = $this->r($this->toMinor($tax->rate(), 'Tax'));
            }
            $accumulated += $amount;
            $amounts[] = $amount;
        }

        return $amounts;
    }

    /**
     * Work back from a tax-inclusive amount to the amount before tax. Every tax is linear in
     * the pre-tax amount E (amount = a x E + c), so  incl = E x (1 + sum a) + sum c.
     *
     * @param array<int, TaxContract> $taxes
     */
    private function extractExclusive(float $inclusive, array $taxes): float
    {
        $sumA = 0.0;
        $sumC = 0.0;
        foreach ($taxes as $tax) {
            if ($tax->type() === 'percent') {
                $rate = $tax->rate() / 100;
                $compound = $this->isCompound($tax);
                $a = $rate * (1 + ($compound ? $sumA : 0.0));
                $c = $rate * ($compound ? $sumC : 0.0);
            } else {
                $a = 0.0;
                $c = $this->toMinor($tax->rate(), 'Tax');
            }
            $sumA += $a;
            $sumC += $c;
        }

        return ($inclusive - $sumC) / (1 + $sumA);
    }

    /**
     * Split $total across the lines by weight. With line rounding the shares are whole
     * minor units that add up to exactly $total.
     *
     * @param array<int, float> $weights
     * @return array<int, float>
     */
    private function allocate(float $total, array $weights): array
    {
        $shares = array_fill_keys(array_keys($weights), 0.0);
        $sum = array_sum($weights);
        if ($total <= 0 || $sum <= 0) {
            return $shares;
        }

        foreach ($weights as $key => $weight) {
            $shares[$key] = $total * $weight / $sum;
        }

        if (! $this->lineScope) {
            return $shares;
        }

        $whole = [];
        $assigned = 0;
        foreach ($shares as $key => $share) {
            $whole[$key] = $this->rounder->round($share);
            $assigned += $whole[$key];
        }

        $diff = $this->rounder->round($total) - $assigned;
        foreach (array_reverse(array_keys($weights)) as $key) {
            if ($diff === 0) {
                break;
            }
            if ($weights[$key] <= 0) {
                continue;
            }
            if ($diff > 0) {
                $add = min($diff, max(0, (int) $weights[$key] - $whole[$key]));
            } else {
                $add = -min(-$diff, $whole[$key]);
            }
            $whole[$key] += $add;
            $diff -= $add;
        }

        return array_map('floatval', $whole);
    }

    private function isCompound(TaxContract $tax): bool
    {
        return $tax->compound() ?? $this->defaultCompound;
    }

    /** Round to a whole minor unit when rounding per line; otherwise keep full precision. */
    private function r(float $value): float
    {
        return $this->lineScope ? (float) $this->rounder->round($value) : $value;
    }

    private function number(mixed $value, string $what): float
    {
        if (! is_numeric($value)) {
            throw InvoiceException::notNumeric($what, $value);
        }

        return (float) $value;
    }

    private function toMinor(mixed $decimal, string $what): float
    {
        return $this->number($decimal, $what) * $this->currency->factor();
    }
}
