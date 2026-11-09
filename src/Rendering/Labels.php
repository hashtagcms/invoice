<?php

namespace HashtagCms\Invoice\Rendering;

use Illuminate\Contracts\Translation\Translator;

/**
 * Every piece of fixed text on an invoice. Defaults come from the translation file
 * (resources/lang), config `labels` overrides them, and ->label() overrides both.
 */
final class Labels
{
    public const KEYS = [
        'title', 'serial', 'date', 'due_date', 'seller', 'buyer', 'tax_id', 'email', 'phone',
        'item', 'description', 'quantity', 'unit_price', 'discount', 'tax', 'amount',
        'subtotal', 'invoice_discount', 'shipping', 'tax_total', 'tax_included', 'total', 'notes', 'terms',
        'hsn', 'rate', 'taxable_value', 'tax_amount', 'taxable_amount', 'place_of_supply', 'customer_details',
        'billing_address', 'shipping_address', 'total_items', 'amount_in_words', 'amount_payable', 'pay_upi', 'bank_details',
        'for', 'signatory',
    ];

    public function __construct(private readonly Translator $translator)
    {
    }

    /**
     * @param array<string, mixed> $settings
     * @return array<string, string>
     */
    public function resolve(array $settings, ?string $locale = null): array
    {
        $locale ??= $settings['formats']['locale'] ?? null;
        $labels = [];

        foreach (self::KEYS as $key) {
            $path = "hashtagcms-invoice::invoice.{$key}";
            $text = $this->translator->get($path, [], $locale);
            $labels[$key] = is_string($text) && $text !== $path ? $text : $key;
        }

        foreach ((array) ($settings['labels'] ?? []) as $key => $text) {
            if (is_string($text) && $text !== '') {
                $labels[$key] = $text;
            }
        }

        return $labels;
    }
}
