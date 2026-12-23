@props(['full' => true])
{{-- Still water and grass behind the closing words and the footer. --}}
<div class="water" aria-hidden="true">
    <div class="water-air"></div>
    <canvas class="ridge" data-k="ridge" data-a="1" data-m="5"></canvas>
    <div class="water-still"></div>
    <div class="water-glow"></div>
    <div data-shimmer></div>
    <canvas class="grass" data-k="grass" data-m="14"></canvas>
    @if ($full)
        <div data-flies></div>
    @endif
</div>
