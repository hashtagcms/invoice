<?php

namespace HashtagCms\Invoice\Data;

/**
 * Computed amounts of one invoice line.
 *
 *   net   = gross - discount - invoiceDiscount           (exclusive mode)
 *         = gross - discount - invoiceDiscount - tax     (inclusive mode)
 *   total = net + taxTotal
 */
final class LineTotals
{
    /**
     * @param array<int, array{label: string, type: string, rate: float, amount: Money}> $taxes
     */
    public function __construct(
        public readonly Money $gross,
        public readonly Money $discount,
        public readonly Money $invoiceDiscount,
        public readonly Money $net,
        public readonly array $taxes,
        public readonly Money $taxTotal,
        public readonly Money $total,
    ) {
    }

    /** @return array<string, mixed> minor units */
    public function toArray(): array
    {
        return [
            'gross' => $this->gross->amount,
            'discount' => $this->discount->amount,
            'invoice_discount' => $this->invoiceDiscount->amount,
            'net' => $this->net->amount,
            'taxes' => array_map(fn (array $t) => [
                'label' => $t['label'], 'type' => $t['type'], 'rate' => $t['rate'], 'amount' => $t['amount']->amount,
            ], $this->taxes),
            'tax_total' => $this->taxTotal->amount,
            'total' => $this->total->amount,
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data, Currency $currency): self
    {
        $m = fn ($v) => new Money((int) $v, $currency);

        return new self(
            $m($data['gross']),
            $m($data['discount']),
            $m($data['invoice_discount']),
            $m($data['net']),
            array_map(fn (array $t) => [
                'label' => (string) $t['label'], 'type' => (string) $t['type'], 'rate' => (float) $t['rate'], 'amount' => $m($t['amount']),
            ], $data['taxes'] ?? []),
            $m($data['tax_total']),
            $m($data['total']),
        );
    }
}
