{{-- A plain data table that scrolls sideways on a phone instead of squeezing. --}}
@props(['empty' => false])
@if ($empty)
    <p class="text-muted">{{ __('admin.empty') }}</p>
@else
    <div class="-mx-5 overflow-x-auto px-5 md:mx-0 md:px-0">
        <table class="w-full border-collapse text-left text-meta tabular-nums [&_td]:border-t [&_td]:border-line [&_td]:px-3 [&_td]:py-2.5 [&_td]:align-middle [&_th]:px-3 [&_th]:pb-2 [&_th]:text-label [&_th]:font-medium [&_th]:whitespace-nowrap [&_th]:text-muted">
            {{ $slot }}
        </table>
    </div>
@endif
