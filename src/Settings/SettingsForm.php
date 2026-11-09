<?php

namespace HashtagCms\Invoice\Settings;

use HashtagCms\Invoice\Calculation\Rounder;
use Illuminate\Support\Arr as LaravelArr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator as ValidatorInstance;

/**
 * Validation and normalisation for the admin Settings form. Only keys listed in
 * `settings.editable` are ever read from the request.
 */
final class SettingsForm
{
    /**
     * Empty input means "clear the override, use the config file". For these keys a blank value is
     * meaningful (no prefix, no delimiter), and HTTP cannot carry it (Laravel turns '' into null),
     * so the form sends an explicit flag:  blank[serial.prefix]=1
     */
    private const MAY_BE_BLANK = ['serial.prefix', 'serial.delimiter'];

    private const INTEGERS = ['formats.quantity_decimals', 'serial.sequence_padding', 'defaults.due_days'];

    private const BOOLEANS = ['calculation.compound_taxes'];

    public function __construct(private readonly InvoiceSettings $settings)
    {
    }

    /**
     * @param array<string, mixed> $input nested request input
     * @param array<string, mixed> $current effective settings (config + saved) used for choices and cross-checks
     */
    public function validator(array $input, array $current): ValidatorInstance
    {
        $validator = Validator::make($input, $this->rules($current));

        $validator->after(function (ValidatorInstance $v) use ($input, $current) {
            $mode = LaravelArr::get($input, 'calculation.tax_mode', LaravelArr::get($current, 'calculation.tax_mode', 'exclusive'));
            $order = LaravelArr::get($input, 'calculation.tax_order', LaravelArr::get($current, 'calculation.tax_order', 'after_discount'));
            if ($mode === 'inclusive' && $order === 'before_discount') {
                $v->errors()->add('calculation.tax_order', "'Before discount' cannot be combined with inclusive tax.");
            }

            $reset = LaravelArr::get($input, 'serial.reset', LaravelArr::get($current, 'serial.reset', 'never'));
            $format = (string) LaravelArr::get($input, 'serial.format', LaravelArr::get($current, 'serial.format', ''));
            if ($reset === 'yearly' && ! str_contains($format, '{year}')) {
                $v->errors()->add('serial.format', 'With a yearly restart the format must contain {year}, otherwise numbers repeat every year.');
            }
            if ($reset === 'monthly' && (! str_contains($format, '{year}') || ! str_contains($format, '{month}'))) {
                $v->errors()->add('serial.format', 'With a monthly restart the format must contain {year} and {month}, otherwise numbers repeat every month.');
            }
        });

        return $validator;
    }

