@props(['person'])
{{-- Place, then years and age, each only when known. --}}
@if ($person['village'] && $person['district'])
    <span class="block">{{ __('site.place', ['village' => $person['village'], 'district' => $person['district']]) }}</span>
@elseif ($person['village'] || $person['district'])
    <span class="block">{{ $person['village'] ? __('site.place_village', ['village' => $person['village']]) : $person['district'] }}</span>
@endif
@if ($person['born'] || $person['died'])
    <span class="block">@digits(implode(' – ', array_filter([$person['born'], $person['died']])))@if ($person['age'] ?? null) · @digits($person['age'])@endif</span>
@endif
