<?php

namespace HashtagCms\Invoice\Data;

/**
 * Computed amounts of a whole invoice. Always:  total = net + taxTotal + shipping
 * and (exclusive mode) net = gross - lineDiscounts - invoiceDiscount.
 */
final class InvoiceTotals
{
    /**
     * @param array<int, LineTotals> $lines
     * @param array<int, array{label: string, type: string, value: float, amount: Money}> $invoiceDiscounts
     * @param array<int, array{label: string, type: string, rate: float, amount: Money}> $taxes tax breakdown
     */
    public function __construct(
        public readonly Currency $currency,
        public readonly array $lines,
        public readonly Money $gross,
        public readonly Money $lineDiscounts,
        public readonly Money $invoiceDiscount,
        public readonly array $invoiceDiscounts,
        public readonly Money $net,
        public readonly array $taxes,
        public readonly Money $taxTotal,
        public readonly Money $shipping,
        public readonly Money $total,
    ) {
    }

    /** @return array<string, mixed> minor units plus formatted strings for the summary */
    public function toArray(): array
    {
        $money = fn (Money $m) => $m->amount;

        return [
            'lines' => array_map(fn (LineTotals $l) => $l->toArray(), $this->lines),
            'gross' => $money($this->gross),
            'line_discounts' => $money($this->lineDiscounts),
            'invoice_discount' => $money($this->invoiceDiscount),
            'invoice_discounts' => array_map(fn (array $d) => [
                'label' => $d['label'], 'type' => $d['type'], 'value' => $d['value'], 'amount' => $d['amount']->amount,
            ], $this->invoiceDiscounts),
            'net' => $money($this->net),
            'taxes' => array_map(fn (array $t) => [
                'label' => $t['label'], 'type' => $t['type'], 'rate' => $t['rate'], 'amount' => $t['amount']->amount,
            ], $this->taxes),
            'tax_total' => $money($this->taxTotal),
            'shipping' => $money($this->shipping),
            'total' => $money($this->total),
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data, Currency $currency): self
    {
        $m = fn ($v) => new Money((int) $v, $currency);

        return new self(
            $currency,
            array_map(fn (array $l) => LineTotals::fromArray($l, $currency), $data['lines'] ?? []),
            $m($data['gross']),
            $m($data['line_discounts']),
            $m($data['invoice_discount']),
            array_map(fn (array $d) => [
                'label' => (string) $d['label'], 'type' => (string) $d['type'], 'value' => (float) $d['value'], 'amount' => $m($d['amount']),
            ], $data['invoice_discounts'] ?? []),
            $m($data['net']),
            array_map(fn (array $t) => [
                'label' => (string) $t['label'], 'type' => (string) $t['type'], 'rate' => (float) $t['rate'], 'amount' => $m($t['amount']),
            ], $data['taxes'] ?? []),
            $m($data['tax_total']),
            $m($data['shipping']),
            $m($data['total']),
        );
    }
}
