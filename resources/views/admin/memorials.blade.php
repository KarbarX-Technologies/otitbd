@php
    use App\Enums\Visibility;
    use App\Support\Phone;
@endphp
<x-admin.shell :title="__('admin.nav.memorials')">
    <div class="flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
        <form method="GET" action="{{ route('admin.memorials.index') }}" role="search" class="flex flex-col gap-2">
            <label for="q" class="text-label font-medium text-ink">{{ __('admin.memorial.search_label') }}</label>
            <div class="flex gap-2">
                <input id="q" name="q" type="search" value="{{ $search }}" class="h-11 w-full max-w-90 min-w-0 rounded-field border border-field bg-surface-raised px-3.5 text-ui text-ink hover:border-sage-mid">
                <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-button border border-sage-mid px-5 text-ui font-medium hover:border-sage">{{ __('admin.search') }}</button>
            </div>
            @if ($search !== '')
                <a href="{{ route('admin.memorials.index') }}" class="inline-flex min-h-11 items-center self-start text-meta">{{ __('admin.clear') }}</a>
            @endif
        </form>
        <a href="{{ route('admin.memorials.create') }}" class="inline-flex min-h-11 items-center self-start rounded-button bg-sage px-5 text-ui font-medium text-surface-raised hover:bg-sage-dark hover:text-surface-raised md:self-auto">{{ __('admin.memorial.new') }}</a>
    </div>

    <x-admin.table :empty="$memorials->isEmpty()">
        <thead>
            <tr>
                <th scope="col">{{ __('admin.col.name') }}</th>
                <th scope="col">{{ __('admin.col.visibility') }}</th>
                <th scope="col">{{ __('admin.col.district') }}</th>
                <th scope="col">{{ __('admin.col.died') }}</th>
                <th scope="col">{{ __('admin.col.owner') }}</th>
                <th scope="col"><span class="sr-only">{{ __('admin.col.actions') }}</span></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($memorials as $memorial)
                @php
                    $viewUrl = match (true) {
                        $memorial->isPubliclyListed() => route('memorials.show', $memorial),
                        $memorial->visibility === Visibility::Link => route('memorials.show', [$memorial, 'key' => $memorial->link_token]),
                        default => null,
                    };
                @endphp
                <tr>
                    <td class="text-ink">
                        {{ $memorial->name_bn }}
                        @if ($memorial->is_living)
                            <span class="ms-1.5 rounded-full bg-gold-tint px-2 py-0.5 text-label whitespace-nowrap text-gold">{{ __('admin.memorial.living_badge') }}</span>
                        @endif
                    </td>
                    <td class="whitespace-nowrap">{{ __('admin.memorial.visibility_short.'.$memorial->visibility->value) }}</td>
                    <td class="whitespace-nowrap">{{ $memorial->district?->name }}</td>
                    <td class="whitespace-nowrap">@digits($memorial->death_year ?? '')</td>
                    <td class="whitespace-nowrap">@if ($memorial->owner?->phone) @digits(Phone::local($memorial->owner->phone)) @else {{ $memorial->owner?->email }} @endif</td>
                    <td class="whitespace-nowrap text-right">
                        <a href="{{ route('admin.memorials.edit', $memorial) }}" aria-label="{{ __('admin.memorial.edit_label', ['name' => $memorial->name_bn]) }}" class="inline-flex min-h-11 items-center px-2 text-meta font-medium">{{ __('admin.memorial.edit') }}</a>
                        @if ($viewUrl)
                            <a href="{{ $viewUrl }}" class="inline-flex min-h-11 items-center px-2 text-meta">{{ __('admin.memorial.view') }}</a>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </x-admin.table>

    <x-admin.pager :paginator="$memorials" />
</x-admin.shell>
