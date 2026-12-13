@php
    use App\Support\Phone;
    use Illuminate\Support\Facades\Lang;

    $tz = config('app.display_timezone');
    $label = fn (string $group, string $key): string => Lang::has("admin.$group.$key") ? __("admin.$group.$key") : $key;
@endphp
<x-admin.shell :title="__('admin.nav.sms_log')">
    <x-admin.table :empty="$messages->isEmpty()">
        <thead>
            <tr>
                <th scope="col">{{ __('admin.col.time') }}</th>
                <th scope="col">{{ __('admin.col.phone') }}</th>
                <th scope="col">{{ __('admin.col.event') }}</th>
                <th scope="col">{{ __('admin.col.status') }}</th>
                <th scope="col">{{ __('admin.col.cost') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($messages as $message)
                <tr>
                    <td class="whitespace-nowrap">@digits($message->created_at?->timezone($tz)->format('Y-m-d H:i') ?? '')</td>
                    <td class="whitespace-nowrap text-ink">@if ($message->phone !== null) @digits(Phone::local($message->phone)) @else <span class="text-muted">{{ __('admin.phone_forgotten') }}</span> @endif</td>
                    <td class="whitespace-nowrap">{{ $label('sms_event', $message->event) }}</td>
                    <td>
                        <span class="whitespace-nowrap">{{ $label('sms_status', $message->status) }}</span>
                        @if ($message->error)
                            <span class="block text-meta text-muted">{{ $message->error }}</span>
                        @endif
                    </td>
                    <td class="whitespace-nowrap">@digits(__('admin.taka', ['amount' => number_format($message->cost_paisa / 100, 2)]))</td>
                </tr>
            @endforeach
        </tbody>
    </x-admin.table>

    <x-admin.pager :paginator="$messages" />
</x-admin.shell>
