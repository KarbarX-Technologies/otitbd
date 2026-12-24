<form method="POST" action="{{ route('occasions.destroy', $occasion) }}" onsubmit="return confirm({{ Js::from(__('occasions.delete_confirm')) }})">
    @csrf
    @method('DELETE')
    <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center text-ui text-sage underline underline-offset-4">{{ __('occasions.delete') }}</button>
</form>
