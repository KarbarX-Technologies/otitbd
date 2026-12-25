{{-- Posted, not sent in the address, so that the name is in no history or server log. --}}
<form method="POST" action="{{ route('find.search') }}" role="search" class="glass sheet flex flex-col gap-3">
    @csrf
    <label for="find-name" class="font-medium text-ink">{{ __('find.title') }}</label>
    <div class="flex gap-2">
        <input id="find-name" name="name" type="search" maxlength="120" autocomplete="off" value="{{ $typed ?? '' }}" placeholder="{{ __('find.placeholder') }}"
            class="h-12 min-w-0 grow rounded-field border border-field bg-surface-raised px-3.5 text-ui text-ink" aria-describedby="find-note">
        <button type="submit" class="inline-flex min-h-12 shrink-0 cursor-pointer items-center justify-center rounded-button bg-sage px-5 text-ui font-medium text-surface-raised hover:bg-sage-dark">{{ __('tree.search_button') }}</button>
    </div>
    <p id="find-note" class="text-meta leading-[1.6] text-muted">{{ __('find.note') }}</p>
</form>
