<!DOCTYPE html>
<html lang="{{ $invoice->locale() ?? app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ $labels['title'] }} {{ $invoice->serial() }}</title>
    <style>
        @include('hashtagcms-invoice::partials.styles')
    </style>
</head>
<body>
    <table class="header">
        <tr>
            <td style="width:55%">
                @if ($invoice->logo())
                    <img class="logo" src="{{ $invoice->logo() }}" alt="">
                @endif
                <h1>{{ $labels['title'] }}</h1>
            </td>
            <td>
                <table class="meta">
                    <tr><td class="muted">{{ $labels['serial'] }}</td><td class="right"><strong>{{ $invoice->serial() }}</strong></td></tr>
                    <tr><td class="muted">{{ $labels['date'] }}</td><td class="right">{{ $invoice->formatDate($invoice->date()) }}</td></tr>
                    @if ($invoice->dueDate())
                        <tr><td class="muted">{{ $labels['due_date'] }}</td><td class="right">{{ $invoice->formatDate($invoice->dueDate()) }}</td></tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>

    <table>
        <tr>
            <td style="width:50%">@include('hashtagcms-invoice::partials.party', ['party' => $invoice->seller(), 'heading' => $labels['seller']])</td>
            <td style="width:50%">@include('hashtagcms-invoice::partials.party', ['party' => $invoice->buyer(), 'heading' => $labels['buyer']])</td>
        </tr>
    </table>

    @include('hashtagcms-invoice::partials.items')
    @include('hashtagcms-invoice::partials.totals')
    @include('hashtagcms-invoice::partials.notes')
</body>
</html>
