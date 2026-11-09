<?php

namespace HashtagCms\Invoice\Builder;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use HashtagCms\Invoice\Calculation\TotalsCalculator;
use HashtagCms\Invoice\Contracts\DiscountContract;
use HashtagCms\Invoice\Contracts\InvoiceItemContract;
use HashtagCms\Invoice\Contracts\PartyContract;
use HashtagCms\Invoice\Contracts\TaxContract;
use HashtagCms\Invoice\Data\Discount;
use HashtagCms\Invoice\Data\Invoice;
use HashtagCms\Invoice\Data\InvoiceItem;
use HashtagCms\Invoice\Data\InvoiceTotals;
use HashtagCms\Invoice\Data\Party;
use HashtagCms\Invoice\Data\SerialNumber;
use HashtagCms\Invoice\Data\Tax;
use HashtagCms\Invoice\Events\InvoiceGenerated;
use HashtagCms\Invoice\Events\InvoiceSaved;
use HashtagCms\Invoice\Exceptions\InvoiceException;
use HashtagCms\Invoice\InvoiceManager;
use HashtagCms\Invoice\Pdf\PdfResult;
use HashtagCms\Invoice\Support\Arr;
use HashtagCms\Invoice\Support\Config;
use HashtagCms\Invoice\Support\Tokens;
use HashtagCms\Invoice\Support\UpiQr;
use HashtagCms\Invoice\Tax\TaxedItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Response;

/**
 * Fluent invoice builder.
 *
 *   Invoices::make()
 *       ->buyer(new Buyer(name: 'Acme'))
 *       ->addItem(InvoiceItem::make('Hosting')->unitPrice(19.99)->quantity(3))
 *       ->download();
 *
 * Preview methods (html, totals, preview, toArray) never consume a serial number.
 * Output methods (pdf, stream, download, save, persist) finalise the invoice: the serial
 * number is issued once and the builder becomes read-only.
 */
final class InvoiceBuilder
{
    private ?int $siteId = null;

    /** @var array<string, mixed> nested setting overrides from the fluent setters */
    private array $overrides = [];

    private ?PartyContract $seller = null;
    private ?PartyContract $buyer = null;
    private ?int $sequence = null;
    private ?string $explicitSerial = null;
    private ?DateTimeInterface $date = null;
    private ?DateTimeInterface $dueDate = null;
    private ?int $dueInDays = null;

    /** @var array<int, InvoiceItemContract> */
    private array $items = [];
    /** @var array<int, DiscountContract> */
    private array $discounts = [];
    /** @var array<int, TaxContract> */
    private array $taxes = [];
    private float|int|string $shipping = 0;

    private ?string $notes = null;
    private ?string $terms = null;
    private ?string $footer = null;
    private ?string $logo = null;
    private ?string $status = null;
    /** @var array<string, mixed> */
    private array $meta = [];

    private ?Invoice $final = null;
    /** @var array<string, mixed>|null */
    private ?array $finalSettings = null;
    private ?Model $record = null;

    public function __construct(private readonly InvoiceManager $manager, private readonly ?string $profile = null)
    {
    }

    public static function make(?string $profile = null): self
    {
        return app(InvoiceManager::class)->make($profile);
    }

    // ----- setters -------------------------------------------------------------------------

    public function siteId(int $siteId): self
    {
        $this->assertOpen();
        $this->siteId = $siteId;

        return $this;
    }

    public function seller(PartyContract|array $seller): self
    {
        $this->assertOpen();
        $this->seller = Party::from($seller);

        return $this;
    }

    public function buyer(PartyContract|array $buyer): self
    {
        $this->assertOpen();
        $this->buyer = Party::from($buyer);

        return $this;
    }

    public function series(string $series): self
    {
        return $this->with('serial.series', $series);
    }

    /** Use this sequence number instead of drawing the next one from the counter. */
    public function sequence(int $sequence): self
    {
        $this->assertOpen();
        if ($sequence < 1) {
            throw new InvoiceException('The sequence number must be 1 or higher.');
        }
        $this->sequence = $sequence;

        return $this;
    }

    /** Use this exact serial number (nothing is drawn from the counter). */
    public function serial(string $serial): self
    {
        $this->assertOpen();
        if (trim($serial) === '') {
            throw new InvoiceException('The serial number cannot be empty.');
        }
        $this->explicitSerial = trim($serial);

        return $this;
    }

