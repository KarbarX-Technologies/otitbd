{{-- The viewer's own guest lists that the chosen person is on. Nobody else sees them. --}}
@if ($invitations->isNotEmpty())
    <details class="w-full min-w-0 border-t border-line" @if ($isOpen) open @endif>
        <summary class="min-h-11 cursor-pointer py-2.5 text-ui font-medium text-sage">{{ $words->count('occasions.invited', $invitations->count()) }}</summary>
        <ul class="flex max-h-[38dvh] flex-col gap-3 overflow-y-auto pb-1">
            @foreach ($invitations as $guest)
                <li class="text-ui leading-[1.6]">
                    <a href="{{ route('occasions.show', $guest->occasion) }}#guest-{{ $chosen->slug }}" class="inline-flex min-h-11 items-center font-medium wrap-anywhere text-sage underline underline-offset-4">{{ $guest->occasion->name }}</a>
                    @if ($guest->occasion->held_on || $guest->came)
                        <p class="text-meta text-muted">@digits(implode(' · ', array_filter([$guest->occasion->day(), $guest->came ? __('occasions.came') : ''])))</p>
                    @endif
                    @if ($guest->note)
                        <p class="wrap-anywhere whitespace-pre-line">{{ $guest->note }}</p>
                    @endif
                </li>
            @endforeach
        </ul>
        <p class="pt-1 pb-2 text-label text-muted">{{ __('occasions.only_you') }}</p>
    </details>
@endif
