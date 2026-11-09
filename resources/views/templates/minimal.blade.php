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
    <h1>{{ $labels['title'] }} {{ $invoice->serial() }}</h1>
    <p class="muted">
        {{ $labels['date'] }}: {{ $invoice->formatDate($invoice->date()) }}
        @if ($invoice->dueDate())
            &middot; {{ $labels['due_date'] }}: {{ $invoice->formatDate($invoice->dueDate()) }}
        @endif
    </p>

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
