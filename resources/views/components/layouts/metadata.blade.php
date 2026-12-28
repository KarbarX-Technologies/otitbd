@php
    use App\Support\PublicPages;
    use Illuminate\Support\Js;
    use Illuminate\Support\Str;

    $route = request()->route()->getName();
    $locale = app()->getLocale();
    $urls = PublicPages::languages(route($route, $memorial ? [$memorial] : []));
    $canonical = $urls[$locale];
    $image = $portrait?->url() ?: asset('android-chrome-512x512.png');
    $name = $memorial?->name;
    if ($memorial && $locale === 'bn') {
        $name = App\Support\Kinship::possessive($name);
    }
    $headline = match ($route) {
        'home' => __('seo.home'),
        'districts.index' => __('seo.districts'),
        'memorials.show' => __($memorial->is_living ? 'seo.profile' : 'seo.memorial', ['name' => $name]),
        default => $title,
    };
    if ($memorial) {
        $intro = __($memorial->is_living ? 'seo.profile_description' : 'seo.memorial_description', ['name' => $name]);
        $summary = trim(strip_tags((string) $memorial->story)) ?: $intro;
        if ($memorial->district) {
            $headline .= ' · '.$memorial->district->name;
        }
    } else {
        $summary = __(PublicPages::DESCRIPTIONS[$route]);
    }
    $description = Str::limit(Str::squish(strip_tags($summary)), 160, '…', preserveWords: true);
    $pageTitle = $headline.' · OtitBD';
    $schema = [
        '@context' => 'https://schema.org',
        '@type' => match ($route) {
            'home' => 'WebSite',
            'about' => 'AboutPage',
            'districts.index', 'notable.index' => 'CollectionPage',
            default => 'WebPage',
        },
        'name' => $route === 'home' ? 'OtitBD' : $headline,
        'url' => $canonical,
        'description' => $description,
        'inLanguage' => $locale,
        'image' => $image,
    ];
    if ($memorial) {
        $schema['mainEntity'] = ['@type' => 'Person', 'name' => $memorial->name];
    }
@endphp
<title>{{ $pageTitle }}</title>
<meta name="description" content="{{ $description }}">
<link rel="canonical" href="{{ $canonical }}">
@foreach ($urls + ['x-default' => $urls['bn']] as $code => $url)
    <link rel="alternate" hreflang="{{ $code }}" href="{{ $url }}">
@endforeach
<meta property="og:site_name" content="OtitBD">
<meta property="og:type" content="website">
<meta property="og:locale" content="{{ $locale === 'bn' ? 'bn_BD' : 'en_BD' }}">
<meta property="og:title" content="{{ $pageTitle }}">
<meta property="og:description" content="{{ $description }}">
<meta property="og:url" content="{{ $canonical }}">
<meta property="og:image" content="{{ $image }}">
<meta name="twitter:card" content="summary">
<meta name="twitter:title" content="{{ $pageTitle }}">
<meta name="twitter:description" content="{{ $description }}">
<meta name="twitter:image" content="{{ $image }}">
<script type="application/ld+json">{!! Js::encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