    public function currency(string $code): self
    {
        return $this->with('currency.default', strtoupper($code));
    }

    public function date(DateTimeInterface|string $date): self
    {
        $this->assertOpen();
        $this->date = is_string($date) ? CarbonImmutable::parse($date) : $date;

        return $this;
    }

    public function dueDate(DateTimeInterface|string $date): self
    {
        $this->assertOpen();
        $this->dueDate = is_string($date) ? CarbonImmutable::parse($date) : $date;
        $this->dueInDays = null;

        return $this;
    }

    /** Due this many days after the invoice date. */
    public function dueIn(int $days): self
    {
        $this->assertOpen();
        if ($days < 0) {
            throw new InvoiceException('dueIn() needs zero or more days.');
        }
        $this->dueInDays = $days;
        $this->dueDate = null;

        return $this;
    }

    public function addItem(InvoiceItemContract|array $item): self
    {
        $this->assertOpen();
        $this->items[] = InvoiceItem::from($item);

        return $this;
    }

    /** @param iterable<InvoiceItemContract|array<string, mixed>> $items */
    public function addItems(iterable $items): self
    {
        foreach ($items as $item) {
            $this->addItem($item);
        }

        return $this;
    }

    /** Add an invoice-level discount (applied in the order added). */
    public function discount(DiscountContract|array $discount): self
    {
        $this->assertOpen();
        $this->discounts[] = Discount::from($discount);

        return $this;
    }

    /** Add an invoice-level tax (applied to every line). */
    public function tax(TaxContract|array $tax): self
    {
        $this->assertOpen();
        $this->taxes[] = Tax::from($tax);

        return $this;
    }

    public function shipping(float|int|string $amount): self
    {
        $this->assertOpen();
        if (! is_numeric($amount)) {
            throw InvoiceException::notNumeric('Shipping', $amount);
        }
        $this->shipping = $amount;

        return $this;
    }

    public function notes(?string $notes): self
    {
        $this->assertOpen();
        $this->notes = $notes;

        return $this;
    }

    public function terms(?string $terms): self
    {
        $this->assertOpen();
        $this->terms = $terms;

        return $this;
    }

    public function footer(?string $footer): self
    {
        $this->assertOpen();
        $this->footer = $footer;

        return $this;
    }

    public function logo(?string $logo): self
    {
        $this->assertOpen();
        $this->logo = $logo;

        return $this;
    }

    public function status(string $status): self
    {
        $this->assertOpen();
        $this->status = $status;

        return $this;
    }

    /** @param array<string, mixed> $meta */
    public function meta(array $meta): self
    {
        $this->assertOpen();
        $this->meta = $meta;

        return $this;
    }

    /** Where the goods/services are supplied (GST: "09-UTTARPRADESH"). Shown by templates that print it. */
    public function placeOfSupply(?string $place): self
    {
        return $this->setMeta('place_of_supply', $place);
    }

    /** @param array<int, string>|string|null $address lines, or a string split on new lines */
    public function shippingAddress(array|string|null $address): self
    {
        return $this->setMeta('shipping_address', $address);
    }

    /**
     * Text such as "ORIGINAL FOR RECIPIENT" / "DUPLICATE FOR SUPPLIER".
     * null = use the default from settings, '' = print no label on this invoice.
     */
    public function copyLabel(?string $label): self
    {
        return $this->setMeta('copy_label', $label);
    }

    private function setMeta(string $key, mixed $value): self
    {
        $this->assertOpen();
        if ($value === null || $value === []) {
            unset($this->meta[$key]);
        } else {
            $this->meta[$key] = $value;
        }

        return $this;
    }

    public function label(string $key, string $text): self
    {
        return $this->with("labels.{$key}", $text);
    }

    public function locale(?string $locale): self
    {
        return $this->with('formats.locale', $locale);
    }

    public function dateFormat(string $format): self
    {
        return $this->with('formats.date', $format);
    }

    public function template(string $name): self
    {
        return $this->with('template.default', $name);
    }

    public function paper(string $paper, ?string $orientation = null): self
    {
        $this->with('pdf.paper', $paper);

        return $orientation === null ? $this : $this->with('pdf.orientation', $orientation);
    }

    public function orientation(string $orientation): self
    {
        return $this->with('pdf.orientation', $orientation);
    }

