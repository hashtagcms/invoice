<?php

namespace HashtagCms\Invoice\Tests\Unit;

use HashtagCms\Invoice\Settings\InvoiceSettings;
use HashtagCms\Invoice\Settings\SettingsForm;
use HashtagCms\Invoice\Tests\TestCase;

class SettingsFormTest extends TestCase
{
    private function form(): SettingsForm
    {
        return new SettingsForm($this->app->make(InvoiceSettings::class));
    }

    private function current(): array
    {
        return $this->app->make(InvoiceSettings::class)->forSite(1);
    }

    /** A complete, valid form submission. */
    private function valid(array $override = []): array
    {
        $input = [
            'seller' => ['name' => 'Acme', 'address' => "1 Road\nTown", 'email' => 'a@b.test', 'phone' => '1', 'tax_id' => 'T'],
            'currency' => ['default' => 'EUR'],
            'formats' => ['date' => 'd/m/Y', 'quantity_decimals' => '2'],
            'serial' => ['prefix' => 'A-', 'series' => 'INV', 'delimiter' => '-', 'format' => '{prefix}{series}{delimiter}{year}{delimiter}{sequence}', 'sequence_padding' => '5', 'reset' => 'yearly'],
            'calculation' => ['tax_mode' => 'exclusive', 'tax_order' => 'after_discount', 'compound_taxes' => '0', 'rounding' => ['mode' => 'half_up', 'scope' => 'line']],
            'defaults' => ['due_days' => '30', 'notes' => 'n', 'terms' => 't', 'footer' => 'f'],
            'pdf' => ['paper' => 'a4', 'orientation' => 'portrait', 'filename' => '{serial}.{ext}'],
            'template' => ['default' => 'minimal'],
        ];

        return array_replace_recursive($input, $override);
    }

    public function test_a_complete_valid_submission_passes(): void
    {
        $validator = $this->form()->validator($this->valid(), $this->current());

        $this->assertFalse($validator->fails(), json_encode($validator->errors()->all()));
    }

    public function test_values_are_normalised(): void
    {
        $values = $this->form()->values($this->valid());

        $this->assertSame(['1 Road', 'Town'], $values['seller.address']);
        $this->assertSame(2, $values['formats.quantity_decimals']);
        $this->assertSame(5, $values['serial.sequence_padding']);
        $this->assertSame(30, $values['defaults.due_days']);
        $this->assertFalse($values['calculation.compound_taxes']);
        $this->assertSame('EUR', $values['currency.default']);
        $this->assertSame('half_up', $values['calculation.rounding.mode']);
    }

    public function test_empty_values_clear_the_override(): void
    {
        $values = $this->form()->values($this->valid([
            'seller' => ['name' => '  ', 'address' => " \n ", 'email' => ''],
            'defaults' => ['due_days' => '', 'notes' => ''],
        ]));

        $this->assertNull($values['seller.name']);
        $this->assertNull($values['seller.address']);
        $this->assertNull($values['seller.email']);
        $this->assertNull($values['defaults.due_days']);
        $this->assertNull($values['defaults.notes']);
    }

    public function test_a_blank_prefix_or_delimiter_needs_the_explicit_flag(): void
    {
        $withoutFlag = $this->form()->values($this->valid(['serial' => ['prefix' => '', 'delimiter' => '']]));
        $this->assertNull($withoutFlag['serial.prefix']);      // empty input = use the config file
        $this->assertNull($withoutFlag['serial.delimiter']);

        $withFlag = $this->form()->values($this->valid(['serial' => ['prefix' => '', 'delimiter' => '-'], 'blank' => ['serial.prefix' => '1', 'serial.delimiter' => '0']]));
        $this->assertSame('', $withFlag['serial.prefix']);
        $this->assertSame('-', $withFlag['serial.delimiter']);  // flag off: normal value

        $flagOnly = $this->form()->values(['blank' => ['serial.delimiter' => '1']]);
        $this->assertSame(['serial.delimiter' => ''], $flagOnly);
    }

    public function test_the_blank_flag_is_ignored_for_other_settings(): void
    {
        $values = $this->form()->values(['serial' => ['series' => 'X'], 'blank' => ['serial.series' => '1', 'seller.name' => '1']]);

        $this->assertSame(['serial.series' => 'X'], $values);
    }

    public function test_checkbox_values(): void
    {
        $this->assertTrue($this->form()->values($this->valid(['calculation' => ['compound_taxes' => '1']]))['calculation.compound_taxes']);
        $this->assertFalse($this->form()->values($this->valid(['calculation' => ['compound_taxes' => '0']]))['calculation.compound_taxes']);
    }

