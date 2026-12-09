@props(['level', 'options', 'selected' => null, 'disabledHint' => null, 'emptyLabel' => null])
@php
    $items = $options->map(fn ($area) => [
        'id' => $area->id,
        'name' => $area->name,
        'alt' => trim(($area->name === $area->name_bn ? $area->name_en : $area->name_bn).' '.implode(' ', $area->aliases ?? [])),
    ])->values();
    $selectedName = $options->firstWhere('id', $selected)?->name;
    $isDisabled = $disabledHint !== null;
    $listId = "filter-{$level}-list";
    $emptyLabel ??= __("search.all_$level");
@endphp
<div {{ $attributes->merge(['class' => 'relative flex min-w-0 flex-col gap-1']) }}
    x-data="areaCombobox({ level: @js($level), options: @js($items), selected: @js($selected), allLabel: @js($emptyLabel) })"
    x-on:click.outside="open && close()">
    <label for="filter-{{ $level }}" class="text-label leading-[1.4] text-muted">{{ __("search.$level") }}</label>

    <input type="hidden" name="{{ $level }}" value="{{ $selected }}" x-bind:value="selectedId ?? ''">

    <div class="relative">
        <input id="filter-{{ $level }}" type="text" role="combobox" autocomplete="off" spellcheck="false"
            aria-autocomplete="list" aria-controls="{{ $listId }}" aria-expanded="false"
            x-bind:aria-expanded="open.toString()"
            x-bind:aria-activedescendant="open && shown.length ? optionId(active) : null"
            value="{{ $selectedName }}" x-model="term"
            placeholder="{{ $emptyLabel }}" @disabled($isDisabled)
            @if ($isDisabled) aria-describedby="filter-{{ $level }}-hint" title="{{ $disabledHint }}" @endif
            x-on:focus="show()" x-on:click="open || show()" x-on:input="open = true; active = 0"
            x-on:keydown.arrow-down.prevent="move(1)" x-on:keydown.arrow-up.prevent="move(-1)"
            x-on:keydown.enter="enter($event)" x-on:keydown.escape="close()" x-on:keydown.tab="open && close()"
            @class([
                'peer h-12 w-full truncate rounded-field border bg-surface pr-9 pl-3.5 text-ui text-ink',
                'hover:border-sage-mid disabled:cursor-not-allowed disabled:border-line disabled:text-muted',
                'border-sage-line' => $selected !== null,
                'border-field' => $selected === null,
            ])>
        <x-icon name="chevron-down" class="pointer-events-none absolute top-3.75 right-3 size-4.5 text-muted transition-transform duration-300 peer-disabled:opacity-50"
            x-bind:class="open && 'rotate-180'" />
    </div>

    @if ($isDisabled)
        <span id="filter-{{ $level }}-hint" class="sr-only">{{ $disabledHint }}</span>
    @endif

    <ul id="{{ $listId }}" role="listbox" aria-label="{{ __("search.$level") }}" x-cloak x-show="open"
        x-transition:enter="transition duration-150 ease-out" x-transition:enter-start="-translate-y-1 opacity-0"
        class="area-list absolute top-full right-0 left-0 z-30 mt-1.5 max-h-72 overflow-y-auto overscroll-contain rounded-field border border-line bg-surface-raised p-1.5 shadow-raised">
        <template x-for="(option, index) in shown" x-bind:key="option.id ?? 'all'">
            <li role="option" x-bind:id="optionId(index)" x-bind:aria-selected="(option.id === selectedId).toString()"
                x-on:mousedown.prevent="pick(option)" x-on:mousemove="active = index"
                class="flex min-h-11 cursor-pointer items-center justify-between gap-2 rounded-[10px] px-3 py-2 text-ui leading-snug"
                x-bind:class="{
                    'bg-sage-tint text-ink': active === index,
                    'text-body': active !== index && option.id !== selectedId,
                    'font-medium text-sage': option.id === selectedId,
                }">
                <span x-text="option.name"></span>
                <x-icon name="check" class="size-4 text-sage" x-show="option.id === selectedId" />
            </li>
        </template>
        <li x-show="shown.length === 0" class="px-3 py-2.5 text-meta leading-snug text-body">{{ __('search.no_area_match') }}</li>
    </ul>
</div>