    public function pdfDriver(string $driver): self
    {
        return $this->with('pdf.driver', $driver);
    }

    public function filename(string $pattern): self
    {
        return $this->with('pdf.filename', $pattern);
    }

    public function disk(string $disk): self
    {
        return $this->with('storage.disk', $disk);
    }

    public function path(string $pattern): self
    {
        return $this->with('storage.path', $pattern);
    }

    public function taxMode(string $mode): self
    {
        return $this->with('calculation.tax_mode', $mode);
    }

    public function taxOrder(string $order): self
    {
        return $this->with('calculation.tax_order', $order);
    }

    public function compoundTaxes(bool $compound = true): self
    {
        return $this->with('calculation.compound_taxes', $compound);
    }

    public function rounding(string $mode, ?string $scope = null): self
    {
        $this->with('calculation.rounding.mode', $mode);

        return $scope === null ? $this : $this->with('calculation.rounding.scope', $scope);
    }

    /**
     * Override any setting by its dotted key for this invoice only,
     * e.g. ->with('pdf.margins', ['top' => '20mm', ...]).
     */
    public function with(string $key, mixed $value): self
    {
        $this->assertOpen();
        \Illuminate\Support\Arr::set($this->overrides, $key, $value);

        return $this;
    }

    // ----- previews (never consume a serial number) ---------------------------------------

    /** @return array<string, mixed> the fully resolved settings for this invoice */
    public function settings(): array
    {
        return Arr::merge(
            $this->manager->settings()->resolve($this->profile, $this->siteId),
            $this->overrides
        );
    }

    public function totals(): InvoiceTotals
    {
        $settings = $this->settings();
        $currency = $this->manager->currencies()->resolve((string) Config::need($settings, 'currency.default'), $settings);

        return (new TotalsCalculator($currency, (array) Config::need($settings, 'calculation')))
            ->calculate($this->itemsWithAutomaticTaxes($settings), $this->discounts, $this->taxes, $this->shipping);
    }

    /** The invoice as it would be issued now. The serial shown is the next one, not yet reserved. */
    public function preview(): Invoice
    {
        if ($this->final !== null) {
            return $this->final;
        }

        $settings = $this->settings();
        $date = $this->invoiceDate($settings);

        return $this->assemble($settings, $date, false);
    }

    public function html(): string
    {
        return $this->manager->renderer()->html($this->final ?? $this->preview(), $this->finalSettings ?? $this->settings());
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->preview()->toArray();
    }

    // ----- output (finalises the invoice) -------------------------------------------------

    public function pdf(): PdfResult
    {
        $result = $this->renderFinal();
        $this->recordOnce();

        return $result;
    }

    public function stream(?string $filename = null): Response
    {
        return $this->pdf()->stream($filename);
    }

    public function download(?string $filename = null): Response
    {
        return $this->pdf()->download($filename);
    }

    /**
     * Write the document to a disk. Returns the path.
     */
    public function save(?string $disk = null, ?string $path = null): string
    {
        $result = $this->renderFinal();
        $invoice = $this->final;
        $settings = $this->finalSettings;

        $disk ??= (string) Config::need($settings, 'storage.disk');
        $pattern = $path ?? (string) Config::need($settings, 'storage.path');
        $target = Tokens::path(Tokens::replace(
            $pattern,
            $this->manager->renderer()->tokens($invoice) + ['filename' => $result->filename()]
        ));
        if ($target === '') {
            throw new InvoiceException('The storage path resolved to an empty path.');
        }

        $result->save($disk, $target, Config::need($settings, 'storage.visibility'));
        $this->recordOnce($disk, $target);

        if (! empty($settings['events'])) {
            $this->manager->events()->dispatch(new InvoiceSaved($invoice, $disk, $target));
        }

        return $target;
    }

    /**
     * Finalise and record the invoice without rendering a document.
     */
    public function persist(): Model
    {
        $invoice = $this->finalize();

        if (empty($this->finalSettings['persistence']['enabled'])) {
            throw new InvoiceException('Persistence is disabled (persistence.enabled).');
        }

        return $this->record ??= $this->store($invoice);
    }

    public function isFinal(): bool
    {
        return $this->final !== null;
    }

    /** The stored record, once the invoice was persisted. */
    public function record(): ?Model
    {
        return $this->record;
    }

