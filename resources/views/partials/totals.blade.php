@php($totals = $invoice->totals())
@php($discountTotal = $totals->lineDiscounts->add($totals->invoiceDiscount))
<table class="totals">
    <tr>
        <td>{{ $labels['subtotal'] }}</td>
        <td class="right">{{ $invoice->money($totals->gross) }}</td>
    </tr>
    @if (! $discountTotal->isZero())
        <tr>
            <td>{{ $labels['invoice_discount'] }}</td>
            <td class="right">-{{ $invoice->money($discountTotal) }}</td>
        </tr>
    @endif
    @foreach ($totals->taxes as $tax)
        <tr class="{{ $invoice->taxInclusive() ? 'muted' : '' }}">
            <td>
                {{ $tax['label'] }}{{ $tax['type'] === 'percent' ? ' ' . rtrim(rtrim(number_format($tax['rate'], 4, '.', ''), '0'), '.') . '%' : '' }}
                @if ($invoice->taxInclusive())
                    ({{ $labels['tax_included'] }})
                @endif
            </td>
            <td class="right">{{ $invoice->money($tax['amount']) }}</td>
        </tr>
    @endforeach
    @if (! $totals->shipping->isZero())
        <tr>
            <td>{{ $labels['shipping'] }}</td>
            <td class="right">{{ $invoice->money($totals->shipping) }}</td>
        </tr>
    @endif
    <tr class="grand">
        <td>{{ $labels['total'] }}</td>
        <td class="right">{{ $invoice->money($totals->total) }}</td>
    </tr>
</table>
