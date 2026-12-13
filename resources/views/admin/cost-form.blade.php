<x-admin.shell :title="$cost ? __('admin.cost.edit_title') : __('admin.cost.new')">
    <livewire:admin.cost-form :cost="$cost" />

    @if ($cost)
        <form method="POST" action="{{ route('admin.costs.destroy', $cost) }}" onsubmit="return confirm({{ Js::from(__('admin.cost.delete_confirm')) }})"
            class="mt-6 border-t border-line pt-6">
            @csrf
            @method('DELETE')
            <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-button border border-line px-4 text-meta text-gold hover:border-gold">{{ __('admin.cost.delete') }}</button>
        </form>
    @endif
</x-admin.shell>
