@php
    use App\Enums\Relation;

    $main = 'inline-flex min-h-13 w-full cursor-pointer items-center justify-center rounded-button bg-sage px-6 text-center text-md font-medium text-surface-raised hover:bg-sage-dark hover:text-surface-raised';
    $select = 'h-12 w-full rounded-field border border-field bg-surface-raised px-3.5 text-ui text-ink';
    $label = 'text-label font-medium text-ink';
    $name = $tree->shown($to)->name;
    $old = old('relation', $chosen?->value);
@endphp
<x-layouts.app :title="__('tree.add')" :noindex="true" mood="still">
    <div class="flex justify-center px-4 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-130 min-w-0 flex-col gap-6">
            <div class="flex flex-col gap-1 text-center">
                <h1 class="font-serif text-[27px] leading-normal font-medium text-ink md:text-4xl">{{ __('tree.add') }}</h1>
                <p class="leading-[1.7]">{{ __('tree.who_is', ['name' => $name]) }}</p>
            </div>
            <form method="POST" action="{{ $tree->url('memorials.family.store') }}" novalidate class="glass sheet group flex flex-col gap-5">
                @csrf
                <input type="hidden" name="to" value="{{ $to->slug }}">
                <fieldset class="flex min-w-0 flex-col" @error('relation') aria-describedby="relation-error" @enderror>
                    <legend class="sr-only">{{ __('tree.who_is', ['name' => $name]) }}</legend>
                    <div class="grid grid-cols-3 gap-2">
                        @foreach ($relations as $relation)
                            <label class="flex min-h-12 cursor-pointer items-center justify-center rounded-full border border-field bg-surface-raised px-2 text-center text-ui leading-tight text-ink has-checked:border-sage has-checked:bg-sage has-checked:text-surface-raised has-focus-visible:outline-2 has-focus-visible:outline-gold">
                                <input type="radio" name="relation" id="is-{{ $relation->value }}" value="{{ $relation->value }}" class="sr-only" @checked($old === $relation->value)>{{ $relation->label($to->gender) }}
                            </label>
                        @endforeach
                    </div>
                    @if (! in_array(Relation::Brother, $relations, true))
                        <p class="mt-2 text-meta leading-[1.6] text-muted">{{ __('tree.errors.parent_first') }}</p>
                    @endif
                    @error('relation') <p id="relation-error" role="alert" class="mt-2 text-meta leading-[1.6] text-gold">{{ $message }}</p> @enderror
                </fieldset>

                {{-- For a wife or husband: two people already in the tree, as when cousins marry. --}}
                @if ($inTree->isNotEmpty())
                    <details class="hidden group-has-[#is-wife:checked]:block group-has-[#is-husband:checked]:block" @if (old('in_tree') || $errors->has('in_tree')) open @endif>
                        <summary class="flex min-h-11 cursor-pointer items-center text-ui text-sage underline underline-offset-4">{{ __('tree.in_tree') }}</summary>
                        <div class="flex flex-col gap-2">
                            <label for="in-tree" class="{{ $label }}">{{ __('tree.in_tree_choose') }}</label>
                            <select id="in-tree" name="in_tree" class="{{ $select }}" @error('in_tree') aria-describedby="in-tree-error" @enderror>
                                <option value="">{{ __('tree.own_page_none') }}</option>
                                @foreach ($inTree as $person)
                                    <option value="{{ $person->slug }}" @selected(old('in_tree') === $person->slug)>{{ $tree->shown($person)->name }}{{ ($labels[$person->id] ?? '') === '' ? '' : ' ('.$labels[$person->id].')' }}</option>
                                @endforeach
                            </select>
                            @error('in_tree') <p id="in-tree-error" role="alert" class="text-meta leading-[1.6] text-gold">{{ $message }}</p> @enderror
                        </div>
                    </details>
                @endif
                {{-- Nothing more to write about someone who is already there. --}}
                <div class="flex flex-col gap-5 [form:has(#is-wife:checked,#is-husband:checked):has(#in-tree_option:checked:not([value='']))_&]:hidden">
                    @if ($pages->isNotEmpty())
                        <div class="flex flex-col gap-2">
                            <label for="own-page" class="{{ $label }}">{{ __('tree.own_page') }}</label>
                            <select id="own-page" name="page" class="{{ $select }}">
                                <option value="">{{ __('tree.own_page_none') }}</option>
                                @foreach ($pages as $page)
                                    <option value="{{ $page->slug }}" @selected(old('page') === $page->slug)>{{ $page->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <div class="flex flex-col gap-5 group-has-[#own-page_option:checked:not([value=''])]:hidden">
                        @include('tree.facts', ['person' => null])
                    </div>
                </div>

                {{-- For a child: who the other parent is. --}}
                @if ($partners->isNotEmpty())
                    <div class="hidden flex-col gap-2 group-has-[#is-son:checked]:flex group-has-[#is-daughter:checked]:flex">
                        <label for="other-parent" class="{{ $label }}">{{ __('tree.other_parent') }}</label>
                        <select id="other-parent" name="other_parent" class="{{ $select }}">
                            @foreach ($partners as $partner)
                                <option value="{{ $partner->slug }}" @selected(old('other_parent') === $partner->slug)>{{ $tree->shown($partner)->name }}</option>
                            @endforeach
                            <option value="" @selected(old('other_parent') === '')>{{ __('tree.not_known') }}</option>
                        </select>
                    </div>
                @endif
                {{-- For a brother or sister: the same parents, unless the family says otherwise. --}}
                @if (count($parentChoices) > 1)
                    <details class="hidden group-has-[#is-brother:checked]:block group-has-[#is-sister:checked]:block" @if ($errors->has('parents') || old('parents', array_key_first($parentChoices)) !== array_key_first($parentChoices)) open @endif>
                        <summary class="flex min-h-11 cursor-pointer items-center text-ui text-sage underline underline-offset-4">{{ __('tree.parents_differ') }}</summary>
                        <div class="flex flex-col gap-2">
                            <label for="parents" class="{{ $label }}">{{ __('tree.their_parents') }}</label>
                            <select id="parents" name="parents" class="{{ $select }}" @error('parents') aria-describedby="parents-error" @enderror>
                                @foreach ($parentChoices as $value => $couple)
                                    @php($names = array_map(fn ($parent) => $tree->shown($parent)->name, $couple))
                                    <option value="{{ $value }}" @selected(old('parents') === $value)>{{ count($couple) > 1
                                        ? __('tree.and', ['first' => $names[0], 'last' => $names[1]])
                                        : __('tree.only_parent.'.($couple[0]->gender->value ?? 'unknown'), ['name' => $names[0]]) }}</option>
                                @endforeach
                            </select>
                            @error('parents') <p id="parents-error" role="alert" class="text-meta leading-[1.6] text-gold">{{ $message }}</p> @enderror
                        </div>
                    </details>
                @endif
                {{-- For a second parent: are the two married? --}}
                @if ($parents->count() === 1)
                    <label class="hidden min-h-11 cursor-pointer items-center gap-3 text-ui group-has-[#is-father:checked]:flex group-has-[#is-mother:checked]:flex">
                        <input type="hidden" name="married" value="0"><input type="checkbox" name="married" value="1" class="size-5 shrink-0 accent-sage" @checked(old('married', '1') === '1')>
                        {{ __('tree.married', ['name' => $tree->shown($parents->first())->name]) }}
                    </label>
                @endif
                <button type="submit" class="{{ $main }}">{{ __('tree.save_add') }}</button>
                <a href="{{ $tree->url('memorials.family', ['person' => $to->slug]) }}" class="inline-flex min-h-11 items-center self-center text-ui text-sage underline underline-offset-4">{{ __('family.back') }}</a>
            </form>
        </div>
    </div>
</x-layouts.app>
