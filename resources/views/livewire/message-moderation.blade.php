@php
    $hint = 'text-meta leading-[1.6] text-muted';
    $outline = 'inline-flex min-h-11 cursor-pointer items-center justify-center rounded-button border border-sage-mid px-4 text-ui text-sage hover:bg-sage-tint';
    $quiet = 'min-h-11 cursor-pointer text-ui text-muted underline underline-offset-4 hover:text-ink';
@endphp
<section class="flex flex-col gap-5 border-t border-line pt-8" aria-labelledby="moderation-heading">
    <div class="flex flex-col gap-2">
        <h2 id="moderation-heading" class="font-serif text-2xl font-medium text-ink">{{ __('messages.moderation_heading') }}</h2>
        <p class="max-w-[60ch] leading-[1.7]">{{ __('messages.moderation_intro') }}</p>
    </div>

    <div class="flex flex-col gap-3">
        <h3 class="font-serif text-lg font-medium text-ink">@digits(__('messages.pending_heading', ['count' => $pending->count()]))</h3>
        @if ($pending->isEmpty())
            <p class="{{ $hint }}">{{ __('messages.pending_empty') }}</p>
        @else
            <ul class="flex flex-col gap-3">
                @foreach ($pending as $message)
                    <li wire:key="pending-{{ $message->id }}" class="flex flex-col gap-3 rounded-card border border-line bg-surface p-4">
                        <x-memorial-message :message="$message" />
                        <div class="flex flex-wrap items-center gap-x-5 gap-y-2">
                            <button type="button" wire:click="approve({{ $message->id }})" class="{{ $outline }}">{{ __('messages.approve') }}</button>
                            <button type="button" wire:click="remove({{ $message->id }})" wire:confirm="{{ __('messages.remove_confirm') }}" class="{{ $quiet }}">{{ __('messages.remove') }}</button>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>

    @if ($approved->isNotEmpty())
        <div class="flex flex-col gap-3">
            <h3 class="font-serif text-lg font-medium text-ink">@digits(__('messages.approved_heading', ['count' => $approved->count()]))</h3>
            <ul class="flex flex-col divide-y divide-line border-y border-line">
                @foreach ($approved as $message)
                    <li wire:key="approved-{{ $message->id }}" class="flex flex-col gap-2 py-4">
                        <x-memorial-message :message="$message" />
                        <button type="button" wire:click="remove({{ $message->id }})" wire:confirm="{{ __('messages.remove_confirm') }}" class="{{ $quiet }} self-start">{{ __('messages.remove') }}</button>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</section>
