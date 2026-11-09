<?php

namespace HashtagCms\Invoice\Http\Forms;

use HashtagCms\Invoice\Builder\InvoiceBuilder;
use HashtagCms\Invoice\Data\Buyer;
use HashtagCms\Invoice\Data\Discount;
use HashtagCms\Invoice\Data\InvoiceItem;
use HashtagCms\Invoice\Data\Tax;
use HashtagCms\Invoice\InvoiceManager;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator as ValidatorInstance;

/**
 * Validation and builder wiring for the admin "Create Invoice" form.
 */
final class InvoiceForm
{
    public function __construct(private readonly InvoiceManager $invoices)
    {
    }

    /**
     * Rows the user added but left completely empty are ignored.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function clean(array $input): array
    {
        $items = is_array($input['items'] ?? null) ? $input['items'] : [];
        $input['items'] = array_values(array_filter($items, function ($row) {
            if (! is_array($row)) {
                return false;
            }

            return trim((string) ($row['title'] ?? '')) !== ''
                || trim((string) ($row['unit_price'] ?? '')) !== ''
                || trim((string) ($row['description'] ?? '')) !== '';
        }));

        return $input;
    }

    /**
     * @param array<string, mixed> $input cleaned input
     */
    public function validator(array $input, int $siteId): ValidatorInstance
    {
        $settings = $this->invoices->settings()->resolve(null, $siteId);
        $currencies = array_keys((array) ($settings['currency']['definitions'] ?? []));
        $templates = array_keys((array) ($settings['template']['templates'] ?? []));
        $kinds = Rule::in(['percent', 'fixed']);
        $profiles = array_keys((array) config('hashtagcms-invoice.profiles', []));

        $validator = Validator::make($input, [
            'buyer.name' => ['required', 'string', 'max:255'],
            'buyer.address' => ['nullable', 'string', 'max:1000'],
            'buyer.email' => ['nullable', 'email', 'max:255'],
            'buyer.phone' => ['nullable', 'string', 'max:64'],
            'buyer.tax_id' => ['nullable', 'string', 'max:64'],
            'profile' => ['nullable', Rule::in($profiles)],
            'currency' => ['nullable', Rule::in($currencies)],
            'place_of_supply' => ['nullable', 'string', 'max:100'],
            'shipping_address' => ['nullable', 'string', 'max:1000'],
            'date' => ['required', 'date'],
            'due_in' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'template' => ['nullable', Rule::in($templates)],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.title' => ['required', 'string', 'max:255'],
            'items.*.description' => ['nullable', 'string', 'max:2000'],
            'items.*.unit_price' => ['required', 'numeric', 'between:-999999999,999999999'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'items.*.unit' => ['nullable', 'string', 'max:32'],
            'items.*.hsn' => ['nullable', 'string', 'max:32'],
            'items.*.gst_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'items.*.discount_type' => ['nullable', $kinds],
            'items.*.discount_value' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'items.*.tax_label' => ['required_with:items.*.tax_rate', 'nullable', 'string', 'max:64'],
            'items.*.tax_type' => ['nullable', $kinds],
            'items.*.tax_rate' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'discount_type' => ['nullable', $kinds],
            'discount_value' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'discount_label' => ['nullable', 'string', 'max:64'],
            'shipping' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'terms' => ['nullable', 'string', 'max:2000'],
        ]);

        $validator->after(function (ValidatorInstance $v) use ($input) {
            $this->checkDiscount($v, 'discount_type', 'discount_value', $input['discount_type'] ?? null, $input['discount_value'] ?? null);
            foreach ((array) ($input['items'] ?? []) as $i => $row) {
                $this->checkDiscount($v, "items.{$i}.discount_type", "items.{$i}.discount_value", $row['discount_type'] ?? null, $row['discount_value'] ?? null);
            }
        });

        return $validator;
    }

    /**
     * Turn validated input into a builder (nothing is issued yet).
     *
     * @param array<string, mixed> $input cleaned, validated input
     */
    public function builder(array $input, int $siteId): InvoiceBuilder
    {
        $buyer = (array) $input['buyer'];
        $builder = $this->invoices->make($this->filled($input['profile'] ?? null) ? (string) $input['profile'] : null)
            ->siteId($siteId)
            ->date((string) $input['date'])
            ->buyer(new Buyer(
                $this->text($buyer['name'] ?? null),
                $this->text($buyer['address'] ?? null),
                $this->text($buyer['email'] ?? null),
                $this->text($buyer['phone'] ?? null),
                $this->text($buyer['tax_id'] ?? null),
            ));

        // Blank currency / template means "whatever the document type and site settings say".
        if ($this->filled($input['currency'] ?? null)) {
            $builder->currency((string) $input['currency']);
        }
        if ($this->filled($input['template'] ?? null)) {
            $builder->template((string) $input['template']);
        }
        if ($this->filled($input['place_of_supply'] ?? null)) {
            $builder->placeOfSupply(trim((string) $input['place_of_supply']));
        }
        if ($this->filled($input['shipping_address'] ?? null)) {
            $builder->shippingAddress(trim((string) $input['shipping_address']));
        }

        if ($this->filled($input['due_in'] ?? null)) {
            $builder->dueIn((int) $input['due_in']);
        }

        foreach ($input['items'] as $row) {
            $item = InvoiceItem::make((string) $row['title'])
                ->description($this->text($row['description'] ?? null))
                ->unitPrice($row['unit_price'])
                ->quantity($row['quantity'])
                ->unit($this->text($row['unit'] ?? null));

            $meta = [];
            if ($this->filled($row['hsn'] ?? null)) {
                $meta['hsn'] = trim((string) $row['hsn']);
            }
            if ($this->filled($row['gst_rate'] ?? null)) {
                $meta['gst_rate'] = (float) $row['gst_rate'];
            }
            if ($meta !== []) {
                $item->meta($meta);
            }

            if ($this->filled($row['discount_value'] ?? null)) {
                $item->discount($this->discount($row['discount_type'] ?? null, $row['discount_value'], null));
            }
            if ($this->filled($row['tax_rate'] ?? null)) {
                $item->tax($this->tax((string) $row['tax_label'], $row['tax_type'] ?? null, $row['tax_rate']));
            }

            $builder->addItem($item);
        }

        if ($this->filled($input['discount_value'] ?? null)) {
            $builder->discount($this->discount($input['discount_type'] ?? null, $input['discount_value'], $this->text($input['discount_label'] ?? null)));
        }
        if ($this->filled($input['shipping'] ?? null)) {
            $builder->shipping($input['shipping']);
        }

        return $builder->notes($this->text($input['notes'] ?? null))->terms($this->text($input['terms'] ?? null));
    }

    private function checkDiscount(ValidatorInstance $v, string $typeKey, string $valueKey, mixed $type, mixed $value): void
    {
        if (! $this->filled($value)) {
            return;
        }
        if (! $this->filled($type)) {
            $v->errors()->add($typeKey, 'Choose whether the discount is a percentage or a fixed amount.');

            return;
        }
        if ($type === 'percent' && is_numeric($value) && (float) $value > 100) {
            $v->errors()->add($valueKey, 'A percentage discount cannot be more than 100.');
        }
    }

    private function discount(mixed $type, mixed $value, ?string $label): Discount
    {
        return $type === 'fixed' ? Discount::fixed($value, $label) : Discount::percent($value, $label);
    }

    private function tax(string $label, mixed $type, mixed $rate): Tax
    {
        return $type === 'fixed' ? Tax::fixed($label, $rate) : Tax::percent($label, $rate);
    }

    private function filled(mixed $value): bool
    {
        return $value !== null && trim((string) $value) !== '';
    }

    private function text(mixed $value): ?string
    {
        return $this->filled($value) ? trim((string) $value) : null;
    }
}
