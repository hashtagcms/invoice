<?php

namespace HashtagCms\Invoice\Data;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use HashtagCms\Invoice\Contracts\InvoiceContract;
use HashtagCms\Invoice\Contracts\InvoiceItemContract;
use HashtagCms\Invoice\Contracts\PartyContract;

/**
 * A fully resolved invoice: every figure is computed, every setting is applied.
 * Templates and PDF drivers only ever read this object.
 */
final class Invoice implements InvoiceContract
{
    /**
     * @param array<int, InvoiceItemContract> $items one per entry of $totals->lines
     * @param array<string, string> $labels
     * @param string|array<int, float|int> $paper
     * @param array<string, string> $margins
     * @param array<string, mixed> $payment bank (label => value), upi, qr (image src), signature (image src), signatory
     * @param array<string, string> $style template look (e.g. accent colour)
     * @param array<string, mixed> $meta
     */
    public function __construct(
        private readonly SerialNumber $serial,
        private readonly PartyContract $seller,
        private readonly PartyContract $buyer,
        private readonly Currency $currency,
        private readonly CarbonImmutable $date,
        private readonly ?CarbonImmutable $dueDate,
        private readonly array $items,
        private readonly InvoiceTotals $totals,
        private readonly ?string $notes,
        private readonly ?string $terms,
        private readonly ?string $footer,
        private readonly ?string $logo,
        private readonly string $template,
        private readonly array $labels,
        private readonly string $dateFormat,
        private readonly int $quantityDecimals,
        private readonly string|array $paper,
        private readonly string $orientation,
        private readonly array $margins,
        private readonly ?string $font,
        private readonly string $status,
        private readonly bool $taxInclusive = false,
        private readonly array $payment = [],
        private readonly array $style = [],
        private readonly array $meta = [],
        private readonly ?string $locale = null,
    ) {
    }

    public function serial(): SerialNumber
    {
        return $this->serial;
    }

    public function seller(): PartyContract
    {
        return $this->seller;
    }

    public function buyer(): PartyContract
    {
        return $this->buyer;
    }

    public function currency(): Currency
    {
        return $this->currency;
    }

    public function date(): CarbonImmutable
    {
        return $this->date;
    }

    public function dueDate(): ?CarbonImmutable
    {
        return $this->dueDate;
    }

    /** @return array<int, InvoiceItemContract> */
    public function items(): array
    {
        return $this->items;
    }

    /**
     * Item and its computed amounts, paired.
     *
     * @return array<int, array{item: InvoiceItemContract, totals: LineTotals}>
     */
    public function lines(): array
    {
        $lines = [];
        foreach ($this->items as $index => $item) {
            $lines[] = ['item' => $item, 'totals' => $this->totals->lines[$index]];
        }

        return $lines;
    }

    public function totals(): InvoiceTotals
    {
        return $this->totals;
    }

    public function notes(): ?string
    {
        return $this->notes;
    }

    public function terms(): ?string
    {
        return $this->terms;
    }

    public function footer(): ?string
    {
        return $this->footer;
    }

    public function logo(): ?string
    {
        return $this->logo;
    }

    public function template(): string
    {
        return $this->template;
    }

    /** @return array<string, string> */
    public function labels(): array
    {
        return $this->labels;
    }

    public function label(string $key): string
    {
        return $this->labels[$key] ?? $key;
    }

    public function dateFormat(): string
    {
        return $this->dateFormat;
    }

    public function quantityDecimals(): int
    {
        return $this->quantityDecimals;
    }

    /** @return string|array<int, float|int> */
    public function paper(): string|array
    {
        return $this->paper;
    }

    public function orientation(): string
    {
        return $this->orientation;
    }

    /** @return array<string, string> */
    public function margins(): array
    {
        return $this->margins;
    }

    public function font(): ?string
    {
        return $this->font;
    }

    public function status(): string
    {
        return $this->status;
    }

    /** True when prices already contain tax (tax rows are then informational). */
    public function taxInclusive(): bool
    {
        return $this->taxInclusive;
    }

    /** @return array<string, mixed> */
    public function payment(): array
    {
        return $this->payment;
    }

    /** @return array<string, string> bank detail label => value */
    public function bank(): array
    {
        return array_map('strval', (array) ($this->payment['bank'] ?? []));
    }

    public function upi(): ?string
    {
        return $this->payment['upi'] ?? null;
    }

    /** Image source (data: URI) of the payment QR code, if any. */
    public function qrCode(): ?string
    {
        return $this->payment['qr'] ?? null;
    }

    public function signature(): ?string
    {
        return $this->payment['signature'] ?? null;
    }

    public function signatory(): ?string
    {
        return $this->payment['signatory'] ?? null;
    }

