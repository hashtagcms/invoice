# Extending

## Your own models as parties and items

```php
class Customer extends Model implements \HashtagCms\Invoice\Contracts\PartyContract
{
    public function name(): ?string { return $this->company; }
    public function address(): array { return [$this->street, $this->city]; }
    public function email(): ?string { return $this->email; }
    public function phone(): ?string { return $this->phone; }
    public function taxId(): ?string { return $this->vat_number; }
    public function customFields(): array { return ['Customer no.' => (string) $this->id]; }
}

Invoices::make()->buyer($customer);
```

`InvoiceItemContract` works the same way (`getTitle()`, `getUnitPrice()`, `getQuantity()` ...), so an `OrderLine` model can go straight into `->addItem()`.

## A new PDF driver

```php
class SnappyDriver implements \HashtagCms\Invoice\Contracts\PdfDriverContract
{
    public function __construct(private array $options = []) {}
    public function render(string $html, \HashtagCms\Invoice\Pdf\PdfOptions $options): string { /* return bytes */ }
    public function extension(): string { return 'pdf'; }
    public function mimeType(): string { return 'application/pdf'; }
}

// in a service provider
Invoices::extend('snappy', fn (array $options, $app) => new SnappyDriver($options));
// then: ->pdfDriver('snappy') or 'pdf.driver' => 'snappy'
```

Or declare it in config: `'pdf' => ['drivers' => ['snappy' => ['class' => SnappyDriver::class, 'options' => [...]]]]` (the constructor receives `$options`).

The built-in `html` driver returns the rendered HTML (previews, e-mail bodies, tests).

## Templates, labels and fonts

See [06 Templates and PDF](06-templates-and-pdf.md).

## A new tax rule

Automatic taxes are pluggable. A rule gets the line and the context (seller, buyer, place of supply) and returns the taxes for that line. It runs only for lines without taxes of their own.

```php
class FlatVat implements \HashtagCms\Invoice\Contracts\TaxRule
{
    public function taxesFor(InvoiceItemContract $item, array $context, array $settings): array
    {
        return [Tax::percent('VAT', $settings['rate'])];
    }
}

// config/hashtagcms-invoice.php
'tax' => ['rule' => 'vat', 'rules' => ['vat' => ['resolver' => FlatVat::class, 'rate' => 20]]],
```

Throw `InvoiceException` when something needed is missing; the invoice is then not created and no number is used.

## Other contracts

`SerialNumberGenerator`, `SequenceStore`, `CurrencyResolver`, `TemplateResolver`, `InvoiceRepository`, `SettingsStore`, `TaxRule`: implement, then name your class in the matching config key. A class that does not implement the contract is rejected with a clear error.

## Re-rendering a stored invoice

Each recorded invoice keeps a JSON snapshot, so it can be rendered again exactly as issued even if settings changed:

```php
$result = Invoices::renderRecord(\HashtagCms\Invoice\Models\InvoiceRecord::find($id));   // PdfResult
return $result->download();
```
