{{-- "My area" (resources/js/my-area.js); stands inside x-data="myArea" in the search form. --}}
<button type="button" x-show="supported" x-cloak x-on:click="locate()" x-bind:disabled="busy"
    {{ $attributes->merge(['class' => 'inline-flex min-h-11 cursor-pointer items-center gap-1.5 rounded-button text-label font-medium text-sage hover:bg-sage-tint disabled:cursor-wait']) }}>
    <x-icon name="locate" class="size-4.5" x-bind:class="busy && 'animate-pulse'" />
    <span x-text="busy ? @js(__('search.locating')) : @js(__('search.use_location'))">{{ __('search.use_location') }}</span>
</button>
