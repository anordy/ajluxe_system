<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-ink-500">Proforma invoices sent to insurance companies for approval, and the tax invoices made after approval.</p>
        <div class="flex gap-2">
            <a href="{{ route('insurance.create') }}" wire:navigate class="btn-primary"><x-icon name="plus" class="h-4 w-4" /> New proforma</a>
            <a href="{{ route('insurance.create', ['type' => 'invoice']) }}" wire:navigate class="btn-light">New tax invoice</a>
        </div>
    </div>

    @if ($saved)
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-emerald-50 px-5 py-3 text-sm text-emerald-900 ring-1 ring-emerald-200">
            <span><b>{{ $saved->number }}</b> is saved: {{ $saved->insurer_name }} · {{ $saved->vehicle_reg }} · {{ money($saved->grand_total) }}</span>
            <span class="flex gap-2">
                <a href="{{ route('print.insurance', $saved) }}" target="_blank" class="btn-dark btn-sm"><x-icon name="printer" class="h-4 w-4" /> Print / PDF</a>
                <a href="{{ route('print.insurance-note', $saved) }}" target="_blank" class="btn-light btn-sm">Satisfaction note</a>
                <button type="button" class="btn-light btn-sm" wire:click="$set('justSaved', null)">Close</button>
            </span>
        </div>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="card p-5"><p class="text-sm text-ink-500">Proformas waiting for approval</p><p class="mt-1 text-2xl font-extrabold">{{ $stats['waiting'] }}</p></div>
        <div class="card p-5"><p class="text-sm text-ink-500">Approved, tax invoice not made</p><p class="mt-1 text-2xl font-extrabold {{ $stats['approved'] ? 'text-emerald-700' : '' }}">{{ $stats['approved'] }}</p></div>
        <div class="card p-5"><p class="text-sm text-ink-500">Insurers still owe</p><p class="mt-1 text-2xl font-extrabold {{ $stats['unpaid'] > 0 ? 'text-brand-600' : '' }}">{{ money($stats['unpaid']) }}</p></div>
        <div class="card p-5"><p class="text-sm text-ink-500">Invoiced this month</p><p class="mt-1 text-2xl font-extrabold">{{ money($stats['month']) }}</p></div>
    </div>

    <div class="flex flex-wrap items-center gap-3">
        <div class="flex gap-1 rounded-lg bg-ink-100 p-1 text-sm font-semibold" role="tablist">
            @foreach (['proforma' => 'Proforma invoices', 'invoice' => 'Tax invoices', 'all' => 'All'] as $k => $label)
                <button type="button" wire:click="$set('tab', '{{ $k }}')" role="tab" aria-selected="{{ $tab === $k ? 'true' : 'false' }}"
                        class="rounded-md px-3 py-1.5 {{ $tab === $k ? 'bg-white text-ink-900 shadow-sm' : 'text-ink-500 hover:text-ink-900' }}">{{ $label }}</button>
            @endforeach
        </div>
        <div class="relative w-full sm:max-w-sm">
            <x-icon name="search" class="pointer-events-none absolute left-3 top-2.5 h-4 w-4 text-ink-300" />
            <input type="search" wire:model.live.debounce.300ms="search" class="input pl-9" placeholder="Number, plate, insurer, claim no…">
        </div>
    </div>

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Number</th><th>Date</th><th>Insurer</th><th>Vehicle</th><th class="text-right">Amount</th>@if ($seeCost)<th class="text-right">Profit</th>@endif<th>Status</th><th class="text-right"></th></tr></thead>
                <tbody>
                @forelse ($rows as $d)
                    <tr wire:key="ins{{ $d->id }}">
                        <td class="whitespace-nowrap">
                            <a href="{{ route('insurance.show', $d) }}" wire:navigate class="font-mono font-semibold text-ink-900 hover:text-brand-600 hover:underline">{{ $d->number }}</a>
                            <div class="text-xs text-ink-400">{{ $d->isProforma() ? 'Proforma' : 'Tax invoice' }}
                                @if ($d->proforma) · from {{ $d->proforma->number }} @endif
                                @if ($d->taxInvoice) · {{ $d->taxInvoice->number }} @endif</div>
                        </td>
                        <td class="whitespace-nowrap">{{ $d->date->format('d M Y') }}</td>
                        <td><div class="font-medium">{{ $d->insurer_name }}</div>@if ($d->claim_no)<div class="text-xs text-ink-400">Claim {{ $d->claim_no }}</div>@endif</td>
                        <td class="whitespace-nowrap"><span class="rounded border border-ink-900 bg-amber-100 px-1.5 font-mono text-xs font-bold">{{ $d->vehicle_reg }}</span>
                            <div class="text-xs text-ink-400">{{ $d->vehicle }}@if ($d->insured_name) · {{ $d->insured_name }}@endif</div></td>
                        <td class="whitespace-nowrap text-right font-semibold">{{ money($d->grand_total) }}
                            @if (! $d->isProforma() && (float) $d->paid_amount > 0 && $d->balance() > 0)<div class="text-xs font-normal text-brand-600">owes {{ money($d->balance()) }}</div>@endif</td>
                        @if ($seeCost)<td class="whitespace-nowrap text-right">@if ((float) $d->cost_total > 0 && $d->isProforma())<span class="text-ink-400" title="Only the tax invoice's profit counts">{{ money($d->profit()) }}</span><div class="text-xs text-ink-400">expected</div>@elseif ((float) $d->cost_total > 0)<span class="font-semibold {{ $d->profit() < 0 ? 'text-brand-600' : 'text-emerald-700' }}">{{ money($d->profit()) }}</span><div class="text-xs text-ink-400">cost {{ money($d->cost_total) }}</div>@else<span class="text-ink-300">—</span>@endif</td>@endif
                        <td class="whitespace-nowrap"><span class="{{ \App\Models\InsuranceDocument::BADGES[$d->status] ?? 'badge-gray' }}">{{ \App\Models\InsuranceDocument::STATUSES[$d->status] ?? $d->status }}</span>
                            @if ($d->status === 'paid' && $d->paid_on)<div class="text-xs text-ink-400">{{ $d->paid_on->format('d M Y') }}</div>@endif</td>
                        <td class="whitespace-nowrap text-right">
                            <div class="flex items-center justify-end gap-1">
                                <a href="{{ route('insurance.show', $d) }}" wire:navigate class="btn-light btn-sm">Open claim</a>
                                <a href="{{ route('print.insurance', $d) }}" target="_blank" class="btn-icon" title="Print / PDF" aria-label="Print {{ $d->number }}"><x-icon name="printer" class="h-4 w-4" /></a>
                                <a href="{{ route('print.insurance-note', $d) }}" target="_blank" class="btn-icon" title="Repairs satisfaction note" aria-label="Satisfaction note for {{ $d->number }}"><x-icon name="check" class="h-4 w-4" /></a>
                                @if (! in_array($d->status, ['cancelled', 'invoiced', 'paid'], true))
                                    <a href="{{ route('insurance.edit', $d) }}" wire:navigate class="btn-icon" title="Edit" aria-label="Edit {{ $d->number }}"><x-icon name="pencil" class="h-4 w-4" /></a>
                                @endif
                                @if ($d->isProforma() && in_array($d->status, ['draft', 'sent', 'approved'], true))
                                    @if ($d->status === 'draft') <button type="button" class="btn-light btn-sm" wire:click="setStatus({{ $d->id }}, 'sent')">Sent</button> @endif
                                    @if ($d->status !== 'approved') <button type="button" class="btn-light btn-sm" wire:click="setStatus({{ $d->id }}, 'approved')">Approved</button> @endif
                                    <a href="{{ route('insurance.create', ['from' => $d->id]) }}" wire:navigate class="btn-primary btn-sm">Make tax invoice</a>
                                @endif
                                @if (! $d->isProforma() && in_array($d->status, ['unpaid', 'part_paid'], true))
                                    <button type="button" class="btn-primary btn-sm" wire:click="startPay({{ $d->id }})">Paid</button>
                                @endif
                                @if (! in_array($d->status, ['cancelled', 'invoiced', 'paid', 'part_paid'], true))
                                    <button type="button" class="btn-icon text-brand-600" wire:click="cancel({{ $d->id }})" wire:confirm="Cancel {{ $d->number }}? It stays in the list as cancelled." title="Cancel" aria-label="Cancel {{ $d->number }}"><x-icon name="x" class="h-4 w-4" /></button>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @if ($payingId === $d->id)
                        <tr wire:key="pay{{ $d->id }}"><td colspan="{{ $seeCost ? 8 : 7 }}" class="bg-emerald-50/60">
                            <form wire:submit="savePay" class="flex flex-wrap items-end gap-3">
                                <div><label class="label">Amount received</label><input type="number" step="1" class="input w-40" wire:model="payAmount">@error('payAmount')<p class="error">{{ $message }}</p>@enderror</div>
                                <div><label class="label">Date</label><input type="date" class="input" wire:model="payDate">@error('payDate')<p class="error">{{ $message }}</p>@enderror</div>
                                <div class="grow"><label class="label">Bank / cheque reference</label><input type="text" class="input" wire:model="payRef" placeholder="e.g. CRDB transfer 2241…"></div>
                                <button class="btn-primary">Save payment</button>
                                <button type="button" class="btn-light" wire:click="$set('payingId', null)">Cancel</button>
                            </form>
                        </td></tr>
                    @endif
                @empty
                    <tr><td colspan="{{ $seeCost ? 8 : 7 }}" class="py-12 text-center text-ink-400">Nothing here yet. Click <b>New proforma</b> to write your first one.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3">{{ $rows->links() }}</div>
    </div>
</div>