    // ----- internals -----------------------------------------------------------------------

    private function renderFinal(): PdfResult
    {
        $invoice = $this->finalize();
        $result = $this->manager->renderer()->render($invoice, $this->finalSettings);

        if (! empty($this->finalSettings['events'])) {
            $this->manager->events()->dispatch(new InvoiceGenerated($invoice, $result));
        }

        return $result;
    }

    private function finalize(): Invoice
    {
        if ($this->final !== null) {
            return $this->final;
        }

        $settings = $this->settings();
        $date = $this->invoiceDate($settings);
        $invoice = $this->assemble($settings, $date, true);

        $this->finalSettings = $settings;

        return $this->final = $invoice;
    }

    private function recordOnce(?string $disk = null, ?string $path = null): void
    {
        $persistence = (array) ($this->finalSettings['persistence'] ?? []);

        if ($this->record === null) {
            if (empty($persistence['enabled']) || empty($persistence['auto_persist'])) {
                return;
            }
            $this->record = $this->store($this->final, $disk, $path);

            return;
        }

        if ($disk !== null && $path !== null) {
            $this->manager->repository($this->finalSettings)->attachFile($this->record, $disk, $path);
        }
    }

    private function store(Invoice $invoice, ?string $disk = null, ?string $path = null): Model
    {
        return $this->manager->repository($this->finalSettings)->store($invoice, $this->resolvedSiteId(), [
            'profile' => $this->profile ?? ($this->finalSettings['default_profile'] ?? null),
            'disk' => $disk,
            'path' => $path,
        ]);
    }

    private function resolvedSiteId(): int
    {
        return $this->siteId ?? $this->manager->settings()->defaultSiteId();
    }

    /**
     * Validates and computes everything first; the serial number is drawn last, so a
     * failure (unknown template, negative total ...) never burns a number.
     *
     * @param array<string, mixed> $settings
     */
    private function assemble(array $settings, CarbonImmutable $date, bool $consumeSerial): Invoice
    {
        $currency = $this->manager->currencies()->resolve((string) Config::need($settings, 'currency.default'), $settings);
        $items = $this->itemsWithAutomaticTaxes($settings);
        $totals = (new TotalsCalculator($currency, (array) Config::need($settings, 'calculation')))
            ->calculate($items, $this->discounts, $this->taxes, $this->shipping);

        // Fails early for an unknown template name instead of at render time.
        $template = (string) Config::need($settings, 'template.default');
        $this->manager->templates()->resolve($template, $settings);

        $defaults = (array) Config::need($settings, 'defaults');
        $sellerSettings = (array) Config::need($settings, 'seller');

        $due = null;
        if ($this->dueDate !== null) {
            $due = CarbonImmutable::instance($this->dueDate);
        } else {
            $days = $this->dueInDays ?? (isset($defaults['due_days']) && $defaults['due_days'] !== '' ? (int) $defaults['due_days'] : null);
            if ($days !== null) {
                $due = $date->addDays($days);
            }
        }

        $labels = $this->manager->labels()->resolve($settings);
        $meta = $this->meta + $this->defaultMeta($defaults);
        foreach (['place_of_supply', 'copy_label'] as $textKey) {
            if (($meta[$textKey] ?? null) === '') {
                unset($meta[$textKey]);        // explicitly emptied
            }
        }

        // Last step that can draw a number; everything after it cannot fail.
        $serial = $this->serialNumber($settings, $date, $consumeSerial);
        $payment = $this->payment($sellerSettings, $currency->code, $totals, $serial, $this->seller?->name() ?? ($sellerSettings['name'] ?? null));

        return new Invoice(
            serial: $serial,
            seller: $this->seller ?? \HashtagCms\Invoice\Data\Seller::fromArray($sellerSettings),
            buyer: $this->buyer ?? new \HashtagCms\Invoice\Data\Buyer(),
            currency: $currency,
            date: $date,
            dueDate: $due,
            items: $items,
            totals: $totals,
            notes: $this->notes ?? ($defaults['notes'] ?? null),
            terms: $this->terms ?? ($defaults['terms'] ?? null),
            footer: $this->footer ?? ($defaults['footer'] ?? null),
            logo: $this->logo ?? ($sellerSettings['logo'] ?? null),
            template: $template,
            labels: $labels,
            dateFormat: (string) Config::need($settings, 'formats.date'),
            quantityDecimals: (int) Config::need($settings, 'formats.quantity_decimals'),
            paper: Config::need($settings, 'pdf.paper'),
            orientation: (string) Config::need($settings, 'pdf.orientation'),
            margins: (array) Config::need($settings, 'pdf.margins'),
            font: Config::need($settings, 'pdf.font'),
            status: $this->status ?? (string) Config::need($settings, 'defaults.status'),
            taxInclusive: Config::need($settings, 'calculation.tax_mode') === 'inclusive',
            payment: $payment,
            style: (array) Config::need($settings, 'template.options'),
            meta: $meta,
            locale: Config::need($settings, 'formats.locale'),
        );
    }

