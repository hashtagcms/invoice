@if ($invoice->notes())
    <div class="block">
        <div class="block-heading">{{ $labels['notes'] }}</div>
        <div>{!! nl2br(e($invoice->notes())) !!}</div>
    </div>
@endif
@if ($invoice->terms())
    <div class="block">
        <div class="block-heading">{{ $labels['terms'] }}</div>
        <div>{!! nl2br(e($invoice->terms())) !!}</div>
    </div>
@endif
@if ($invoice->footer())
    <div class="footer">{!! nl2br(e($invoice->footer())) !!}</div>
@endif
