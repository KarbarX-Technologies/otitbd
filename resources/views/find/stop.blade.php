<form method="POST" action="{{ route('find.asks.stop', $id) }}" class="shrink-0">
    @csrf
    @method('DELETE')
    <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center text-ui font-medium text-sage underline decoration-sage-mid underline-offset-5 hover:decoration-sage">{{ __($label) }}</button>
</form>
