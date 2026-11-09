<?php

namespace HashtagCms\Invoice\Data;

use HashtagCms\Invoice\Contracts\DiscountContract;
use HashtagCms\Invoice\Contracts\InvoiceItemContract;
use HashtagCms\Invoice\Contracts\TaxContract;
use HashtagCms\Invoice\Exceptions\InvoiceException;

/**
 * Default, fluent invoice line:
 *
 *   InvoiceItem::make('Hosting')->unitPrice(19.99)->quantity(3)->tax(Tax::percent('VAT', 21))
 */
class InvoiceItem implements InvoiceItemContract
{
    protected string $title;
    protected ?string $description = null;
    protected float|int|string $unitPrice = 0;
    protected float|int|string $quantity = 1;
    protected ?string $unit = null;
    protected ?DiscountContract $discount = null;
    /** @var array<int, TaxContract> */
    protected array $taxes = [];
    /** @var array<string, mixed> */
    protected array $meta = [];

    public function __construct(string $title = '')
    {
        $this->title = $title;
    }

    public static function make(string $title = ''): static
    {
        return new static($title);
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): static
    {
        $item = new static((string) ($data['title'] ?? ''));
        $item->description($data['description'] ?? null);
        if (isset($data['unit_price']) || isset($data['unitPrice'])) {
            $item->unitPrice($data['unit_price'] ?? $data['unitPrice']);
        }
        if (isset($data['quantity'])) {
            $item->quantity($data['quantity']);
        }
        $item->unit($data['unit'] ?? null);
        if (! empty($data['discount'])) {
            $item->discount($data['discount']);
        }
        foreach ((array) ($data['taxes'] ?? []) as $tax) {
            $item->tax($tax);
        }
        $item->meta((array) ($data['meta'] ?? []));

        return $item;
    }

    /** Accepts an item object or an array. */
    public static function from(InvoiceItemContract|array $item): InvoiceItemContract
    {
        return $item instanceof InvoiceItemContract ? $item : static::fromArray($item);
    }

    public function title(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function description(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function unitPrice(float|int|string $price): static
    {
        if (! is_numeric($price)) {
            throw InvoiceException::notNumeric('Unit price', $price);
        }
        $this->unitPrice = $price;

        return $this;
    }

    public function quantity(float|int|string $quantity): static
    {
        if (! is_numeric($quantity)) {
            throw InvoiceException::notNumeric('Quantity', $quantity);
        }
        $this->quantity = $quantity;

        return $this;
    }

    public function unit(?string $unit): static
    {
        $this->unit = $unit;

        return $this;
    }

    public function discount(DiscountContract|array|null $discount): static
    {
        $this->discount = $discount === null ? null : Discount::from($discount);

        return $this;
    }

    /** Add one tax to this line. */
    public function tax(TaxContract|array $tax): static
    {
        $this->taxes[] = Tax::from($tax);

        return $this;
    }

    /** Replace the taxes of this line. */
    public function taxes(array $taxes): static
    {
        $this->taxes = [];
        foreach ($taxes as $tax) {
            $this->tax($tax);
        }

        return $this;
    }

    /** @param array<string, mixed> $meta */
    public function meta(array $meta): static
    {
        $this->meta = $meta;

        return $this;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getUnitPrice(): float|int|string
    {
        return $this->unitPrice;
    }

    public function getQuantity(): float|int|string
    {
        return $this->quantity;
    }

    public function getUnit(): ?string
    {
        return $this->unit;
    }

    public function getDiscount(): ?DiscountContract
    {
        return $this->discount;
    }

    public function getTaxes(): array
    {
        return $this->taxes;
    }

    public function getMeta(): array
    {
        return $this->meta;
    }

    /** Plain-array form of any item (display data only; discount/taxes are captured in the totals). */
    public static function export(InvoiceItemContract $item): array
    {
        return [
            'title' => $item->getTitle(),
            'description' => $item->getDescription(),
            'unit_price' => $item->getUnitPrice(),
            'quantity' => $item->getQuantity(),
            'unit' => $item->getUnit(),
            'meta' => $item->getMeta(),
        ];
    }
}
