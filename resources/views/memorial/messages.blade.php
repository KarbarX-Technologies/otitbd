@php
    $label = 'text-label font-medium text-ink';
    $error = 'text-meta leading-[1.6] text-gold';
    $field = 'w-full rounded-field border border-field bg-surface-raised px-3 text-ui text-ink hover:border-sage-mid';
@endphp
{{-- Visitors' messages: only the approved ones, and a plain form (no script) to leave one. --}}
<section id="messages" aria-labelledby="messages-heading" class="flex flex-col gap-5">
    <h2 id="messages-heading" class="text-2xl md:text-3xl">{{ __('messages.heading') }}</h2>

    @if ($messages->isEmpty())
        <p class="text-ui leading-[1.7] text-muted">{{ __('messages.empty') }}</p>
    @else
        <ul class="flex flex-col divide-y divide-line border-y border-line">
            @foreach ($messages as $message)
                <li class="py-4"><x-memorial-message :message="$message" /></li>
            @endforeach
        </ul>
    @endif

    <form method="POST" action="{{ route('memorials.messages.store', $memorial) }}" class="flex max-w-130 flex-col gap-4 rounded-card bg-surface p-5 shadow-card">
        @csrf
        <h3 class="font-serif text-lg font-medium text-ink">{{ __('messages.form_heading') }}</h3>

        @if (session('message_sent'))
            <p role="status" class="rounded-field border border-sage-mid bg-sage-tint px-4 py-3 text-meta text-ink">{{ __('messages.sent') }}</p>
        @endif

        @if ($memorial->visibility === \App\Enums\Visibility::Link)
            <input type="hidden" name="key" value="{{ request()->query('key') }}">
        @endif

        <div class="flex flex-col gap-1.5">
            <label for="message-name" class="{{ $label }}">{{ __('messages.name') }}</label>
            <input id="message-name" name="author_name" type="text" maxlength="80" required autocomplete="name"
                value="{{ old('author_name', auth()->user()?->name) }}" class="{{ $field }} h-11"
                @error('author_name') aria-invalid="true" aria-describedby="message-name-error" @enderror>
            @error('author_name') <p id="message-name-error" class="{{ $error }}">@digits($message)</p> @enderror
        </div>

        <div class="flex flex-col gap-1.5">
            <label for="message-body" class="{{ $label }}">{{ __('messages.body') }}</label>
            <textarea id="message-body" name="body" rows="4" maxlength="1000" required class="{{ $field }} py-2.5 leading-[1.7]"
                @error('body') aria-invalid="true" aria-describedby="message-body-error" @enderror>{{ old('body') }}</textarea>
            @error('body') <p id="message-body-error" class="{{ $error }}">@digits($message)</p> @enderror
        </div>

        {{-- Left empty by people; bots fill it in. --}}
        <div aria-hidden="true" class="absolute -left-[9999px] h-px w-px overflow-hidden">
            <label for="message-website">{{ __('messages.website') }}</label>
            <input id="message-website" name="website" type="text" tabindex="-1" autocomplete="off">
        </div>

        <p class="text-meta leading-[1.6] text-muted">{{ __('messages.wait_note') }}</p>
        <button type="submit"
            class="inline-flex min-h-13 cursor-pointer items-center justify-center rounded-button bg-sage px-8 text-md font-medium text-surface-raised hover:bg-sage-dark md:self-start">{{ __('messages.send') }}</button>
    </form>
</section>
