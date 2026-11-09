@extends(htcms_admin_config('theme').'.index')

@section('content')

    <title-bar data-title="{!! htcms_get_module_name(request()->module_info) !!}"
               data-back-url="{{ htcms_admin_path('invoices/manage') }}"
    ></title-bar>

    @php
        // key => [label, type, options/hint]
        $fields = [
            'Seller' => [
                'seller.name' => ['Name', 'text'],
                'seller.address' => ['Address (one line per row)', 'textarea'],
                'seller.email' => ['Email', 'text'],
                'seller.phone' => ['Phone', 'text'],
                'seller.tax_id' => ['Tax ID (GSTIN)', 'text'],
                'seller.bank' => ['Bank details (one "Label: value" per line)', 'textarea'],
                'seller.upi' => ['UPI id (draws a payment QR on INR invoices)', 'text'],
                'seller.signatory' => ['Signatory text (under the signature)', 'text'],
                'seller.state_code' => ['GST state code (2 digits; only if the seller has no GSTIN)', 'text'],
            ],
            'Currency and formats' => [
                'currency.default' => ['Currency', 'select', array_combine($currencies, $currencies)],
                'formats.date' => ['Date format (PHP date())', 'text'],
                'formats.quantity_decimals' => ['Quantity decimals', 'number'],
            ],
            'Numbering' => [
                'serial.series' => ['Series', 'text'],
                'serial.prefix' => ['Prefix', 'text'],
                'serial.delimiter' => ['Delimiter', 'text'],
                'serial.format' => ['Format ({prefix} {series} {delimiter} {sequence} {year} {month} {day})', 'text'],
                'serial.sequence_padding' => ['Sequence padding', 'number'],
                'serial.reset' => ['Restart counter', 'select', ['never' => 'Never', 'yearly' => 'Every year', 'monthly' => 'Every month']],
            ],
            'Automatic GST' => [
                'tax.rule' => ['Add tax automatically', 'select', ['' => 'No (taxes only where you enter them)', 'gst' => 'Yes: GST (IGST or CGST + SGST)']],
                'tax.rules.gst.default_rate' => ['Default GST rate (%) for items with no rate or listed HSN', 'number'],
                'tax.rules.gst.rates' => ['GST rate by HSN (one "HSN: rate" per line, e.g. 8517: 18; the longest matching prefix wins)', 'textarea'],
            ],
            'Tax and rounding' => [
                'calculation.tax_mode' => ['Prices', 'select', ['exclusive' => 'Exclude tax', 'inclusive' => 'Include tax']],
                'calculation.tax_order' => ['Tax is charged', 'select', ['after_discount' => 'After discount', 'before_discount' => 'Before discount (exclusive prices only)']],
                'calculation.compound_taxes' => ['Compound taxes by default', 'checkbox'],
                'calculation.rounding.mode' => ['Rounding mode', 'select', ['half_up' => 'Half up', 'half_down' => 'Half down', 'half_even' => 'Half even', 'up' => 'Up', 'down' => 'Down']],
                'calculation.rounding.scope' => ['Round', 'select', ['line' => 'Every line', 'total' => 'Once, on the totals']],
            ],
            'Document' => [
                'template.default' => ['Template', 'select', array_combine($templates, $templates)],
                'pdf.paper' => ['Paper size', 'text'],
                'pdf.orientation' => ['Orientation', 'select', ['portrait' => 'Portrait', 'landscape' => 'Landscape']],
                'pdf.font' => ['Font (must contain your currency symbol; DejaVu Sans covers most)', 'text'],
                'pdf.filename' => ['File name ({serial} {series} {sequence} {year} {month} {day} {ext})', 'text'],
                'defaults.due_days' => ['Due after (days)', 'number'],
                'defaults.notes' => ['Default notes', 'textarea'],
                'defaults.terms' => ['Default terms', 'textarea'],
                'defaults.footer' => ['Footer', 'textarea'],
                'defaults.copy_label' => ['Copy label (e.g. ORIGINAL FOR RECIPIENT)', 'text'],
            ],
        ];

        $valueOf = function (string $key) use ($settings) {
            $value = old($key, data_get($settings, $key));
            if ($key === 'seller.address' && is_array($value)) {
                $value = implode("\n", $value);
            }
            if ($key === 'tax.rules.gst.rates' && is_array($value)) {
                $value = implode("\n", array_map(fn ($hsn, $rate) => $hsn . ': ' . $rate, array_keys($value), $value));
            }
            if ($key === 'seller.bank' && is_array($value)) {
                $value = implode("\n", array_map(fn ($label, $text) => $label . ': ' . $text, array_keys($value), $value));
            }

            return $value;
        };
    @endphp

    <div v-pre class="inv">
        <link rel="stylesheet" href="{{ $styleUrl }}">

        <div class="inv-head">
            <h3>Invoice settings (site {{ $siteId }})</h3>
            <p>Saved values override <code>config/hashtagcms-invoice.php</code> for this site. Leave a field empty to fall back to the config file.</p>
        </div>

        @if (session('invoice_status'))
            <div class="inv-alert ok">{{ session('invoice_status') }}</div>
        @endif
        @if ($errors->any())
            <div class="inv-alert err">
                @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
            </div>
        @endif

        <form action="{{ htcms_admin_path('invoices/settings/store') }}" method="post" id="addEditForm">
            {{ csrf_field() }}
            <div class="inv-body">
                @foreach ($fields as $group => $items)
                    @php($visible = array_filter($items, fn ($_, $key) => in_array($key, $editable, true), ARRAY_FILTER_USE_BOTH))
                    @if ($visible)
                        <div class="inv-section">
                            <h4>{{ $group }}</h4>
                            <div class="inv-grid c2">
                                @foreach ($visible as $key => $def)
                                    @php($name = preg_replace('/\.(\w+)/', '[$1]', $key))
                                    <div>
                                        <label class="inv-label" for="f-{{ $key }}">{{ $def[0] }}</label>
                                        @if ($def[1] === 'textarea')
                                            <textarea id="f-{{ $key }}" name="{{ $name }}" rows="3" class="inv-in">{{ $valueOf($key) }}</textarea>
                                        @elseif ($def[1] === 'select')
                                            <select id="f-{{ $key }}" name="{{ $name }}" class="inv-in">
                                                @foreach ($def[2] as $optionValue => $optionLabel)
                                                    <option value="{{ $optionValue }}" {{ (string) $valueOf($key) === (string) $optionValue ? 'selected' : '' }}>{{ $optionLabel }}</option>
                                                @endforeach
                                            </select>
                                        @elseif ($def[1] === 'checkbox')
                                            <input type="hidden" name="{{ $name }}" value="0">
                                            <input id="f-{{ $key }}" type="checkbox" name="{{ $name }}" value="1" {{ $valueOf($key) ? 'checked' : '' }}>
                                        @else
                                            <input id="f-{{ $key }}" type="{{ $def[1] }}" name="{{ $name }}" value="{{ $valueOf($key) }}" class="inv-in">
                                        @endif
                                        @if (in_array($key, ['serial.prefix', 'serial.delimiter'], true))
                                            <label class="inv-label" style="margin-top:6px">
                                                <input type="checkbox" name="blank[{{ $key }}]" value="1" {{ data_get($saved, $key) === '' ? 'checked' : '' }}>
                                                Leave blank (use nothing here)
                                            </label>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif
                @endforeach
            </div>
            <div class="inv-foot">
                <button type="submit" class="inv-btn">Save settings</button>
            </div>
        </form>
    </div>
@endsection
