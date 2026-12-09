@php
    use App\Support\Phone;

    $tz = config('app.display_timezone');
@endphp
<x-admin.shell :title="__('admin.nav.otp')">
    <p class="text-meta text-muted">{{ __('admin.otp_note') }}</p>

    <x-admin.table :empty="$codes->isEmpty()">
        <thead>
            <tr>
                <th scope="col">{{ __('admin.col.time') }}</th>
                <th scope="col">{{ __('admin.col.phone') }}</th>
                @if ($showCodes)
                    <th scope="col">{{ __('admin.col.code') }}</th>
                @endif
                <th scope="col">{{ __('admin.col.status') }}</th>
                <th scope="col">{{ __('admin.col.attempts') }}</th>
                <th scope="col">{{ __('admin.col.ip') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($codes as $code)
                @php($status = $code->status())
                <tr>
                    <td class="whitespace-nowrap">@digits($code->created_at?->timezone($tz)->format('Y-m-d H:i') ?? '')</td>
                    <td class="whitespace-nowrap text-ink">@digits(Phone::local($code->phone))</td>
                    @if ($showCodes)
                        <td class="tracking-[0.15em] text-ink">{{ $code->readableCode() }}</td>
                    @endif
                    <td @class(['whitespace-nowrap', 'text-sage' => $status === 'waiting', 'text-gold' => $status === 'locked'])>{{ __('admin.otp_status.'.$status) }}</td>
                    <td>@digits($code->attempts)</td>
                    <td lang="en" class="whitespace-nowrap text-muted">{{ $code->ip }}</td>
                </tr>
            @endforeach
        </tbody>
    </x-admin.table>

    <x-admin.pager :paginator="$codes" />
</x-admin.shell>
