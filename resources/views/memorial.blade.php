@php
    use App\Enums\DatePrecision;
    use App\Enums\Relation;
    use App\Enums\Visibility;

    $locale = app()->getLocale();
    $place = collect([
        $memorial->village ? __('memorial.village', ['village' => $memorial->village]) : null,
        $memorial->upazila?->name,
        $memorial->district?->name,
    ])->filter()->implode(', ');
    /* Full dates only where the day is known; years already show above. */
    $dates = collect([
        'born' => $memorial->birth_precision === DatePrecision::Day ? $memorial->birth_date : null,
        'died' => $memorial->death_precision === DatePrecision::Day ? $memorial->death_date : null,
    ])->filter()->map(fn ($date, $event) => __("memorial.$event", ['date' => $date->locale($locale)->translatedFormat('j F Y')]))->implode(' · ');
    $paragraphs = preg_split('/\R\s*\R/u', trim((string) $memorial->story), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $shareText = __('memorial.share_text', ['name' => $memorial->name]).' '.$pageUrl;
@endphp
<x-layouts.app :title="$memorial->name" :noindex="$memorial->visibility !== Visibility::Public" mood="calm">
    <div class="flex justify-center px-5 pt-4 pb-12 md:px-10 md:pt-8 md:pb-20">
        <div class="flex w-full max-w-280 min-w-0 flex-col gap-10 md:grid md:grid-cols-[minmax(0,380px)_minmax(0,1fr)] md:grid-rows-[auto_1fr] md:items-start md:gap-x-18 md:gap-y-6">
            {{-- Portrait, name, years, place, sharing --}}
            <div class="flex flex-col gap-5 md:col-start-1 md:row-start-1 md:gap-6">
                @if (session('status'))
                    <p role="status" class="rounded-field border border-sage-mid bg-sage-tint px-4 py-3 text-meta text-ink">{{ session('status') }}</p>
                @endif
                @can('update', $memorial)
                    <a href="{{ route('memorials.edit', $memorial) }}"
                        class="inline-flex min-h-11 items-center gap-2 self-center text-ui font-medium text-sage underline decoration-sage-mid underline-offset-5 hover:decoration-sage md:self-start">{{ __('editor.edit') }}</a>
                @endcan
                @if ($isFamily && $tree)
                    <a id="tree-link" href="{{ $tree->url('memorials.family') }}"
                        class="inline-flex min-h-11 items-center gap-2 self-center text-ui font-medium text-sage underline decoration-sage-mid underline-offset-5 hover:decoration-sage md:self-start">{{ __($tree->hasRelatives() ? 'tree.section_open' : 'tree.section_start') }}</a>
                @endif
                @if ($isFamily && ! $memorial->isOwnPageWhileAlive())
                    <a href="{{ route('memorials.members', $memorial) }}"
                        class="inline-flex min-h-11 items-center gap-2 self-center text-ui font-medium text-sage underline decoration-sage-mid underline-offset-5 hover:decoration-sage md:self-start">{{ __('family.members_link') }}</a>
                    @can('approve', $memorial)
                        <a href="{{ route('memorials.approve', $memorial) }}"
                            class="inline-flex min-h-11 items-center gap-2 self-center text-ui font-medium text-sage underline decoration-sage-mid underline-offset-5 hover:decoration-sage md:self-start">{{ __('family.approve_title') }}</a>
                    @endcan
                @endif
                <figure class="flex flex-col gap-1.5 self-center md:self-stretch">
                    <x-scene.frame :person="['photo' => $portrait?->url(), 'name' => $memorial->name]" eager class="mb-9! self-center" />
                    @if ($portrait?->credit)
                        <figcaption class="max-w-72.5 self-center text-center text-[13px] leading-normal text-muted">
                            {{ __('media.credit') }}
                            @if ($portrait->credit_url)
                                <a href="{{ $portrait->credit_url }}" target="_blank" rel="noopener noreferrer nofollow" class="underline underline-offset-3">{{ $portrait->credit }}</a>
                            @else
                                {{ $portrait->credit }}
                            @endif
                        </figcaption>
                    @endif
                </figure>

                <div class="flex flex-col items-center gap-1 text-center md:items-start md:text-left">
                    <h1 class="font-serif text-[31px] leading-normal font-medium text-ink md:text-4xl">{{ $memorial->name }}</h1>
                    @if ($memorial->notable_field)
                        <p class="text-ui leading-[1.6] text-sage">
                            <a href="{{ route('notable.index') }}" class="underline decoration-sage-mid underline-offset-5 hover:decoration-sage">{{ __('notable.title') }}</a>
                            · {{ __('notable.fields.'.$memorial->notable_field->value) }}
                        </p>
                    @endif
                    <x-life-years :memorial="$memorial" class="font-serif text-[21px] leading-normal tracking-[0.03em] text-gold md:text-[23px]" />
                    @if ($lifespan = $memorial->lifespan())
                        <p class="text-ui leading-[1.6] text-muted">@digits(__($lifespan['approx'] ? 'memorial.lived_about' : 'memorial.lived', ['years' => $lifespan['years']]))</p>
                    @endif
                    @if ($place !== '')
                        <p class="mt-1 flex items-center gap-1.5 text-ui leading-[1.6]">
                            <x-icon name="pin" class="size-4.5 text-sage" />
                            <span>{{ $place }}</span>
                        </p>
                    @endif
                    @if ($dates !== '')
                        <p class="text-[15px] leading-[1.6] text-muted">@digits($dates)</p>
                    @endif
                </div>

                <div class="flex flex-col gap-2">
                    <p class="text-center text-[15px] leading-[1.6] text-muted md:text-left">{{ __('memorial.share') }}</p>
                    <div class="grid grid-cols-2 gap-2.5">
                        <a href="https://wa.me/?text={{ rawurlencode($shareText) }}" target="_blank" rel="noopener noreferrer"
                            class="inline-flex min-h-12 items-center justify-center gap-2 rounded-[14px] border border-sage-mid px-5 text-ui font-medium text-sage hover:bg-sage-tint">
                            <x-icon name="share" class="size-4.5" />{{ __('memorial.whatsapp') }}
                        </a>
                        <a href="https://www.facebook.com/sharer/sharer.php?u={{ urlencode($pageUrl) }}" target="_blank" rel="noopener noreferrer"
                            class="inline-flex min-h-12 items-center justify-center gap-2 rounded-[14px] border border-sage-mid px-5 text-ui font-medium text-sage hover:bg-sage-tint">
                            <x-icon name="share" class="size-4.5" />{{ __('memorial.facebook') }}
                        </a>
                    </div>
                    @if ($memorial->visibility !== Visibility::Family)
                        <a href="{{ route('memorials.card', $memorial->visibility === Visibility::Link ? [$memorial, 'key' => $memorial->link_token] : $memorial) }}"
                            class="inline-flex min-h-11 items-center justify-center gap-2 self-center text-ui font-medium text-sage underline decoration-sage-mid underline-offset-5 hover:decoration-sage md:self-start">{{ __('card.open_card') }}</a>
                    @endif
                    @if (! $isFamily && $memorial->takesMembers())
                        <a href="{{ route('memorials.join', $memorial->visibility === Visibility::Link ? [$memorial, 'key' => $memorial->link_token] : $memorial) }}" rel="nofollow"
                            class="inline-flex min-h-11 items-center gap-2 self-center text-ui font-medium text-sage underline decoration-sage-mid underline-offset-5 hover:decoration-sage md:self-start">{{ __('family.join_ask') }}</a>
                    @endif
                </div>
            </div>

            {{-- Story, photos and videos, বরেণ্য circle and sources, then visitors' messages --}}
            <div class="glass sheet flex min-w-0 flex-col gap-14 md:col-start-2 md:row-span-2 md:row-start-1">
                    @if ($paragraphs !== [])
                        <section aria-labelledby="story-heading" class="flex flex-col gap-3.5">
                            <h2 id="story-heading" class="text-2xl md:text-3xl">{{ __('memorial.story') }}</h2>
                            <div class="flex max-w-[70ch] flex-col gap-3.5 text-md md:text-lg">
                                @foreach ($paragraphs as $paragraph)
                                    <p class="leading-[1.85]">{!! nl2br(e($paragraph), false) !!}</p>
                                @endforeach
                            </div>
                        </section>
                    @endif

                    @if ($stories->isNotEmpty())
                        <section aria-labelledby="stories-heading" class="flex flex-col gap-5">
                            <h2 id="stories-heading" class="text-2xl md:text-3xl">{{ __('family.stories_heading') }}</h2>
                            @foreach ($stories as $story)
                                <figure class="flex max-w-[70ch] flex-col gap-2">
                                    <blockquote class="text-md leading-[1.85] break-words">{!! nl2br(e($story->body), false) !!}</blockquote>
                                    <figcaption class="flex flex-wrap items-center gap-x-2 text-meta font-medium text-sage">
                                        {{ $story->signature($isFamily) }}
                                        @if ($isFamily && $story->audience !== \App\Enums\Audience::Everyone)
                                            <span class="rounded-full bg-sage-tint px-2.5 py-0.5 text-label font-normal text-ink">{{ __('family.family_only') }}</span>
                                        @endif
                                    </figcaption>
                                </figure>
                            @endforeach
                        </section>
                    @endif

                    @if ($media->isNotEmpty())
                        {{-- Small WebP copies, loaded as they scroll into view; a video loads only when tapped. --}}
                        <section aria-labelledby="media-heading" class="flex flex-col gap-3.5">
                            <h2 id="media-heading" class="text-2xl md:text-3xl">{{ __('memorial.media') }}</h2>
                            <ul class="grid grid-cols-2 gap-3 md:grid-cols-3 md:gap-4">
                                @foreach ($media as $item)
                                    @php($alt = $item->caption ?? __($item->kind === \App\Enums\MediaKind::Video ? 'media.video_alt' : 'media.photo_alt', ['number' => $loop->iteration]))
                                    <li @class(['min-w-0', 'col-span-full' => $item->kind === \App\Enums\MediaKind::Video])>
                                        <figure class="flex flex-col gap-1.5">
                                            @if ($item->kind === \App\Enums\MediaKind::Video)
                                                <video controls playsinline preload="none" poster="{{ $item->thumbUrl() }}" src="{{ $item->url() }}"
                                                    width="{{ $item->width }}" height="{{ $item->height }}" aria-label="@digits($alt)"
                                                    class="max-h-[80vh] w-full rounded-card bg-black object-contain"></video>
                                            @else
                                                <a href="{{ $item->url() }}" class="block aspect-square overflow-hidden rounded-card bg-sage-tint">
                                                    <img src="{{ $item->thumbUrl() }}" alt="@digits($alt)" loading="lazy" decoding="async"
                                                        width="{{ $item->width }}" height="{{ $item->height }}" class="size-full object-cover">
                                                </a>
                                            @endif
                                            @if ($item->caption || $item->credit)
                                                <figcaption class="text-meta leading-[1.6] text-muted">
                                                    {{ $item->caption }}
                                                    @if ($item->credit)
                                                        <span class="block text-[13px]">{{ __('media.credit') }}
                                                            @if ($item->credit_url)
                                                                <a href="{{ $item->credit_url }}" target="_blank" rel="noopener noreferrer nofollow" class="underline underline-offset-3">{{ $item->credit }}</a>
                                                            @else
                                                                {{ $item->credit }}
                                                            @endif
                                                        </span>
                                                    @endif
                                                </figcaption>
                                            @endif
                                            @if ($isFamily && $memorial->takesMembers())
                                                <p class="flex flex-wrap items-center gap-x-2 text-meta text-muted">
                                                    @if ($item->uploaded_by)
                                                        <span>{{ $item->uploaded_by === auth()->id() ? __('family.given_by_you') : __('family.given_by', ['name' => $names[$item->uploaded_by] ?? ($item->uploader?->name ?: __('family.someone'))]) }}</span>
                                                    @endif
                                                    @if ($item->audience !== \App\Enums\Audience::Everyone)
                                                        <span class="rounded-full bg-sage-tint px-2.5 py-0.5 text-label text-ink">{{ __('family.family_only') }}</span>
                                                    @endif
                                                </p>
                                            @endif
                                        </figure>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endif

                    @if ($isFamily && $memorial->takesMembers())
                        <a href="{{ route('memorials.add', $memorial) }}"
                            class="inline-flex min-h-13 items-center justify-center self-stretch rounded-button bg-sage px-6 text-md font-medium text-surface-raised hover:bg-sage-dark hover:text-surface-raised md:self-start">{{ __('family.add_link') }}</a>
                    @endif

                    @if ($tree)
                        <section aria-labelledby="family-heading" class="flex flex-col items-start gap-3.5">
                            <h2 id="family-heading" class="text-2xl md:text-3xl">{{ __('tree.section') }}</h2>
                            <p class="max-w-[60ch] leading-[1.7]">{{ __($tree->hasRelatives() ? 'tree.section_text' : 'tree.section_empty') }}</p>
                            @php($button = 'min-h-12 items-center justify-center rounded-[14px] border border-sage-mid px-6 text-ui font-medium text-sage hover:bg-sage-tint')
                            @if ($tree->hasRelatives())
                                {{-- Close family on a phone; the whole tree where there is room for it. --}}
                                <a href="{{ $tree->url('memorials.family') }}" class="{{ $button }} inline-flex lg:hidden">{{ __('tree.section_open') }}</a>
                                <a href="{{ $tree->url('memorials.family.tree') }}" class="{{ $button }} hidden lg:inline-flex">{{ __('tree.section_open') }}</a>
                            @else
                                <ul class="grid w-full max-w-130 grid-cols-2 gap-2.5">
                                    @foreach ([Relation::Father, Relation::Mother, ...Relation::partnersFor($tree->root?->gender)] as $relation)
                                        <li><a href="{{ $tree->url('memorials.family.add', ['as' => $relation->value]) }}" rel="nofollow" class="{{ $button }} inline-flex w-full text-center">{{ $relation->label($tree->root?->gender) }}</a></li>
                                    @endforeach
                                    <li><a href="{{ $tree->url('memorials.family.children') }}" rel="nofollow" class="{{ $button }} inline-flex w-full text-center">{{ __('tree.children') }}</a></li>
                                </ul>
                            @endif
                        </section>
                    @endif

                    @if ($circle['links'])
                        <section aria-labelledby="relations-heading" class="flex flex-col gap-3.5">
                            <h2 id="relations-heading" class="text-2xl md:text-3xl">{{ __('notable.relations_heading') }}</h2>
                            <ul class="flex max-w-[70ch] flex-col gap-2 text-ui leading-[1.6]">
                                @foreach ($circle['links'] as $link)
                                    <li>
                                        <span class="text-muted">{{ __('notable.relations.'.$link['relation']) }}:</span>
                                        <a href="{{ route('memorials.show', $link['memorial']) }}"
                                            class="text-sage underline decoration-sage-mid underline-offset-5 hover:decoration-sage">{{ $link['memorial']->name }}</a>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endif

                    @foreach ($circle['groups'] as $group => $members)
                        <section aria-labelledby="group-{{ $group }}-heading" class="flex flex-col gap-3.5">
                            <h2 id="group-{{ $group }}-heading" class="text-2xl md:text-3xl">{{ __('notable.groups.'.$group) }}</h2>
                            <ul class="grid max-w-[70ch] gap-x-6 gap-y-2 text-ui leading-[1.6] sm:grid-cols-2">
                                @foreach ($members as $member)
                                    <li class="flex flex-wrap items-baseline gap-x-2">
                                        <a href="{{ route('memorials.show', $member) }}"
                                            class="text-sage underline decoration-sage-mid underline-offset-5 hover:decoration-sage">{{ $member->name }}</a>
                                        <x-life-years :memorial="$member" class="text-meta text-muted" />
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endforeach

                    @if ($memorial->sources)
                        <section aria-labelledby="sources-heading" class="flex flex-col gap-3.5">
                            <h2 id="sources-heading" class="text-2xl md:text-3xl">{{ __('notable.sources') }}</h2>
                            <ol class="flex max-w-[70ch] list-decimal flex-col gap-2 pl-6 text-ui leading-[1.6]">
                                @foreach ($memorial->sources as $source)
                                    <li>
                                        <a href="{{ $source['url'] }}" target="_blank" rel="noopener noreferrer nofollow"
                                            class="text-sage underline decoration-sage-mid underline-offset-5 hover:decoration-sage">{{ $source['title'] }}</a>
                                    </li>
                                @endforeach
                            </ol>
                        </section>
                    @endif

                    @include('memorial.messages')
                </div>

            {{-- Funded until, and the contribute option every page carries --}}
            <aside class="flex flex-col gap-2.5 rounded-card bg-sage-tint p-5 md:col-start-1 md:row-start-2">
                @if ($memorial->funded_until !== null)
                    <p class="flex items-start gap-2.5 font-serif text-lg leading-[1.65] text-ink">
                        <x-icon name="leaf" class="mt-1 size-5.5 text-sage" />
                        <span>@digits(__('memorial.funded_until', ['year' => $memorial->funded_until]))</span>
                    </p>
                @endif
                <p class="text-meta leading-[1.7]">{{ __('memorial.contribute_text') }}</p>
                <a href="{{ route('contribute', $memorial->visibility === \App\Enums\Visibility::Link ? ['m' => $memorial, 'key' => $memorial->link_token] : ['m' => $memorial]) }}"
                    class="inline-flex min-h-12 items-center justify-center self-start rounded-[14px] border border-sage bg-bg px-6 text-ui font-medium text-sage hover:bg-surface-raised">{{ __('memorial.contribute') }}</a>
            </aside>
        </div>
    </div>
</x-layouts.app>
