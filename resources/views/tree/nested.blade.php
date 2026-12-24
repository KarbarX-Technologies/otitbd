<ul class="flex flex-col gap-1 pl-4">
    @foreach ($items as $item)
        <li class="list-disc">
            @foreach ([$item['person'], ...$item['partners']] as $one)
                @if (! $loop->first) + @endif
                <a href="{{ $tree->url('memorials.family', ['person' => $one->slug]) }}" class="inline-flex min-h-11 items-center text-ink underline decoration-line underline-offset-4">{{ $tree->shown($one)->name }}</a>
                <span class="text-meta text-muted">{{ $labels[$one->id] }}</span>
            @endforeach
            @if ($item['children'] !== [])
                @include('tree.nested', ['items' => $item['children']])
            @endif
        </li>
    @endforeach
</ul>