    /**
     * @param array<string, mixed> $current
     * @return array<string, mixed>
     */
    public function rules(array $current): array
    {
        $currencies = array_keys((array) LaravelArr::get($current, 'currency.definitions', []));
        $templates = array_keys((array) LaravelArr::get($current, 'template.templates', []));

        $all = [
            'seller.name' => ['nullable', 'string', 'max:255'],
            'seller.address' => ['nullable', 'string', 'max:1000'],
            'seller.email' => ['nullable', 'email', 'max:255'],
            'seller.phone' => ['nullable', 'string', 'max:64'],
            'seller.tax_id' => ['nullable', 'string', 'max:64'],
            'seller.bank' => ['nullable', 'string', 'max:1000', function ($attribute, $value, $fail) {
                foreach (preg_split('/\R/u', (string) $value) ?: [] as $line) {
                    if (trim($line) !== '' && ! preg_match('/^[^:]+:.+$/u', trim($line))) {
                        $fail('Write each bank detail as "Label: value", one per line.');

                        return;
                    }
                }
            }],
            'seller.upi' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9._-]+@[A-Za-z0-9.-]+$/'],
            'seller.signatory' => ['nullable', 'string', 'max:100'],
            'seller.state_code' => ['nullable', 'regex:/^\d{2}$/'],
            'tax.rule' => ['nullable', Rule::in(array_keys((array) LaravelArr::get($current, 'tax.rules', [])))],
            'tax.rules.gst.default_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'tax.rules.gst.rates' => ['nullable', 'string', 'max:3000', function ($attribute, $value, $fail) {
                foreach (preg_split('/\R/u', (string) $value) ?: [] as $line) {
                    if (trim($line) !== '' && ! preg_match('/^\d{2,8}\s*:\s*\d+(\.\d+)?$/', trim($line))) {
                        $fail('Write each rate as "HSN: rate" (for example 8517: 18), one per line.');

                        return;
                    }
                    if (trim($line) !== '' && (float) trim(explode(':', $line)[1]) > 100) {
                        $fail('A rate cannot be more than 100.');

                        return;
                    }
                }
            }],
            'currency.default' => ['required', Rule::in($currencies)],
            'formats.date' => ['required', 'string', 'max:40', function ($attribute, $value, $fail) {
                if (trim((string) date((string) $value, 0)) === '') {
                    $fail('The date format produces no output.');
                }
            }],
            'formats.quantity_decimals' => ['required', 'integer', 'min:0', 'max:6'],
            'serial.prefix' => ['nullable', 'string', 'max:32'],
            'serial.series' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9._-]+$/'],
            'serial.delimiter' => ['nullable', 'string', 'max:8'],
            'serial.format' => ['required', 'string', 'max:100', function ($attribute, $value, $fail) {
                if (! str_contains((string) $value, '{sequence}')) {
                    $fail('The format must contain {sequence}, otherwise invoice numbers repeat.');
                }
            }],
            'serial.sequence_padding' => ['required', 'integer', 'min:0', 'max:12'],
            'serial.reset' => ['required', Rule::in(['never', 'yearly', 'monthly'])],
            'calculation.tax_mode' => ['required', Rule::in(['exclusive', 'inclusive'])],
            'calculation.tax_order' => ['required', Rule::in(['after_discount', 'before_discount'])],
            'calculation.compound_taxes' => ['required', 'boolean'],
            'calculation.rounding.mode' => ['required', Rule::in(Rounder::MODES)],
            'calculation.rounding.scope' => ['required', Rule::in(['line', 'total'])],
            'defaults.due_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'defaults.notes' => ['nullable', 'string', 'max:2000'],
            'defaults.terms' => ['nullable', 'string', 'max:2000'],
            'defaults.footer' => ['nullable', 'string', 'max:2000'],
            'defaults.copy_label' => ['nullable', 'string', 'max:64'],
            'pdf.paper' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9]+$/'],
            'pdf.orientation' => ['required', Rule::in(['portrait', 'landscape'])],
            'pdf.font' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9 _-]+$/'],
            'pdf.filename' => ['required', 'string', 'max:150', function ($attribute, $value, $fail) {
                if (! str_contains((string) $value, '{ext}')) {
                    $fail('The file name must contain {ext}.');
                }
                if (! str_contains((string) $value, '{serial}') && ! str_contains((string) $value, '{sequence}')) {
                    $fail('The file name must contain {serial} or {sequence} so files do not overwrite each other.');
                }
            }],
            'template.default' => ['required', Rule::in($templates)],
        ];

        $rules = [];
        foreach ($this->settings->editableKeys() as $key) {
            $rules[$key] = $all[$key] ?? ['nullable', 'string', 'max:1000'];
        }

        return $rules;
    }

    /**
     * Turn validated nested input into dotted values for InvoiceSettings::save().
     * null = remove the saved override.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function values(array $input): array
    {
        $values = [];

        $blank = is_array($input['blank'] ?? null) ? $input['blank'] : [];

        foreach ($this->settings->editableKeys() as $key) {
            if (in_array($key, self::MAY_BE_BLANK, true) && filter_var($blank[$key] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $values[$key] = '';

                continue;
            }

            if (! LaravelArr::has($input, $key)) {
                continue;
            }

            $raw = LaravelArr::get($input, $key);

            if (in_array($key, self::BOOLEANS, true)) {
                $values[$key] = filter_var($raw, FILTER_VALIDATE_BOOLEAN);

                continue;
            }

            $text = is_string($raw) ? trim($raw) : $raw;

            if ($text === '' || $text === null) {
                $values[$key] = null;

                continue;
            }

            if (in_array($key, self::INTEGERS, true)) {
                $values[$key] = (int) $text;
            } elseif ($key === 'tax.rules.gst.default_rate') {
                $values[$key] = (float) $text;
            } elseif ($key === 'tax.rules.gst.rates') {
                $rates = [];
                foreach (preg_split('/\R/u', (string) $text) ?: [] as $line) {
                    if (preg_match('/^(\d{2,8})\s*:\s*(\d+(?:\.\d+)?)$/', trim($line), $m)) {
                        $rates[$m[1]] = (float) $m[2];
                    }
                }
                $values[$key] = $rates === [] ? null : $rates;
            } elseif ($key === 'seller.bank') {
                $bank = [];
                foreach (preg_split('/\R/u', (string) $text) ?: [] as $line) {
                    if (preg_match('/^([^:]+):(.+)$/u', trim($line), $m)) {
                        $bank[trim($m[1])] = trim($m[2]);
                    }
                }
                $values[$key] = $bank === [] ? null : $bank;
            } elseif ($key === 'seller.address') {
                $lines = array_values(array_filter(
                    array_map('trim', preg_split('/\R/u', (string) $text) ?: []),
                    fn (string $line) => $line !== ''
                ));
                $values[$key] = $lines === [] ? null : $lines;
            } else {
                $values[$key] = $text;
            }
        }

        return $values;
    }
}
