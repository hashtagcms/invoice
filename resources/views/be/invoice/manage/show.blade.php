@extends(htcms_admin_config('theme').'.index')

@section('content')

    <title-bar data-title="Invoice {{ $invoice->serial() }}"
               data-back-url="{{ $backUrl ?? htcms_admin_path('invoices/manage') }}"
    ></title-bar>

    @php($totals = $invoice->totals())

    <div v-pre class="bg-white rounded-2xl shadow-xl shadow-slate-200/50 border border-slate-100 overflow-hidden max-w-4xl mx-auto">
        <div class="px-8 py-6 border-b border-gray-100 bg-gray-50/50 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <span class="px-3 py-1 bg-blue-100 text-blue-800 text-xs font-mono font-bold rounded-lg">{{ $invoice->serial() }}</span>
                <span class="px-2.5 py-1 text-xs font-bold rounded-md bg-slate-100 text-slate-700">{{ strtoupper($invoice->status()) }}</span>
            </div>
            <div class="flex items-center gap-2">
                <a class="px-3 py-2 text-xs font-bold rounded-lg bg-indigo-600 text-white" target="_blank"
                   href="{{ htcms_admin_path('invoices/manage/pdf/' . $record->id) }}">View PDF</a>
                <a class="px-3 py-2 text-xs font-bold rounded-lg bg-slate-700 text-white"
                   href="{{ htcms_admin_path('invoices/manage/pdf/' . $record->id) }}?download=1">Download</a>
            </div>
        </div>

        <div class="p-8 space-y-6">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="p-4 bg-slate-50 rounded-xl border border-slate-100">
                    <span class="text-xs text-slate-400 block font-medium">{{ $invoice->label('date') }}</span>
                    <span class="text-xs font-bold text-slate-800">{{ $invoice->formatDate($invoice->date()) }}</span>
                </div>
                <div class="p-4 bg-slate-50 rounded-xl border border-slate-100">
                    <span class="text-xs text-slate-400 block font-medium">{{ $invoice->label('due_date') }}</span>
                    <span class="text-xs font-bold text-slate-800">{{ $invoice->dueDate() ? $invoice->formatDate($invoice->dueDate()) : '-' }}</span>
                </div>
                <div class="p-4 bg-slate-50 rounded-xl border border-slate-100">
                    <span class="text-xs text-slate-400 block font-medium">{{ $invoice->label('total') }}</span>
                    <span class="text-xs font-bold text-slate-800">{{ $invoice->money($totals->total) }}</span>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 text-xs">
                <div>
                    <h4 class="font-bold uppercase tracking-wider text-slate-500 mb-2">{{ $invoice->label('seller') }}</h4>
                    <div class="font-bold">{{ $invoice->seller()->name() }}</div>
                    @foreach ($invoice->seller()->address() as $line)<div>{{ $line }}</div>@endforeach
                </div>
                <div>
                    <h4 class="font-bold uppercase tracking-wider text-slate-500 mb-2">{{ $invoice->label('buyer') }}</h4>
                    <div class="font-bold">{{ $invoice->buyer()->name() }}</div>
                    @foreach ($invoice->buyer()->address() as $line)<div>{{ $line }}</div>@endforeach
                    @if ($invoice->buyer()->email())<div>{{ $invoice->buyer()->email() }}</div>@endif
                </div>
            </div>

            <table class="w-full text-xs">
                <thead>
                    <tr class="text-left text-slate-500 border-b border-slate-200">
                        <th class="py-2">{{ $invoice->label('item') }}</th>
                        <th class="py-2 text-right">{{ $invoice->label('quantity') }}</th>
                        <th class="py-2 text-right">{{ $invoice->label('amount') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($invoice->lines() as $line)
                        <tr class="border-b border-slate-100">
                            <td class="py-2">{{ $line['item']->getTitle() }}</td>
                            <td class="py-2 text-right">{{ $invoice->formatQuantity($line['item']->getQuantity()) }}</td>
                            <td class="py-2 text-right">{{ $invoice->money($line['totals']->total) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <div class="text-xs ml-auto max-w-xs space-y-1">
                <div class="flex justify-between"><span>{{ $invoice->label('subtotal') }}</span><span>{{ $invoice->money($totals->gross) }}</span></div>
                @foreach ($totals->taxes as $tax)
                    <div class="flex justify-between"><span>{{ $tax['label'] }}</span><span>{{ $invoice->money($tax['amount']) }}</span></div>
                @endforeach
                <div class="flex justify-between font-bold border-t border-slate-300 pt-1"><span>{{ $invoice->label('total') }}</span><span>{{ $invoice->money($totals->total) }}</span></div>
            </div>
        </div>
    </div>
@endsection
