<x-admin.shell :title="$memorial ? __('admin.memorial.edit_title') : __('admin.memorial.new')">
    <livewire:admin.memorial-form :memorial="$memorial" />

    @if ($memorial)
        <form method="POST" action="{{ route('admin.memorials.destroy', $memorial) }}" onsubmit="return confirm({{ Js::from(__('admin.memorial.delete_confirm')) }})"
            class="mt-6 border-t border-line pt-6">
            @csrf
            @method('DELETE')
            <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-button border border-line px-4 text-meta text-gold hover:border-gold">{{ __('admin.memorial.delete') }}</button>
        </form>
    @endif
</x-admin.shell>
