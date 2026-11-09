@extends(htcms_admin_config('theme').'.index')

@section('content')

    <title-bar data-title="{!! htcms_get_module_name(request()->module_info) !!}"
               data-back-url="{{ htcms_admin_path('invoices/manage') }}"
    ></title-bar>

    <div v-pre class="max-w-6xl mx-auto space-y-6">
        <div class="bg-white rounded-2xl shadow-xl shadow-slate-200/50 border border-slate-100 overflow-hidden">
            <div class="px-8 py-6 border-b border-gray-100 bg-gray-50/50">
                <h3 class="text-xs font-black uppercase tracking-[0.2em] text-slate-400">Registered templates</h3>
                <p class="text-xs text-slate-500 mt-1">Add your own with <code>php artisan make:invoice-template</code>, then register it under <code>template.templates</code>. Pick the default in Invoice Settings.</p>
            </div>
            <table class="w-full text-xs">
                <thead>
                    <tr class="text-left text-slate-500 border-b border-slate-200">
                        <th class="px-8 py-3">Name</th>
                        <th class="px-4 py-3">View</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Preview</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($templates as $template)
                        <tr class="border-b border-slate-100">
                            <td class="px-8 py-3 font-bold">{{ $template['name'] }} @if ($template['is_default'])<span class="ml-2 px-2 py-0.5 bg-green-100 text-green-800 rounded">default</span>@endif</td>
                            <td class="px-4 py-3 font-mono">{{ $template['view'] }}</td>
                            <td class="px-4 py-3">{{ $template['exists'] ? 'Available' : 'View not found' }}</td>
                            <td class="px-4 py-3">
                                @if ($template['exists'])
                                    <a class="text-indigo-600 font-bold" target="_blank" href="{{ $previewBase }}/{{ $template['name'] }}">Open preview</a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection
