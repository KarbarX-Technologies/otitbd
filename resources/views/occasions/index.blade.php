@php
    use App\Support\Numerals;

    $main = 'inline-flex min-h-13 w-full items-center justify-center rounded-button bg-sage px-6 text-center text-md font-medium text-surface-raised hover:bg-sage-dark hover:text-surface-raised';
    $guests = fn (int $count): string => $count === 0 ? __('occasions.no_guests') : trans_choice('occasions.guests', $count, ['count' => Numerals::localize($count, app()->getLocale())]);
@endphp
<x-layouts.app :title="__('occasions.menu')" :noindex="true" mood="still">
    <div class="flex justify-center px-4 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-130 min-w-0 flex-col gap-6">
            <div class="flex flex-col gap-1 text-center">
                <h1 class="font-serif text-[27px] leading-normal font-medium text-ink md:text-4xl">{{ __('occasions.menu') }}</h1>
                <p class="leading-[1.7]">{{ __('occasions.intro') }}</p>
            </div>
            @if (session('status'))
                <p role="status" class="rounded-field border border-sage-mid bg-sage-tint px-4 py-3 text-meta text-ink">{{ session('status') }}</p>
            @endif
            @if ($canMake)
                <a href="{{ route('occasions.create') }}" class="{{ $main }}">{{ __('occasions.create') }}</a>
            @else
                <p class="text-center">{{ __('occasions.need_tree') }}</p>
                <a href="{{ route('my.family') }}" class="{{ $main }}">{{ __('guides.tree.action') }}</a>
            @endif
            @if ($occasions->isEmpty() && $canMake)
                <p class="text-center">{{ __('occasions.none') }}</p>
            @elseif ($occasions->isNotEmpty())
                <ul class="glass sheet flex flex-col divide-y divide-line">
                    @foreach ($occasions as $occasion)
                        <li>
                            @if ($counts->has($occasion->id))
                                <a href="{{ route('occasions.show', $occasion) }}" class="group flex min-h-16 items-center justify-between gap-4 py-3">
                                    <span class="flex min-w-0 flex-col">
                                        <span class="font-serif text-lg font-medium wrap-anywhere text-ink group-hover:text-sage">{{ $occasion->name }}</span>
                                        <span class="text-meta leading-[1.6] text-muted">@digits(implode(' · ', array_filter([$occasion->day(), $guests($counts[$occasion->id])])))</span>
                                    </span>
                                    <x-icon name="chevron-right" class="size-5 shrink-0 text-sage" />
                                </a>
                            @else
                                <div class="flex flex-col items-start py-3">
                                    <p class="font-serif text-lg font-medium wrap-anywhere text-ink">{{ $occasion->name }}</p>
                                    <p class="text-meta leading-[1.6] text-muted">{{ __('occasions.left') }}</p>
                                    @include('occasions.delete')
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
            <a href="{{ route('my.family') }}" class="inline-flex min-h-11 items-center self-center text-ui text-sage underline underline-offset-4">{{ __('tree.menu') }}</a>
        </div>
    </div>
</x-layouts.app>
