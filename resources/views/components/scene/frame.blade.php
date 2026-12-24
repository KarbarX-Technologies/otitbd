@props(['person', 'small' => false, 'eager' => false, 'wreath' => true])
{{-- An arch around a portrait. scene.js paints the leaf wreath and adds the shiuli blossoms, all on the rim: never over the face. --}}
<div {{ $attributes->class(['arch', 'arch-small' => $small]) }}>
    @if ($person['photo'])
        <x-portrait :src="$person['photo']" :alt="$person['name']" class="arch-photo w-full" :eager="$eager" />
    @else
        <svg viewBox="0 0 120 150" aria-hidden="true" class="arch-photo block w-full">
            <circle cx="60" cy="66" r="23" />
            <path d="M18 154c0-72 84-72 84 0z" />
        </svg>
    @endif
    @if ($wreath)<span class="wreath" data-blooms="{{ $small ? 5 : 10 }}" aria-hidden="true"><canvas data-k="wreath"></canvas></span>@endif
</div>
