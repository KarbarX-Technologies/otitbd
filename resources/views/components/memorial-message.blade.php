@props(['message'])
{{-- One visitor's message: who wrote it, when (Dhaka time), and the words, escaped. --}}
<div {{ $attributes->class('flex flex-col gap-1.5') }}>
    <p class="flex flex-wrap items-baseline gap-x-3 text-meta">
        <span class="font-medium text-ink">{{ $message->author_name }}</span>
        <time datetime="{{ $message->created_at->toIso8601String() }}" class="text-muted">@digits($message->created_at->timezone(config('app.display_timezone'))->locale(app()->getLocale())->translatedFormat('j F Y'))</time>
    </p>
    <p class="max-w-[70ch] leading-[1.8] break-words">{!! nl2br(e($message->body), false) !!}</p>
</div>