    /**
     * Lines without taxes of their own get the taxes of the selected automatic rule (e.g. GST).
     *
     * @param array<string, mixed> $settings
     * @return array<int, InvoiceItemContract>
     */
    private function itemsWithAutomaticTaxes(array $settings): array
    {
        $selected = $this->manager->taxRule($settings);
        if ($selected === null) {
            return $this->items;
        }

        [$rule, $ruleSettings] = $selected;
        $seller = $this->seller ?? \HashtagCms\Invoice\Data\Seller::fromArray((array) Config::need($settings, 'seller'));
        $context = [
            'seller' => $seller,
            'buyer' => $this->buyer ?? new \HashtagCms\Invoice\Data\Buyer(),
            'place_of_supply' => $this->meta['place_of_supply'] ?? null,
            'seller_state_code' => $settings['seller']['state_code'] ?? null,
        ];

        return array_map(
            fn (InvoiceItemContract $item) => $item->getTaxes() === [] ? new TaxedItem($item, $rule->taxesFor($item, $context, $ruleSettings)) : $item,
            $this->items
        );
    }

    /**
     * Seller payment details printed by templates: bank lines, UPI id and QR, signature.
     *
     * @param array<string, mixed> $seller
     * @return array<string, mixed>
     */
    private function payment(array $seller, string $currency, InvoiceTotals $totals, SerialNumber $serial, ?string $payee): array
    {
        $upi = isset($seller['upi']) && $seller['upi'] !== '' ? (string) $seller['upi'] : null;
        $qr = isset($seller['qr']) && $seller['qr'] !== '' ? (string) $seller['qr'] : null;

        if ($qr === null && $upi !== null) {
            try {
                $qr = UpiQr::dataUri($currency, $upi, $payee, $totals->total->toDecimalString(), $serial->formatted);
            } catch (\Throwable) {
                $qr = null;   // a QR problem must never stop an invoice from being issued
            }
        }

        return [
            'bank' => array_filter((array) ($seller['bank'] ?? []), fn ($v) => $v !== null && $v !== ''),
            'upi' => $upi,
            'qr' => $qr,
            'signature' => $seller['signature'] ?? null,
            'signatory' => $seller['signatory'] ?? null,
        ];
    }

    /**
     * @param array<string, mixed> $defaults
     * @return array<string, mixed>
     */
    private function defaultMeta(array $defaults): array
    {
        return array_filter(['copy_label' => $defaults['copy_label'] ?? null], fn ($v) => $v !== null && $v !== '');
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function serialNumber(array $settings, CarbonImmutable $date, bool $consume): SerialNumber
    {
        $serial = (array) Config::need($settings, 'serial');
        $series = (string) Config::need($settings, 'serial.series');

        if ($this->explicitSerial !== null) {
            return new SerialNumber($series, $this->sequence ?? 0, $this->explicitSerial);
        }

        $generator = $this->manager->serials();

        if ($this->sequence !== null) {
            return $generator->make($series, $this->sequence, $date, $serial);
        }

        $siteId = $this->resolvedSiteId();

        return $consume
            ? $generator->next($siteId, $series, $date, $serial)
            : $generator->peek($siteId, $series, $date, $serial);
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function invoiceDate(array $settings): CarbonImmutable
    {
        if ($this->date !== null) {
            return CarbonImmutable::instance($this->date);
        }

        $timezone = Config::need($settings, 'formats.timezone');

        return $timezone ? CarbonImmutable::now($timezone) : CarbonImmutable::now();
    }

    private function assertOpen(): void
    {
        if ($this->final !== null) {
            throw InvoiceException::finalized();
        }
    }
}
