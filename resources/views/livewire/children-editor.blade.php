@php
    use App\Enums\Relation;
    use App\Support\Kinship;

    $main = 'inline-flex min-h-13 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-6 text-center text-md font-medium text-surface-raised hover:bg-sage-dark hover:text-surface-raised disabled:opacity-60';
    $outline = 'inline-flex min-h-12 w-full cursor-pointer items-center justify-center rounded-button border border-sage-mid bg-surface-raised px-6 text-center text-ui font-medium text-sage hover:bg-sage-tint';
    $quiet = 'inline-flex min-h-11 cursor-pointer items-center text-ui text-sage underline underline-offset-4';
    $field = 'h-12 w-full rounded-field border border-field bg-surface-raised px-3.5 text-ui text-ink aria-invalid:border-gold';
    $label = 'text-label font-medium text-ink';
    $error = 'text-meta leading-[1.6] text-gold';
    $pill = 'flex min-h-12 cursor-pointer items-center justify-center rounded-full border border-field bg-surface-raised px-2 text-ui text-ink has-checked:border-sage has-checked:bg-sage has-checked:text-surface-raised has-focus-visible:outline-2 has-focus-visible:outline-gold';
    $arrow = 'inline-flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-full border border-sage-mid bg-surface-raised text-sage hover:bg-sage-tint disabled:cursor-default disabled:opacity-40';
