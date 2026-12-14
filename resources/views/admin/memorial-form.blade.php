<x-admin.shell :title="$memorial ? __('admin.memorial.edit_title') : __('admin.memorial.new')">
    <livewire:admin.memorial-form :memorial="$memorial" />

    {{-- A page nobody looks after (বরেণ্য): an admin approves its visitors' messages. --}}
    @if ($memorial && $memorial->owner_id === null)
        <div class="mt-8"><livewire:message-moderation :memorial="$memorial" /></div>
    @endif

    @if ($memorial)
        <form method="POST" action="{{ route('admin.memorials.destroy', $memorial) }}" onsubmit="return confirm({{ Js::from(__('admin.memorial.delete_confirm')) }})"
            class="mt-6 border-t border-line pt-6">
            @csrf
            @method('DELETE')
            <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-button border border-line px-4 text-meta text-gold hover:border-gold">{{ __('admin.memorial.delete') }}</button>
        </form>
    @endif
</x-admin.shell>
