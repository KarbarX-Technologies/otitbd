@php
    $hint = 'text-meta leading-[1.6] text-muted';
    $outline = 'inline-flex min-h-11 cursor-pointer items-center justify-center rounded-button border border-sage-mid px-4 text-ui text-sage hover:bg-sage-tint';
    $quiet = 'min-h-11 cursor-pointer text-ui text-muted underline underline-offset-4 hover:text-ink';
    $pageLink = 'text-ui font-medium text-sage underline decoration-sage-mid underline-offset-4 hover:decoration-sage';
@endphp
<div class="flex flex-col gap-8">
    <p class="max-w-[60ch] leading-[1.7]">{{ __('admin.messages.intro') }}</p>

    <section class="flex flex-col gap-3" aria-labelledby="pending-heading">
        <h2 id="pending-heading" class="font-serif text-lg font-medium text-ink">@digits(__('messages.pending_heading', ['count' => $pending->count()]))</h2>
        @if ($pending->isEmpty())
            <p class="{{ $hint }}">{{ __('messages.pending_empty') }}</p>
        @else
            <ul class="flex flex-col gap-3">
                @foreach ($pending as $message)
                    <li wire:key="pending-{{ $message->id }}" class="flex flex-col gap-3 rounded-card border border-line bg-surface p-4">
                        <a href="{{ route('memorials.show', $message->memorial) }}" class="{{ $pageLink }} self-start">{{ $message->memorial->name }}</a>
                        <x-memorial-message :message="$message" />
                        <div class="flex flex-wrap items-center gap-x-5 gap-y-2">
                            <button type="button" wire:click="approve({{ $message->id }})" class="{{ $outline }}">{{ __('messages.approve') }}</button>
                            <button type="button" wire:click="remove({{ $message->id }})" wire:confirm="{{ __('messages.remove_confirm') }}" class="{{ $quiet }}">{{ __('messages.remove') }}</button>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    @if ($approved->isNotEmpty())
        <section class="flex flex-col gap-3" aria-labelledby="approved-heading">
            <h2 id="approved-heading" class="font-serif text-lg font-medium text-ink">{{ __('admin.messages.approved_heading') }}</h2>
            <ul class="flex flex-col divide-y divide-line border-y border-line">
                @foreach ($approved as $message)
                    <li wire:key="approved-{{ $message->id }}" class="flex flex-col gap-2 py-4">
                        <a href="{{ route('memorials.show', $message->memorial) }}" class="{{ $pageLink }} self-start">{{ $message->memorial->name }}</a>
                        <x-memorial-message :message="$message" />
                        <button type="button" wire:click="remove({{ $message->id }})" wire:confirm="{{ __('messages.remove_confirm') }}" class="{{ $quiet }} self-start">{{ __('messages.remove') }}</button>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
