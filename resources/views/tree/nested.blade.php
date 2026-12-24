<ul class="flex flex-col gap-1 pl-4">
    @foreach ($items as $item)
        <li class="list-disc">
            @foreach ([$item['person'], ...$item['partners']] as $one)
                @if (! $loop->first) + @endif
                <a href="{{ $tree->url('memorials.family', ['person' => $one->slug]) }}" class="inline-flex min-h-11 items-center text-ink underline decoration-line underline-offset-4">{{ $words->name($one) }}</a>
                <span class="text-meta text-muted">{{ $words->line($one) }}</span>
            @endforeach
            @php($children = array_merge([], ...array_column($item['groups'], 'children')))
            @if ($children !== [])
                @include('tree.nested', ['items' => $children])
            @endif
        </li>
    @endforeach
</ul>