    public function test_only_editable_keys_are_read(): void
    {
        $input = $this->valid() + ['pdf_drivers' => 'x'];
        $input['pdf']['drivers'] = ['dompdf' => ['class' => 'Evil']];
        $input['persistence'] = ['repository' => 'Evil'];

        $values = $this->form()->values($input);

        $this->assertArrayNotHasKey('pdf.drivers', $values);
        $this->assertArrayNotHasKey('persistence.repository', $values);
        foreach (array_keys($values) as $key) {
            $this->assertContains($key, $this->app->make(InvoiceSettings::class)->editableKeys());
        }
    }

    public function test_missing_keys_are_left_alone(): void
    {
        $values = $this->form()->values(['serial' => ['series' => 'XYZ']]);

        $this->assertSame(['serial.series' => 'XYZ'], $values);
    }

    /**
     * @dataProvider invalidCases
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidCases')]
    public function test_invalid_input_is_rejected(array $override, string $errorKey): void
    {
        $validator = $this->form()->validator($this->valid($override), $this->current());

        $this->assertTrue($validator->fails());
        $this->assertTrue($validator->errors()->has($errorKey), "expected an error for {$errorKey}: " . json_encode($validator->errors()->all()));
    }

    public static function invalidCases(): array
    {
        return [
            'unknown currency' => [['currency' => ['default' => 'ZZZ']], 'currency.default'],
            'bad email' => [['seller' => ['email' => 'nope']], 'seller.email'],
            'date format that prints nothing' => [['formats' => ['date' => '']], 'formats.date'],
            'decimals too high' => [['formats' => ['quantity_decimals' => '9']], 'formats.quantity_decimals'],
            'series with spaces' => [['serial' => ['series' => 'A B']], 'serial.series'],
            'series empty' => [['serial' => ['series' => '']], 'serial.series'],
            'format without sequence' => [['serial' => ['format' => '{series}']], 'serial.format'],
            'padding negative' => [['serial' => ['sequence_padding' => '-1']], 'serial.sequence_padding'],
            'bad reset' => [['serial' => ['reset' => 'daily']], 'serial.reset'],
            'bad tax mode' => [['calculation' => ['tax_mode' => 'x']], 'calculation.tax_mode'],
            'bad rounding mode' => [['calculation' => ['rounding' => ['mode' => 'x']]], 'calculation.rounding.mode'],
            'bad rounding scope' => [['calculation' => ['rounding' => ['scope' => 'x']]], 'calculation.rounding.scope'],
            'bad compound flag' => [['calculation' => ['compound_taxes' => 'maybe']], 'calculation.compound_taxes'],
            'yearly restart without year' => [['serial' => ['reset' => 'yearly', 'format' => '{series}{delimiter}{sequence}']], 'serial.format'],
            'monthly restart without month' => [['serial' => ['reset' => 'monthly', 'format' => '{series}{year}{sequence}']], 'serial.format'],
            'inclusive with before discount' => [['calculation' => ['tax_mode' => 'inclusive', 'tax_order' => 'before_discount']], 'calculation.tax_order'],
            'due days too high' => [['defaults' => ['due_days' => '99999']], 'defaults.due_days'],
            'paper with symbols' => [['pdf' => ['paper' => 'a4;rm']], 'pdf.paper'],
            'bad orientation' => [['pdf' => ['orientation' => 'diagonal']], 'pdf.orientation'],
            'filename without ext' => [['pdf' => ['filename' => '{serial}']], 'pdf.filename'],
            'filename without serial' => [['pdf' => ['filename' => 'invoice.{ext}']], 'pdf.filename'],
            'unknown template' => [['template' => ['default' => 'fancy']], 'template.default'],
        ];
    }

    public function test_inclusive_check_uses_the_saved_value_when_only_one_field_is_posted(): void
    {
        $this->app->make(InvoiceSettings::class)->save(1, ['calculation.tax_order' => 'before_discount']);

        $validator = $this->form()->validator(['calculation' => ['tax_mode' => 'inclusive']], $this->current());

        $this->assertTrue($validator->errors()->has('calculation.tax_order'));
    }

    public function test_rules_only_cover_editable_keys(): void
    {
        $this->reconfigure(['settings' => ['store' => 'database', 'editable' => ['serial.prefix', 'something.unknown']]]);

        $rules = $this->form()->rules($this->current());

        $this->assertSame(['serial.prefix', 'something.unknown'], array_keys($rules));
        $this->assertContains('nullable', $rules['something.unknown']);
    }
}
