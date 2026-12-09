<form method="get" action="{{ route('search') }}" role="search" class="flex flex-col gap-5.5 md:gap-7">
    <div class="flex w-full items-center gap-2.5 rounded-card border-[1.5px] border-sage-line bg-surface-raised py-1.5 pr-1.5 pl-4 shadow-raised focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-gold md:pl-6">
        <x-icon name="search" class="size-5.5 text-sage" />
        <input type="search" name="q" value="{{ $query }}" wire:model="query" aria-label="{{ __('search.name_label') }}" placeholder="{{ __('search.placeholder') }}"
            class="h-13 min-w-0 flex-1 border-0 bg-transparent p-0 text-lg text-ink focus-visible:outline-none md:h-15">
        <button type="submit" class="inline-flex h-13 shrink-0 cursor-pointer items-center justify-center rounded-[13px] bg-sage px-4.5 text-md font-medium text-surface-raised hover:bg-sage-dark md:h-15 md:px-8.5 md:text-[19px]">{{ __('search.submit') }}</button>
    </div>

    <fieldset class="min-w-0">
        <legend class="mb-2.5 text-meta leading-[1.6]">{{ __('search.area_hint') }}</legend>
        <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
            @foreach (['district' => $districts, 'upazila' => $upazilas, 'union' => $unions] as $level => $options)
                <div class="flex min-w-0 flex-col gap-1">
                    <label for="filter-{{ $level }}" class="text-label leading-[1.4] text-muted">{{ __("search.$level") }}</label>
                    <div class="relative">
                        <select id="filter-{{ $level }}" name="{{ $level }}" wire:model.live="{{ $level }}" @disabled($level !== 'district' && $options->isEmpty())
                            class="h-12 w-full cursor-pointer rounded-field border border-field bg-surface pr-9 pl-3.5 text-ui text-body disabled:cursor-default disabled:opacity-60">
                            <option value="">{{ __("search.all_$level") }}</option>
                            @foreach ($options as $option)
                                <option value="{{ $option->id }}" @selected($option->id === $this->{$level}) wire:key="{{ $level }}-{{ $option->id }}">{{ $option->name }}</option>
                            @endforeach
                        </select>
                        <x-icon name="chevron-down" class="pointer-events-none absolute top-3.75 right-3 size-4.5 text-muted" />
                    </div>
                </div>
            @endforeach

            <div class="flex min-w-0 flex-col gap-1">
                <label for="filter-village" class="text-label leading-[1.4] text-muted">{{ __('search.village') }}</label>
                <input id="filter-village" type="text" name="village" value="{{ $village }}" wire:model="village" placeholder="{{ __('search.village_placeholder') }}" autocomplete="off"
                    class="h-12 w-full rounded-field border border-field bg-surface px-3.5 text-ui text-body">
            </div>
        </div>
    </fieldset>
</form>
