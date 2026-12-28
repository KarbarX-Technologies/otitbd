@props(['scene', 'full' => true])
{{--
    The scene behind the content: sky, sun or moon, misty tree line, banyan. Only the home page has all of it (full).
    The CSS sky stands on its own; resources/js/scene.js paints the canvases and adds the
    stars, rain, falling leaves and the leaf sprays down both edges.
    The sun or moon stays in its place on the screen while the page scrolls. --p: how far it has crossed the sky.
    data-p: share of the scroll it moves by. data-m: pixels it follows the pointer. data-g: lean with scroll speed.
--}}
<div class="sky" aria-hidden="true">
    <div data-stars></div>
    <div class="orb" style="--p: {{ round($scene->progress, 3) }}" data-crossing="{{ json_encode($scene->crossing) }}">
        <div class="orb-glow"></div>
        <canvas class="orb-rays" data-k="rays"></canvas>
        <canvas class="orb-moon" data-k="orb"></canvas>
    </div>
    @if ($full)
        <canvas class="ridge" data-k="ridge" data-a="0" data-p=".26" data-m="4" style="top: 560px"></canvas>
        <canvas class="ridge" data-k="ridge" data-a="1" data-p=".18" data-m="8" style="top: 630px"></canvas>
        <canvas class="ridge" data-k="ridge" data-a="2" data-p=".1" data-m="12" style="top: 710px; height: 330px"></canvas>
        <div class="mist" style="left: -10%; top: 640px; height: 130px"></div>
        <div class="mist" style="left: -20%; top: 740px; height: 150px"></div>
        <div class="mist cloud" style="left: -10%; top: 40px; height: 420px"></div>
        <div class="village"></div>
        <div class="kash"></div>
        <div data-birds></div>
        <canvas class="trunk" data-k="trunk" data-p=".06" data-m="10"></canvas>
        <canvas class="far" data-k="far" data-p=".16" data-m="7"></canvas>
    @else
        <canvas class="ridge" data-k="ridge" data-a="0" data-p=".18" style="top: 250px"></canvas>
        <canvas class="ridge" data-k="ridge" data-a="1" data-p=".1" style="top: 330px"></canvas>
    @endif
    <div class="canopy l" data-p="-.07" data-m="18" data-g="-.35"><canvas class="sway" data-live data-k="canopy" data-a="l"></canvas></div>
    <div class="canopy r" data-p="-.07" data-m="18" data-g=".35"><canvas class="sway" data-live data-k="canopy" data-a="r"></canvas></div>
    @if ($full)
        <div data-rain></div>
    @endif
</div>
<div class="edges" data-edges aria-hidden="true"></div>
