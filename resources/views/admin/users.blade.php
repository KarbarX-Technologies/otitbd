@php
    use App\Support\Phone;

    $tz = config('app.display_timezone');
@endphp
<x-admin.shell :title="__('admin.nav.users')">
    <form method="GET" action="{{ route('admin.users.index') }}" role="search" class="flex flex-col gap-2">
        <label for="q" class="text-label font-medium text-ink">{{ __('admin.search_label') }}</label>
        <div class="flex gap-2">
            <input id="q" name="q" type="search" value="{{ $search }}" class="h-11 w-full max-w-90 min-w-0 rounded-field border border-field bg-surface-raised px-3.5 text-ui text-ink hover:border-sage-mid">
            <button type="submit" class="inline-flex min-h-11 cursor-pointer items-center rounded-button bg-sage px-5 text-ui font-medium text-surface-raised hover:bg-sage-dark">{{ __('admin.search') }}</button>
        </div>
        @if ($search !== '')
            <a href="{{ route('admin.users.index') }}" class="inline-flex min-h-11 items-center self-start text-meta">{{ __('admin.clear') }}</a>
        @endif
    </form>

    <x-admin.table :empty="$users->isEmpty()">
        <thead>
            <tr>
                <th scope="col">{{ __('admin.col.phone') }}</th>
                <th scope="col">{{ __('admin.col.name') }}</th>
                <th scope="col">{{ __('admin.col.joined') }}</th>
                <th scope="col">{{ __('admin.col.memorials') }}</th>
                <th scope="col"><span class="sr-only">{{ __('admin.col.actions') }}</span></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($users as $user)
                @php($phone = $user->phone ? Phone::local($user->phone) : '')
                <tr>
                    <td class="whitespace-nowrap text-ink">
                        @digits($phone)
                        @if ($user->is_admin)
                            <span class="ms-1.5 rounded-full bg-gold-tint px-2 py-0.5 text-label text-gold">{{ __('admin.admin_badge') }}</span>
                        @endif
                    </td>
                    <td>{{ $user->name ?? __('admin.unnamed') }}</td>
                    <td class="whitespace-nowrap">@digits($user->created_at?->timezone($tz)->format('Y-m-d') ?? '')</td>
                    <td>@digits($user->memorials_count)</td>
                    <td class="text-right">
                        @unless ($user->is(auth()->user()))
                            <form method="POST" action="{{ route('admin.users.destroy', $user) }}" onsubmit="return confirm({{ Js::from(__('admin.delete_confirm')) }})">
                                @csrf
                                @method('DELETE')
                                <button type="submit" aria-label="{{ __('admin.delete_label', ['phone' => $phone]) }}"
                                    class="inline-flex min-h-11 cursor-pointer items-center rounded-button border border-line px-3.5 text-meta text-gold hover:border-gold">{{ __('admin.delete') }}</button>
                            </form>
                        @endunless
                    </td>
                </tr>
            @endforeach
        </tbody>
    </x-admin.table>

    <x-admin.pager :paginator="$users" />
</x-admin.shell>
