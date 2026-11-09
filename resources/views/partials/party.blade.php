{{-- $party: PartyContract, $heading: string --}}
<div class="party">
    <div class="party-heading">{{ $heading }}</div>
    @if ($party->name())
        <div class="party-name">{{ $party->name() }}</div>
    @endif
    @foreach ($party->address() as $line)
        <div>{{ $line }}</div>
    @endforeach
    @if ($party->email())
        <div>{{ $labels['email'] }}: {{ $party->email() }}</div>
    @endif
    @if ($party->phone())
        <div>{{ $labels['phone'] }}: {{ $party->phone() }}</div>
    @endif
    @if ($party->taxId())
        <div>{{ $labels['tax_id'] }}: {{ $party->taxId() }}</div>
    @endif
    @foreach ($party->customFields() as $fieldLabel => $fieldValue)
        <div>{{ $fieldLabel }}: {{ $fieldValue }}</div>
    @endforeach
</div>
