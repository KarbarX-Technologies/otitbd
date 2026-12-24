<x-admin.shell :title="$memorial ? __('admin.memorial.edit_title') : __('admin.memorial.new')">
    <livewire:admin.memorial-form :memorial="$memorial" />

    {{-- Photos, only until a relative looks after the page. The first one is the portrait. --}}
    @if ($memorial)
        @can('manageMedia', $memorial)
            <div class="mt-8"><livewire:media-manager :memorial="$memorial" /></div>
        @endcan
    @endif

    {{-- A page nobody looks after (বরেণ্য): an admin approves its visitors' messages. --}}
    @if ($memorial && $memorial->owner_id === null)
        <div class="mt-8"><livewire:message-moderation :memorial="$memorial" /></div>
    @endif

    @if ($memorial)
        @php($names = $memorial->people()->where(fn ($query) => $query->whereNull('memorial_id')->orWhere('memorial_id', $memorial->id))->count())
        <form method="POST" action="{{ route('admin.memorials.destroy', $memorial) }}" onsubmit="return confirm({{ Js::from(__('admin.memorial.delete_confirm')) }})"
            class="mt-6 border-t border-line pt-6">
            @csrf
            @method('DELETE')
            @if ($names > 1)
                <p class="mb-3 text-meta">@digits(__('admin.memorial.delete_names', ['count' => $names - 1]))</p>
            @endif
            <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-button border border-line px-4 text-meta text-gold hover:border-gold">{{ __('admin.memorial.delete') }}</button>
        </form>
    @endif
</x-admin.shell>