@endphp
<form wire:submit="save" novalidate class="flex flex-col gap-6">
    <div class="flex flex-col gap-1 text-center">
        <h1 class="font-serif text-[27px] leading-normal font-medium text-ink md:text-4xl">{{ __('tree.children_of', ['of' => Kinship::possessive($tree->shown($parent)->name)]) }}</h1>
        <p class="leading-[1.7]">{{ __($unknownOrder ? 'tree.children_hint_unordered' : 'tree.children_hint') }}</p>
    </div>

    @if ($partners->isEmpty())
        @php($who = Str::lower(Relation::Spouse->label($parent->gender)))
        <p class="rounded-card bg-sage-tint p-4 text-meta leading-[1.7]">{{ __('tree.children_spouse_first', ['who' => $who]) }}
            <a href="{{ $tree->url('memorials.family.add', ['to' => $parent->slug, 'as' => 'spouse']) }}" class="{{ $quiet }}">{{ __('tree.children_add_spouse', ['who' => $who]) }}</a>
        </p>
    @else
        <div class="glass sheet flex flex-col gap-2">
            <label for="other-parent" class="{{ $label }}">{{ __('tree.children_other_parent') }}</label>
            <select id="other-parent" wire:model="otherParent" class="{{ $field }}">
                @foreach ($partners as $partner)
                    <option value="{{ $partner->slug }}">{{ $tree->shown($partner)->name }}</option>
                @endforeach
                <option value="">{{ __('tree.not_known') }}</option>
            </select>
        </div>
    @endif

    <label class="flex min-h-11 cursor-pointer items-center gap-3 self-start text-ui">
        <input type="checkbox" wire:model.live="unknownOrder" class="size-5 shrink-0 accent-sage">{{ __('tree.order_unknown') }}
    </label>

    <ol class="flex flex-col gap-4">
        @foreach ($order as $key)
            @php($child = $children->get($key))
            @continue($child === null && ! isset($rows[$key]))
            @php($number = \App\Support\Numerals::localize($loop->iteration, app()->getLocale()))
            @php($called = $child ? $tree->shown($child)->name : __('tree.new_child', ['number' => $number]))
            <li wire:key="child-{{ $key }}" class="glass sheet flex flex-col gap-4">
                <div class="flex items-center gap-3">
                    <div class="flex min-w-0 grow flex-col">
                        <span class="font-medium text-ink">{{ $called }}</span>
                        @if ($child)
                            <x-life-years :memorial="$tree->shown($child)" class="text-meta" />
                        @endif
                    </div>
                    @unless ($unknownOrder)
                        <button type="button" wire:click="move('{{ $key }}', -1)" @disabled($loop->first) class="{{ $arrow }}"><x-icon name="chevron-down" class="size-5 rotate-180" /><span class="sr-only">{{ __('tree.move_up', ['name' => $called]) }}</span></button>
                        <button type="button" wire:click="move('{{ $key }}', 1)" @disabled($loop->last) class="{{ $arrow }}"><x-icon name="chevron-down" class="size-5" /><span class="sr-only">{{ __('tree.move_down', ['name' => $called]) }}</span></button>
                    @endunless
                </div>
                @unless ($child)
                    <div class="flex flex-col gap-2">
                        <label for="{{ $key }}-name" class="{{ $label }}">{{ __('tree.name') }}</label>
                        <input id="{{ $key }}-name" type="text" wire:model="rows.{{ $key }}.name_bn" maxlength="120" autocomplete="off" class="{{ $field }}" @error("rows.$key.name_bn") aria-invalid="true" aria-describedby="{{ $key }}-name-error" @enderror>
                        @error("rows.$key.name_bn") <p id="{{ $key }}-name-error" class="{{ $error }}">{{ $message }}</p> @enderror
                    </div>
                    @foreach (['gender' => ['male' => 'tree.relations.son', 'female' => 'tree.relations.daughter'], 'living' => ['yes' => 'tree.living', 'no' => 'tree.passed']] as $what => $choices)
                        <fieldset class="flex min-w-0 flex-col" @error("rows.$key.$what") aria-describedby="{{ $key }}-{{ $what }}-error" @enderror>
                            <legend class="sr-only">{{ $called }}: {{ __($what === 'gender' ? 'tree.gender' : 'tree.now') }}</legend>
                            <div class="grid grid-cols-2 gap-2">
                                @foreach ($choices as $value => $text)
                                    <label class="{{ $pill }}"><input type="radio" name="{{ $key }}-{{ $what }}" wire:model="rows.{{ $key }}.{{ $what }}" value="{{ $value }}" class="sr-only">{{ __($text) }}</label>
                                @endforeach
                            </div>
                            @error("rows.$key.$what") <p id="{{ $key }}-{{ $what }}-error" class="{{ $error }} mt-2">{{ $message }}</p> @enderror
                        </fieldset>
                    @endforeach
                    <div class="flex flex-col gap-1">
                        <label for="{{ $key }}-year" class="{{ $label }} mb-1">{{ __('tree.birth_year') }}</label>
                        <input id="{{ $key }}-year" type="text" wire:model="rows.{{ $key }}.birth_year" inputmode="numeric" maxlength="4" autocomplete="off" placeholder="{{ __('tree.birth_example') }}" class="{{ $field }}" @error("rows.$key.birth_year") aria-invalid="true" aria-describedby="{{ $key }}-year-error" @enderror>
                        @error("rows.$key.birth_year") <p id="{{ $key }}-year-error" class="{{ $error }}">{{ $message }}</p> @enderror
                        <div class="flex items-center justify-between gap-4">
                            <label class="flex min-h-11 cursor-pointer items-center gap-3 text-meta"><input type="checkbox" wire:model="rows.{{ $key }}.birth_about" class="size-5 accent-sage">{{ __('tree.about') }}</label>
                            <button type="button" wire:click="removeRow('{{ $key }}')" class="{{ $quiet }}">{{ __('tree.drop_row') }}<span class="sr-only">: {{ $called }}</span></button>
                        </div>
                    </div>
                @endunless
            </li>
        @endforeach
    </ol>

    @if (count($rows) < \App\Livewire\ChildrenEditor::MAX_NEW)
        <button type="button" wire:click="addRow" class="{{ $outline }}">{{ __('tree.one_more') }}</button>
    @endif

    {{-- Who will see the names, before they are saved. --}}
    <p class="rounded-card bg-sage-tint p-4 text-meta leading-[1.7]">{{ __('tree.children_note') }}</p>

    <div class="flex flex-col gap-2.5">
        @if ($errors->any())
            <p role="alert" class="{{ $error }} rounded-field bg-surface-raised px-4 py-3">{{ $errors->first('order') ?: ($errors->first('relation') ?: __('tree.errors.check_rows')) }}</p>
        @endif
        <button type="submit" wire:loading.attr="disabled" wire:target="save" class="{{ $main }}">{{ __('tree.save') }}</button>
        <a href="{{ $tree->url('memorials.family', ['person' => $parent->slug]) }}" class="{{ $quiet }} self-center">{{ __('family.back') }}</a>
    </div>
</form>
