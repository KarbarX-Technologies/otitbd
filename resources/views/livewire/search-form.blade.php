<form method="get" action="{{ route('search') }}" role="search" @class(['contents' => $layout === 'home', 'flex flex-col gap-5.5 md:contents' => $layout === 'results'])
    data-locating="{{ __('search.locating') }}" data-found="{{ __('search.location_found') }}"
    data-outside="{{ __('search.location_outside') }}" data-denied="{{ __('search.location_denied') }}">
    <div @class(['flex w-full items-center gap-2.5 rounded-card border-[1.5px] border-sage-line bg-surface-raised py-1.5 pr-1.5 pl-4 shadow-raised focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-gold md:pl-6', 'md:col-start-2 md:row-start-1' => $layout === 'results'])>
        <x-icon name="search" class="size-5.5 text-sage" />
        <input type="search" name="q" value="{{ $query }}" wire:model="query" aria-label="{{ __('search.name_label') }}" placeholder="{{ __('search.placeholder') }}"
            class="h-13 min-w-0 flex-1 border-0 bg-transparent p-0 text-lg text-ink focus-visible:outline-none md:h-15">
        <button type="submit" class="inline-flex h-13 shrink-0 cursor-pointer items-center justify-center rounded-[13px] bg-sage px-4.5 text-md font-medium text-surface-raised hover:bg-sage-dark md:h-15 md:px-8.5 md:text-[19px]">{{ __('search.submit') }}</button>
    </div>

    <fieldset @class(['min-w-0', 'self-start' => $layout === 'home',
        'md:col-start-1 md:row-span-2 md:row-start-1 md:self-start md:rounded-card md:border md:border-line md:bg-surface md:p-6' => $layout === 'results'])>
        <legend class="sr-only">{{ __('search.area_hint') }}</legend>
        <div class="mb-2.5 flex flex-wrap items-center justify-between gap-x-4 gap-y-1" x-data="myArea">
            <p class="text-meta leading-[1.6]" aria-hidden="true">{{ __('search.area_hint') }}</p>
            <button type="button" x-show="supported" x-cloak x-on:click="locate()" x-bind:disabled="busy"
                class="-mx-2 -my-2 inline-flex min-h-11 cursor-pointer items-center gap-1.5 rounded-button px-2 text-label font-medium text-sage hover:bg-sage-tint disabled:cursor-wait">
                <x-icon name="locate" class="size-4.5" x-bind:class="busy && 'animate-pulse'" />
                <span x-text="busy ? @js(__('search.locating')) : @js(__('search.use_location'))">{{ __('search.use_location') }}</span>
            </button>
        </div>
        <p role="status" class="sr-only" x-data x-text="$store.myArea?.message ?? ''"></p>
        <p x-data x-cloak x-show="$store.myArea?.problem" x-text="$store.myArea?.message" class="mb-2.5 rounded-field bg-gold-tint px-3.5 py-2.5 text-label leading-[1.6] text-ink"></p>
        <div @class(['grid grid-cols-2 gap-3', 'md:grid-cols-4' => $layout === 'home', 'md:grid-cols-1' => $layout === 'results'])>
            <x-area-combobox level="district" :options="$districts" :selected="$district" wire:key="district" />
            <x-area-combobox level="upazila" :options="$upazilas" :selected="$upazila" wire:key="upazila-{{ $district }}"
                :disabled-hint="$district === null ? __('search.district_first') : null" />
            <x-area-combobox level="union" :options="$unions" :selected="$union" wire:key="union-{{ $upazila }}"
                :disabled-hint="$upazila === null ? __('search.upazila_first') : null" />

            <div class="flex min-w-0 flex-col gap-1">
                <label for="filter-village" class="text-label leading-[1.4] text-muted">{{ __('search.village') }}</label>
                <input id="filter-village" type="text" name="village" value="{{ $village }}" wire:model="village" placeholder="{{ __('search.village_placeholder') }}" autocomplete="off"
                    class="h-12 w-full rounded-field border border-field bg-surface px-3.5 text-ui text-ink not-placeholder-shown:border-sage-line hover:border-sage-mid">
            </div>
        </div>
    </fieldset>
</form>
