@php
    $lines = $invoice->lines();
    $showDiscount = collect($lines)->contains(fn ($l) => ! $l['totals']->discount->isZero());
    $showTax = collect($lines)->contains(fn ($l) => count($l['totals']->taxes) > 0);
@endphp
<table class="items">
    <thead>
        <tr>
            <th style="text-align:left">{{ $labels['item'] }}</th>
            <th class="right">{{ $labels['quantity'] }}</th>
            <th class="right">{{ $labels['unit_price'] }}</th>
            @if ($showDiscount)
                <th class="right">{{ $labels['discount'] }}</th>
            @endif
            @if ($showTax)
                <th class="right">{{ $labels['tax'] }}</th>
            @endif
            <th class="right">{{ $labels['amount'] }}</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($lines as $line)
            @php($item = $line['item'])
            @php($amounts = $line['totals'])
            <tr>
                <td>
                    {{ $item->getTitle() }}
                    @if ($item->getDescription())
                        <div class="item-desc">{!! nl2br(e($item->getDescription())) !!}</div>
                    @endif
                </td>
                <td class="right">{{ $invoice->formatQuantity($item->getQuantity()) }}@if ($item->getUnit()) {{ $item->getUnit() }}@endif</td>
                <td class="right">{{ $invoice->money(\HashtagCms\Invoice\Data\Money::fromDecimal($item->getUnitPrice(), $invoice->currency())) }}</td>
                @if ($showDiscount)
                    <td class="right">{{ $amounts->discount->isZero() ? '' : '-' . $invoice->money($amounts->discount) }}</td>
                @endif
                @if ($showTax)
                    <td class="right">
                        @foreach ($amounts->taxes as $tax)
                            <div>{{ $tax['label'] }}{{ $tax['type'] === 'percent' ? ' ' . rtrim(rtrim(number_format($tax['rate'], 4, '.', ''), '0'), '.') . '%' : '' }}</div>
                        @endforeach
                    </td>
                @endif
                <td class="right">{{ $invoice->money($amounts->total) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
