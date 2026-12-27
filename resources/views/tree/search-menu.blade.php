<details data-search-menu @if ($typed !== '') open @endif>
    <summary class="flex size-11 cursor-pointer list-none items-center justify-center rounded-full text-sage hover:bg-sage-tint" title="{{ __('tree.search') }}" aria-label="{{ __('tree.search') }}">
        <x-icon name="search" class="size-5" />
    </summary>
    <div class="kin-search-box">@include('tree.search')</div>
</details>
