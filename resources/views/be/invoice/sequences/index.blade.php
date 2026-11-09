@extends(htcms_admin_config('theme').'.index')

@section('content')

    <title-bar data-title="{!! htcms_get_module_name(request()->module_info) !!}"
               data-back-url="{{ htcms_admin_path('invoices/manage') }}"
    ></title-bar>

    <div v-pre class="max-w-5xl mx-auto bg-white rounded-2xl shadow-xl shadow-slate-200/50 border border-slate-100 overflow-hidden">
        <div class="px-8 py-6 border-b border-gray-100 bg-gray-50/50">
            <h3 class="text-xs font-black uppercase tracking-[0.2em] text-slate-400">Invoice counters (site {{ $siteId }})</h3>
            <p class="text-xs text-slate-500 mt-1">The counter is the last number issued. It cannot be set below the highest number already recorded, which would create duplicate invoice numbers.</p>
        </div>

        @if (session('invoice_status'))
            <div class="px-8 py-3 text-xs bg-green-50 text-green-800">{{ session('invoice_status') }}</div>
        @endif
        @if ($errors->any())
            <div class="px-8 py-3 text-xs bg-red-50 text-red-800">{{ $errors->first() }}</div>
        @endif

        <table class="w-full text-xs">
            <thead>
                <tr class="text-left text-slate-500 border-b border-slate-200">
                    <th class="px-8 py-3">Series</th>
                    <th class="px-4 py-3">Last issued</th>
                    <th class="px-4 py-3">Next number</th>
                    <th class="px-4 py-3">Highest recorded</th>
                    <th class="px-4 py-3">Set counter</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr class="border-b border-slate-100">
                        <td class="px-8 py-3 font-bold">{{ $row['series'] }}</td>
                        <td class="px-4 py-3">{{ $row['current'] }}</td>
                        <td class="px-4 py-3 font-mono">{{ $row['next'] }}</td>
                        <td class="px-4 py-3">{{ $row['recorded_max'] }}</td>
                        <td class="px-4 py-3">
                            <form method="post" action="{{ htcms_admin_path('invoices/sequences/reset') }}" class="flex items-center gap-2">
                                {{ csrf_field() }}
                                <input type="hidden" name="series" value="{{ $row['series'] }}">
                                <input type="number" min="{{ $row['recorded_max'] }}" name="value" value="{{ $row['current'] }}" class="border border-gray-300 rounded-lg px-2 py-1 w-28">
                                <button type="submit" class="px-3 py-1 text-xs font-bold rounded-lg bg-indigo-600 text-white">Save</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
