@props(['list', 'person', 'name'])
{{-- On or off the guest list. A plain form; the script saves loading the page again. --}}
@php($guest = $list->guests->firstWhere('person_id', $person->id))
@php($isInvited = $guest !== null)
<form method="POST" action="{{ route($isInvited ? 'occasions.guests.remove' : 'occasions.guests.add', [$list, $person]) }}" data-tick="{{ $person->slug }}" @if ($guest?->hasRecord()) onsubmit="if (! confirm({{ Js::from(__('occasions.remove_confirm')) }})) { event.preventDefault(); event.stopPropagation(); }" @endif {{ $attributes->class(['kin-tick']) }}>
    @csrf
    @method($isInvited ? 'DELETE' : 'PUT')
    <button type="submit" aria-pressed="{{ $isInvited ? 'true' : 'false' }}" aria-label="{{ __('occasions.tick', ['name' => $name]) }}">
        <span aria-hidden="true"><svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M3 8.5l3.5 3.5L13 4.5" /></svg></span>
    </button>
</form>
