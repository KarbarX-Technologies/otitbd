<div class="flex flex-col gap-6">
    <p class="max-w-[60ch] leading-[1.7]">{{ __('admin.transfers.intro') }}</p>
    @if ($requests->isEmpty())
        <p class="text-meta text-muted">{{ __('admin.transfers.empty') }}</p>
    @else
        <ul class="flex flex-col gap-3">
            @foreach ($requests as $request)
                @php
                    $member = $request->memorial->members->firstWhere('user_id', $request->to_user_id);
                    $days = (int) $request->created_at->diffInDays(now());
                    $answer = $request->owner_answer;
                @endphp
                <li wire:key="transfer-{{ $request->id }}" class="flex flex-col gap-3 rounded-card border border-line bg-surface p-4">
                    <a href="{{ route('admin.memorials.edit', $request->memorial) }}" class="self-start text-ui font-medium text-sage underline underline-offset-4">{{ $request->memorial->name }}</a>
                    <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-meta">
                        <dt class="text-muted">{{ __('admin.transfers.who') }}</dt>
                        <dd class="text-ink">{{ $member?->label() }} · {{ $member?->relation }}@if ($request->to?->phone) · @digits(\App\Support\Phone::local($request->to->phone))@endif</dd>
                        <dt class="text-muted">{{ __('admin.transfers.why') }}</dt>
                        <dd class="text-ink">{{ __('family.causes.'.$request->cause?->value) }}</dd>
                        <dt class="text-muted">{{ __('admin.transfers.owner') }}</dt>
                        <dd class="text-ink">{{ __('admin.transfers.'.($request->memorial->owner_id === null ? 'no_owner' : ($answer ?? 'silent'))) }}</dd>
                        <dt class="text-muted">{{ __('admin.transfers.waited') }}</dt>
                        <dd class="text-ink">@digits(__('admin.transfers.days', ['days' => $days]))</dd>
                    </dl>
                    <p class="max-w-[70ch] leading-[1.8] break-words">{!! nl2br(e((string) $request->reason), false) !!}</p>
                    @if ($request->memorial->owner_id !== null && $answer === null && $days < \App\Models\MemorialTransfer::OWNER_ANSWER_DAYS)
                        <p class="text-meta text-gold">{{ __('admin.transfers.wait_more') }}</p>
                    @endif
                    <div class="flex flex-wrap items-center gap-x-5 gap-y-2">
                        <button type="button" wire:click="approve({{ $request->id }})" wire:confirm="{{ __('admin.transfers.approve_confirm') }}" class="inline-flex min-h-11 cursor-pointer items-center rounded-button border border-sage-mid px-4 text-ui text-sage hover:bg-sage-tint">{{ __('admin.transfers.approve') }}</button>
                        <button type="button" wire:click="decline({{ $request->id }})" wire:confirm="{{ __('admin.transfers.decline_confirm') }}" class="min-h-11 cursor-pointer text-ui text-muted underline underline-offset-4 hover:text-ink">{{ __('admin.transfers.decline') }}</button>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</div>
