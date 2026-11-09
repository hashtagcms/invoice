@php
    $accent = $invoice->style('accent');
    $muted = $invoice->style('muted');
    $totals = $invoice->totals();
    $seller = $invoice->seller();
    $buyer = $invoice->buyer();
    $shipping = $invoice->shippingAddress();
    $bank = $invoice->bank();
    $qr = $invoice->qrCode();
    $words = $invoice->amountInWords();
    $margins = $invoice->margins();
    $fontCss = $invoice->font() ? "'" . preg_replace('/[^A-Za-z0-9 _-]/', '', $invoice->font()) . "', " : '';
    $lines = $invoice->lines();
    $showDiscount = collect($lines)->contains(fn ($l) => ! $l['totals']->discount->isZero());
@endphp
<!DOCTYPE html>
<html lang="{{ $invoice->locale() ?? app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ $labels['title'] }} {{ $invoice->serial() }}</title>
    <style>
        @page { margin: {{ $margins['top'] ?? '0' }} {{ $margins['right'] ?? '0' }} {{ $margins['bottom'] ?? '0' }} {{ $margins['left'] ?? '0' }}; }
        body { font-family: {!! $fontCss !!}sans-serif; font-size: 10px; color: #111827; margin: 0; line-height: 1.35; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; padding: 0; }
        .r { text-align: right; }
        .c { text-align: center; }
        .muted { color: {{ $muted }}; }
        .title { color: {{ $accent }}; font-size: 15px; font-weight: bold; letter-spacing: 3px; text-transform: uppercase; margin: 0 0 8px 0; }
        .copy { color: {{ $muted }}; font-size: 9px; letter-spacing: 2px; text-transform: uppercase; }
        .seller-name { font-size: 17px; font-weight: bold; margin: 0 0 2px 0; }
        .logo { max-height: 70px; max-width: 220px; margin-top: 6px; }
        .meta td { padding: 10px 0 6px 0; }
        .block td { padding: 4px 12px 4px 0; }
        .h { font-size: 10px; margin-bottom: 3px; }
        .items { margin-top: 12px; }
        .items th { padding: 6px 6px; font-size: 9.5px; font-weight: normal; border-top: 1.5px solid {{ $accent }}; border-bottom: 1.5px solid {{ $accent }}; text-align: left; }
        .items th.r { text-align: right; }
        .items td { padding: 6px 6px; border-bottom: 1px solid {{ $accent }}; }
        .items .sub { color: #374151; }
        .totals td { padding: 3px 6px; }
        .totals .grand td { border-top: 1.5px solid {{ $accent }}; font-size: 15px; font-weight: bold; padding-top: 6px; }
        .small { font-size: 9px; }
        .pay h4 { font-size: 11px; margin: 0 0 6px 0; }
        .bank td { padding: 2px 10px 2px 0; }
        .qr { width: 90px; height: 90px; }
        .sig { max-height: 60px; max-width: 150px; }
        .terms { font-size: 9px; line-height: 1.5; }
        .foot { margin-top: 16px; font-weight: bold; font-size: 10px; }
    </style>
</head>
<body>

<table>
    <tr>
        <td style="width:62%">
            <div class="title">{{ $labels['title'] }}</div>
            @if ($seller->name())<div class="seller-name">{{ $seller->name() }}</div>@endif
            @if ($seller->taxId())<div><b>{{ $labels['tax_id'] }}</b> <b>{{ $seller->taxId() }}</b></div>@endif
            @foreach ($seller->address() as $line)<div>{{ $line }}</div>@endforeach
            @if ($seller->phone() || $seller->email())
                <div>
                    @if ($seller->phone())<b>{{ $labels['phone'] }}</b> {{ $seller->phone() }}@endif
                    @if ($seller->phone() && $seller->email()) &nbsp; @endif
                    @if ($seller->email())<b>{{ $labels['email'] }}</b> {{ $seller->email() }}@endif
                </div>
            @endif
            @foreach ($seller->customFields() as $fieldLabel => $fieldValue)<div>{{ $fieldLabel }}: {{ $fieldValue }}</div>@endforeach
        </td>
        <td class="r">
            @if ($invoice->copyLabel())<div class="copy">{{ $invoice->copyLabel() }}</div>@endif
            @if ($invoice->logo())<img class="logo" src="{{ $invoice->logo() }}" alt="">@endif
        </td>
    </tr>
</table>

<table class="meta">
    <tr>
        <td style="width:33%">{{ $labels['serial'] }}: <b>{{ $invoice->serial() }}</b></td>
        <td style="width:33%">{{ $labels['date'] }}: <b>{{ $invoice->formatDate($invoice->date()) }}</b></td>
        <td>@if ($invoice->dueDate()){{ $labels['due_date'] }}: {{ $invoice->formatDate($invoice->dueDate()) }}@endif</td>
    </tr>
</table>

<table class="block">
    <tr>
        <td style="width:33%">
            <div class="h">{{ $labels['customer_details'] }}:</div>
            @if ($buyer->name())<div><b>{{ $buyer->name() }}</b></div>@endif
            @if ($buyer->phone())<div>{{ $labels['phone'] }}: {{ $buyer->phone() }}</div>@endif
            @if ($buyer->email())<div>{{ $buyer->email() }}</div>@endif
            @if ($buyer->taxId())<div>{{ $labels['tax_id'] }}: {{ $buyer->taxId() }}</div>@endif
            @foreach ($buyer->customFields() as $fieldLabel => $fieldValue)<div>{{ $fieldLabel }}: {{ $fieldValue }}</div>@endforeach
        </td>
        <td style="width:33%">
            @if ($buyer->address())
                <div class="h">{{ $labels['billing_address'] }}:</div>
                @foreach ($buyer->address() as $line)<div>{{ $line }}</div>@endforeach
            @endif
        </td>
        <td>
            @if ($shipping)
                <div class="h">{{ $labels['shipping_address'] }}:</div>
                @foreach ($shipping as $line)<div>{{ $line }}</div>@endforeach
            @endif
        </td>
    </tr>
    @if ($invoice->placeOfSupply())
        <tr><td colspan="3">{{ $labels['place_of_supply'] }}: <b>{{ $invoice->placeOfSupply() }}</b></td></tr>
    @endif
</table>

<table class="items">
    <thead>
        <tr>
            <th style="width:4%">#</th>
            <th>{{ $labels['item'] }}</th>
            <th class="r">{{ $labels['rate'] }}</th>
            <th class="r">{{ $labels['quantity'] }}</th>
            @if ($showDiscount)<th class="r">{{ $labels['discount'] }}</th>@endif
            <th class="r">{{ $labels['taxable_value'] }}</th>
            <th class="r">{{ $labels['tax_amount'] }}</th>
            <th class="r">{{ $labels['amount'] }}</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($lines as $index => $line)
            @php
                $item = $line['item'];
                $amounts = $line['totals'];
                $meta = $item->getMeta();
                $quantity = (float) $item->getQuantity();
                // Rate shown before tax: with tax-inclusive prices, work back from the taxable value.
                $rate = ($invoice->taxInclusive() && $amounts->discount->isZero() && $amounts->invoiceDiscount->isZero() && $quantity > 0)
                    ? new \HashtagCms\Invoice\Data\Money((int) round($amounts->net->amount / $quantity), $invoice->currency())
                    : \HashtagCms\Invoice\Data\Money::fromDecimal($item->getUnitPrice(), $invoice->currency());
                $percent = array_sum(array_map(fn ($t) => $t['type'] === 'percent' ? $t['rate'] : 0, $amounts->taxes));
            @endphp
            <tr>
                <td>{{ $index + 1 }}</td>
                <td>
                    {{ $item->getTitle() }}
                    @if (! empty($meta['hsn']))<div class="sub">{{ $labels['hsn'] }}: {{ $meta['hsn'] }}</div>@endif
                    @if ($item->getDescription())<div class="sub" style="margin-top:3px">{!! nl2br(e($item->getDescription())) !!}</div>@endif
                </td>
                <td class="r"><b>{{ $invoice->money($rate) }}</b></td>
                <td class="r">{{ $invoice->formatQuantity($quantity) }}@if ($item->getUnit()) {{ $item->getUnit() }}@endif</td>
                @if ($showDiscount)<td class="r">{{ $amounts->discount->isZero() ? '' : '-' . $invoice->money($amounts->discount) }}</td>@endif
                <td class="r">{{ $invoice->money($amounts->net) }}</td>
                <td class="r">
                    @if (count($amounts->taxes))
                        {{ $invoice->money($amounts->taxTotal) }}@if ($percent > 0) ({{ rtrim(rtrim(number_format($percent, 2, '.', ''), '0'), '.') }}%)@endif
                    @endif
                </td>
                <td class="r">{{ $invoice->money($amounts->total) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<table style="margin-top:6px">
    <tr>
        <td style="width:50%"></td>
        <td>
            <table class="totals">
                <tr><td class="r" style="width:55%"><b>{{ $labels['taxable_amount'] }}</b></td><td class="r"><b>{{ $invoice->money($totals->net) }}</b></td></tr>
                @foreach ($totals->taxes as $tax)
                    <tr>
                        <td class="r"><b>{{ $tax['label'] }}{{ $tax['type'] === 'percent' ? ' ' . number_format($tax['rate'], 1, '.', '') . '%' : '' }}</b></td>
                        <td class="r"><b>{{ $invoice->money($tax['amount']) }}</b></td>
                    </tr>
                @endforeach
                @if (! $totals->shipping->isZero())
                    <tr><td class="r">{{ $labels['shipping'] }}</td><td class="r">{{ $invoice->money($totals->shipping) }}</td></tr>
                @endif
                <tr class="grand"><td class="r">{{ $labels['total'] }}</td><td class="r">{{ $invoice->money($totals->total) }}</td></tr>
            </table>
        </td>
    </tr>
</table>

<table style="margin-top:6px">
    <tr>
        <td class="small muted" style="width:25%">{{ $labels['total_items'] }} : {{ count($lines) }} / {{ $invoice->formatQuantity($invoice->totalQuantity()) }}</td>
        <td class="small r">@if ($words){{ $labels['amount_in_words'] }}: {{ $words }}@endif</td>
    </tr>
    <tr>
        <td></td>
        <td class="r" style="padding-top:4px"><b>{{ $labels['amount_payable'] }}:</b> &nbsp; <b>{{ $invoice->money($totals->total) }}</b></td>
    </tr>
</table>

@if ($qr || $invoice->upi() || $bank || $invoice->signature() || $invoice->signatory())
    <table class="pay" style="margin-top:16px">
        <tr>
            <td style="width:26%">
                @if ($qr || $invoice->upi())
                    <h4>{{ $labels['pay_upi'] }}:</h4>
                    @if ($qr)<img class="qr" src="{{ $qr }}" alt="">@endif
                    @if ($invoice->upi())<div class="small muted">{{ $invoice->upi() }}</div>@endif
                @endif
            </td>
            <td style="width:44%">
                @if ($bank)
                    <h4>{{ $labels['bank_details'] }}:</h4>
                    <table class="bank">
                        @foreach ($bank as $bankLabel => $bankValue)
                            <tr><td class="muted" style="width:32%">{{ $bankLabel }}:</td><td><b>{{ $bankValue }}</b></td></tr>
                        @endforeach
                    </table>
                @endif
            </td>
            <td class="c">
                @if ($invoice->signatory())<div class="small">{{ $labels['for'] }} {{ $invoice->signatory() }}</div>@endif
                @if ($invoice->signature())<div style="margin:8px 0"><img class="sig" src="{{ $invoice->signature() }}" alt=""></div>@endif
                @if ($invoice->signatory() || $invoice->signature())<div class="small muted">{{ $labels['signatory'] }}</div>@endif
            </td>
        </tr>
    </table>
@endif

@if ($invoice->notes())
    <div style="margin-top:12px"><b>{{ $labels['notes'] }}:</b><br>{!! nl2br(e($invoice->notes())) !!}</div>
@endif
@if ($invoice->terms())
    <div style="margin-top:8px"><b>{{ $labels['terms'] }}:</b><div class="terms">{!! nl2br(e($invoice->terms())) !!}</div></div>
@endif
@if ($invoice->footer())
    <div class="foot">{!! nl2br(e($invoice->footer())) !!}</div>
@endif

</body>
</html>