    public function style(string $key, ?string $default = null): ?string
    {
        $value = $this->style[$key] ?? null;

        return $value === null || $value === '' ? $default : (string) $value;
    }

    public function placeOfSupply(): ?string
    {
        return $this->meta['place_of_supply'] ?? null;
    }

    /** @return array<int, string> */
    public function shippingAddress(): array
    {
        $address = $this->meta['shipping_address'] ?? [];

        return is_array($address) ? array_values($address) : array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) $address) ?: [])));
    }

    /** e.g. "ORIGINAL FOR RECIPIENT" */
    public function copyLabel(): ?string
    {
        return $this->meta['copy_label'] ?? null;
    }

    /** Total in words ("INR Nineteen Thousand ... Only."), or null when the currency has no unit name. */
    public function amountInWords(): ?string
    {
        return \HashtagCms\Invoice\Support\AmountInWords::for($this->totals->total);
    }

    /** Sum of the quantities of all lines. */
    public function totalQuantity(): float
    {
        return array_sum(array_map(fn (InvoiceItemContract $item) => (float) $item->getQuantity(), $this->items));
    }

    /** @return array<string, mixed> */
    public function meta(): array
    {
        return $this->meta;
    }

    public function locale(): ?string
    {
        return $this->locale;
    }

    // ----- display helpers (used by templates) -------------------------------------------

    public function money(Money $money): string
    {
        return $money->format();
    }

    public function formatDate(?DateTimeInterface $date): string
    {
        return $date === null ? '' : $date->format($this->dateFormat);
    }

    public function formatQuantity(float|int|string $quantity): string
    {
        $text = number_format((float) $quantity, $this->quantityDecimals, '.', '');

        return $this->quantityDecimals > 0 ? rtrim(rtrim($text, '0'), '.') : $text;
    }

    // ----- (de)serialisation -------------------------------------------------------------

    /** @return array<string, mixed> JSON-safe snapshot; Invoice::fromArray() restores it. */
    public function toArray(): array
    {
        return [
            'serial' => $this->serial->toArray(),
            'seller' => Party::export($this->seller),
            'buyer' => Party::export($this->buyer),
            'currency' => $this->currency->toArray(),
            'date' => $this->date->toIso8601String(),
            'due_date' => $this->dueDate?->toIso8601String(),
            'items' => array_map(fn (InvoiceItemContract $item) => InvoiceItem::export($item), $this->items),
            'totals' => $this->totals->toArray(),
            'notes' => $this->notes,
            'terms' => $this->terms,
            'footer' => $this->footer,
            'logo' => $this->logo,
            'template' => $this->template,
            'labels' => $this->labels,
            'date_format' => $this->dateFormat,
            'quantity_decimals' => $this->quantityDecimals,
            'pdf' => [
                'paper' => $this->paper,
                'orientation' => $this->orientation,
                'margins' => $this->margins,
                'font' => $this->font,
            ],
            'status' => $this->status,
            'tax_inclusive' => $this->taxInclusive,
            'payment' => $this->payment,
            'style' => $this->style,
            'meta' => $this->meta,
            'locale' => $this->locale,
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $currency = Currency::fromArray((string) $data['currency']['code'], $data['currency']);
        $pdf = (array) ($data['pdf'] ?? []);

        return new self(
            serial: SerialNumber::fromArray($data['serial']),
            seller: Seller::fromArray((array) $data['seller']),
            buyer: Buyer::fromArray((array) $data['buyer']),
            currency: $currency,
            date: CarbonImmutable::parse($data['date']),
            dueDate: ! empty($data['due_date']) ? CarbonImmutable::parse($data['due_date']) : null,
            items: array_map(fn (array $item) => InvoiceItem::fromArray($item), (array) $data['items']),
            totals: InvoiceTotals::fromArray((array) $data['totals'], $currency),
            notes: $data['notes'] ?? null,
            terms: $data['terms'] ?? null,
            footer: $data['footer'] ?? null,
            logo: $data['logo'] ?? null,
            template: (string) $data['template'],
            labels: (array) ($data['labels'] ?? []),
            dateFormat: (string) $data['date_format'],
            quantityDecimals: (int) $data['quantity_decimals'],
            paper: $pdf['paper'],
            orientation: (string) $pdf['orientation'],
            margins: (array) ($pdf['margins'] ?? []),
            font: $pdf['font'] ?? null,
            status: (string) $data['status'],
            taxInclusive: (bool) ($data['tax_inclusive'] ?? false),
            payment: (array) ($data['payment'] ?? []),      // invoices stored before these existed have none
            style: (array) ($data['style'] ?? []),
            meta: (array) ($data['meta'] ?? []),
            locale: $data['locale'] ?? null,
        );
    }
}
