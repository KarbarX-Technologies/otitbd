<x-admin.shell :title="$recurringCost ? __('admin.recurring.edit_title') : __('admin.recurring.new')">
    <livewire:admin.recurring-cost-form :recurring-cost="$recurringCost" />

    @if ($recurringCost)
        <form method="POST" action="{{ route('admin.costs.recurring.destroy', $recurringCost) }}" onsubmit="return confirm({{ Js::from(__('admin.recurring.delete_confirm')) }})"
            class="mt-6 border-t border-line pt-6">
            @csrf
            @method('DELETE')
            <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-button border border-line px-4 text-meta text-gold hover:border-gold">{{ __('admin.recurring.delete') }}</button>
        </form>
    @endif
</x-admin.shell>
