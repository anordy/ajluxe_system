@php
    $counter = $inv->isCounter();
    $channel = $inv->jobCard ? 'Garage job' : ($order ? 'Website order' : ($inv->soldViaLabel() ? $inv->soldViaLabel().' order' : 'Shop counter (POS)'));
    $cancelled = $inv->status === \App\Models\Invoice::CANCELLED;
    $c = $inv->customer;
@endphp
<div class="space-y-6">
    {{-- header --}}
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <a href="{{ route('invoices.index', $counter ? ['kind' => 'counter'] : ['kind' => 'garage']) }}" wire:navigate class="text-sm font-semibold text-ink-500 hover:text-ink-900">← {{ $counter ? 'All spare parts sales' : 'All garage invoices' }}</a>
            <div class="mt-2 flex flex-wrap items-center gap-3">
                <h2 class="font-mono text-2xl font-extrabold text-ink-900">{{ $inv->number }}</h2>
                <span class="{{ \App\Models\Invoice::STATUS_BADGES[$inv->status] ?? 'badge-gray' }}">{{ \App\Models\Invoice::STATUS_LABELS[$inv->status] ?? ucfirst((string) $inv->status) }}</span>
                <span class="{{ $inv->sold_via === 'whatsapp' ? 'badge-green' : 'badge-gray' }}">{{ $channel }}</span>
            </div>
            <p class="mt-1 text-sm text-ink-500">{{ $inv->date?->format('l, d M Y') }} · sold by {{ $inv->creator?->name ?? '—' }} · @if ($inv->created_at) recorded {{ $inv->created_at->format('d M Y, H:i') }} @endif</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($canPay && ((float) $inv->balance > 0 || $inv->job_card_id) && ! $cancelled)
                <button class="btn-primary btn-sm" wire:click="$dispatch('open-payment-form', { invoiceId: {{ $inv->id }} })"><x-icon name="money" class="h-4 w-4" /> Record payment</button>
            @endif
            @if ($counter) <a href="{{ route('print.thermal', $inv) }}" target="_blank" class="btn-dark btn-sm"><x-icon name="printer" class="h-4 w-4" /> Receipt (80mm)</a> @endif
            <a href="{{ route('print.invoice', $inv) }}" target="_blank" class="btn-light btn-sm"><x-icon name="printer" class="h-4 w-4" /> A4 invoice</a>
            @if ($canEdit && ! $editing)
                <button type="button" class="btn-light btn-sm" wire:click="startEdit"><x-icon name="pencil" class="h-4 w-4" /> Edit items</button>
            @endif
            @if ($canReturn && ! $cancelled)
                <a href="{{ route('returns.index', ['invoice' => $inv->number]) }}" wire:navigate class="btn-light btn-sm"><x-icon name="return" class="h-4 w-4" /> Return items</a>
            @endif
        </div>
    </div>

    @if ($cancelled)
        <div class="rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800"><b>This sale was cancelled.</b> @if ($inv->void_reason) Reason: {{ $inv->void_reason }} @endif</div>
    @endif

    <div class="grid gap-6 xl:grid-cols-3">
        {{-- edit items --}}
        @if ($editing)
        <form wire:submit="saveEdit" class="card overflow-hidden xl:col-span-2 ring-2 ring-brand-500/30">
            <div class="card-header"><h3 class="card-title">Edit items</h3><span class="text-sm text-ink-500">Change quantities or prices, remove a line or add a part</span></div>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>Item</th><th class="w-28 text-right">Qty</th><th class="w-36 text-right">Price</th><th class="text-right">Amount</th><th class="w-10"></th></tr></thead>
                    <tbody>
                    @foreach ($lines as $i => $l)
                        <tr wire:key="ed{{ $l['key'] }}">
                            <td>
                                <div class="font-medium text-ink-900">{{ $l['name'] }} @if (! $l['item_id']) <span class="badge-green ml-1">New</span> @endif</div>
                                <div class="font-mono text-xs text-ink-400">{{ $l['sku'] }}</div>
                            </td>
                            <td><input type="number" step="0.01" min="0.01" class="input text-right" wire:model.live.debounce.400ms="lines.{{ $i }}.qty" aria-label="Quantity of {{ $l['name'] }}"></td>
                            <td><input type="number" step="1" min="0" class="input text-right" wire:model.live.debounce.400ms="lines.{{ $i }}.rate" aria-label="Price of {{ $l['name'] }}"></td>
                            <td class="whitespace-nowrap text-right font-semibold">{{ amount(max(0, (float) $l['qty']) * max(0, (float) $l['rate'])) }}</td>
                            <td><button type="button" class="btn-icon text-brand-600" wire:click="removeLine({{ $i }})" title="Remove this line" aria-label="Remove {{ $l['name'] }}"><x-icon name="trash" class="h-4 w-4" /></button></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @error('lines.*.qty') <p class="error px-5">{{ $message }}</p> @enderror
            @error('lines.*.rate') <p class="error px-5">{{ $message }}</p> @enderror

            {{-- add a part --}}
            <div class="border-t border-ink-100 p-5">
                <label class="label" for="addpart">Add a part</label>
                <input id="addpart" type="search" class="input" wire:model.live.debounce.300ms="partSearch" placeholder="Name, SKU or part number" autocomplete="off">
                @if ($results->isNotEmpty())
                    <ul class="mt-2 max-h-72 divide-y divide-ink-100 overflow-y-auto rounded-xl border border-ink-200 bg-white">
                        @foreach ($results as $p)
                            <li><button type="button" class="flex w-full items-center justify-between gap-3 px-4 py-2.5 text-left text-sm hover:bg-ink-50" wire:click="addPart({{ $p->id }})">
                                <span><span class="font-semibold text-ink-900">{{ $p->name }}</span> <span class="font-mono text-xs text-ink-400">{{ $p->sku }}@if ($p->oem_no) · {{ $p->oem_no }}@endif</span></span>
                                <span class="whitespace-nowrap text-right"><span class="font-semibold">{{ amount($p->selling_price) }}</span> <span class="block text-xs {{ (float) $p->stock_qty > 0 || $p->sourced ? 'text-ink-400' : 'text-brand-600' }}">{{ $p->sourced && (float) $p->stock_qty <= 0 ? 'From supplier' : rtrim(rtrim(number_format((float) $p->stock_qty, 2), '0'), '.').' in stock' }}</span></span>
                            </button></li>
                        @endforeach
                    </ul>
                @elseif (mb_strlen(trim($partSearch)) >= 2)
                    <p class="mt-2 text-sm text-ink-400">No part found.</p>
                @endif
            </div>

            <div class="grid gap-5 border-t border-ink-100 p-5 sm:grid-cols-2">
                <div class="space-y-4">
                    <div>
                        <label class="label" for="ediscount">Discount (TZS)</label>
                        <input id="ediscount" type="number" step="1" min="0" class="input" wire:model.live.debounce.400ms="editDiscount">
                        @error('editDiscount') <p class="error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="label" for="ereason">Why is the sale being changed? *</label>
                        <input id="ereason" type="text" class="input" wire:model="editReason" maxlength="200" placeholder="e.g. wrong price entered, customer took 2 not 1">
                        @error('editReason') <p class="error">{{ $message }}</p> @enderror
                    </div>
                    @if ($totals['refund'] > 0 || $totals['collect'] > 0)
                        <div>
                            <label class="label" for="emode">{{ $totals['refund'] > 0 ? 'Refund the difference by' : 'Collect the extra by' }}</label>
                            <select id="emode" class="input" wire:model="editMode">
                                @foreach ($modes as $m) <option value="{{ $m }}">{{ $m }}</option> @endforeach
                            </select>
                        </div>
                    @endif
                </div>
                <dl class="space-y-1.5 text-sm">
                    <div class="flex justify-between"><dt class="text-ink-500">Subtotal</dt><dd>{{ money($totals['subtotal']) }}</dd></div>
                    <div class="flex justify-between border-t border-ink-100 pt-2 text-base font-extrabold"><dt>New total</dt><dd>{{ money($totals['total']) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-ink-500">Was</dt><dd>{{ money($inv->grand_total) }} @if ($totals['diff'] != 0)<span class="ml-1 font-semibold {{ $totals['diff'] > 0 ? 'text-emerald-700' : 'text-brand-600' }}">({{ $totals['diff'] > 0 ? '+' : '−' }}{{ amount(abs($totals['diff'])) }})</span>@endif</dd></div>
                    <div class="flex justify-between"><dt class="text-ink-500">Already paid</dt><dd>{{ money($totals['paid']) }}</dd></div>
                    @if ($totals['refund'] > 0)
                        <div class="rounded-lg bg-amber-50 p-3 text-amber-900">Paid more than the new total: <b>{{ money($totals['refund']) }}</b> will be recorded as a refund. Give it back to the customer.</div>
                    @elseif ($totals['collect'] > 0)
                        <div class="rounded-lg bg-amber-50 p-3 text-amber-900">Walk-in customers can't owe: collect <b>{{ money($totals['collect']) }}</b> now. It is recorded as a payment.</div>
                    @else
                        <div class="flex justify-between font-semibold"><dt class="text-ink-500">New balance</dt><dd class="{{ $totals['total'] - $totals['paid'] > 0 ? 'text-brand-600' : 'text-ink-400' }}">{{ money(max(0, $totals['total'] - $totals['paid'])) }}</dd></div>
                    @endif
                </dl>
            </div>
            @error('lines') <div class="mx-5 mb-4 rounded-lg bg-red-50 p-3 text-sm font-semibold text-red-800">{{ $message }}</div> @enderror
            <div class="flex justify-end gap-2 border-t border-ink-100 bg-ink-50/60 px-5 py-4">
                <button type="button" class="btn-light" wire:click="cancelEdit">Cancel</button>
                <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="saveEdit">Save changes</button>
            </div>
        </form>
        @else
        {{-- what was bought --}}
        <div class="card overflow-hidden xl:col-span-2">
            <div class="card-header"><h3 class="card-title">What was bought</h3><span class="text-sm text-ink-500">{{ $inv->items->count() }} {{ $inv->items->count() === 1 ? 'line' : 'lines' }}</span></div>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>Item</th><th class="text-right">Qty</th><th class="text-right">Price</th><th class="text-right">Amount</th></tr></thead>
                    <tbody>
                    @foreach ($inv->items as $it)
                        <tr wire:key="it{{ $it->id }}">
                            <td>
                                <div class="font-medium text-ink-900">{{ $it->description }}</div>
                                <div class="text-xs text-ink-400">
                                    @if ($it->part) <span class="font-mono">{{ $it->part->sku }}</span>@if ($it->part->oem_no) · {{ $it->part->oem_no }}@endif @if ($it->part->brand) · {{ $it->part->brand }}@endif
                                    @elseif ($it->service_id) Service / labour @endif
                                    @if ($it->part_id && ($returned[$it->part_id] ?? 0) > 0)
                                        <span class="ml-1 font-semibold text-amber-700">· {{ rtrim(rtrim(number_format($returned[$it->part_id], 2), '0'), '.') }} returned</span>
                                    @endif
                                </div>
                            </td>
                            <td class="whitespace-nowrap text-right">{{ rtrim(rtrim(number_format($it->qty, 2), '0'), '.') }} {{ $it->part?->unit }}</td>
                            <td class="whitespace-nowrap text-right">{{ amount($it->rate) }}</td>
                            <td class="whitespace-nowrap text-right font-semibold">{{ amount($it->amount) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <dl class="ml-auto max-w-sm space-y-1.5 border-t border-ink-100 p-5 text-sm">
                <div class="flex justify-between"><dt class="text-ink-500">Subtotal</dt><dd>{{ money($inv->subtotal) }}</dd></div>
                @if ((float) $inv->discount) <div class="flex justify-between"><dt class="text-ink-500">Discount</dt><dd>− {{ money($inv->discount) }}</dd></div> @endif
                @if ((float) $inv->tax_amount) <div class="flex justify-between"><dt class="text-ink-500">Tax</dt><dd>{{ money($inv->tax_amount) }}</dd></div> @endif
                @if ((float) $inv->other_charges) <div class="flex justify-between"><dt class="text-ink-500">Other charges</dt><dd>{{ money($inv->other_charges) }}</dd></div> @endif
                <div class="flex justify-between border-t border-ink-100 pt-2 text-base font-extrabold"><dt>Total</dt><dd>{{ money($inv->grand_total) }}</dd></div>
                @if ((float) $inv->credited) <div class="flex justify-between text-amber-700"><dt>Returned (credit)</dt><dd>− {{ money($inv->credited) }}</dd></div> @endif
                <div class="flex justify-between"><dt class="text-ink-500">Paid</dt><dd class="font-semibold text-emerald-700">{{ money($inv->paid) }}</dd></div>
                @if ((float) $inv->balance < -0.009 && ! $cancelled)
                    <div class="flex justify-between"><dt class="text-ink-500">Overpaid</dt><dd class="font-bold text-amber-700">{{ money(-(float) $inv->balance) }}</dd></div>
                @else
                <div class="flex justify-between"><dt class="text-ink-500">Balance</dt><dd class="font-bold {{ (float) $inv->balance > 0 && ! $cancelled ? 'text-brand-600' : 'text-ink-400' }}">{{ money($inv->balance) }}</dd></div>
                @endif
            </dl>
        </div>
        @endif

        <div class="space-y-6">
            {{-- customer --}}
            <div class="card p-5">
                <h3 class="card-title mb-3">Customer</h3>
                @if ($c)
                    <p class="text-lg font-bold text-ink-900">{{ $c->name }}</p>
                    <dl class="mt-2 space-y-1.5 text-sm">
                        <div class="flex gap-2"><dt class="w-20 shrink-0 text-ink-400">Code</dt><dd class="font-mono">{{ $c->code }}</dd></div>
                        @if ($c->phone) <div class="flex gap-2"><dt class="w-20 shrink-0 text-ink-400">Phone</dt><dd><a href="tel:{{ $c->phone }}" class="hover:underline">{{ $c->phone }}</a>@if ($c->alt_phone) · {{ $c->alt_phone }}@endif</dd></div> @endif
                        @if ($c->email) <div class="flex gap-2"><dt class="w-20 shrink-0 text-ink-400">Email</dt><dd class="break-all">{{ $c->email }}</dd></div> @endif
                        @if ($c->address) <div class="flex gap-2"><dt class="w-20 shrink-0 text-ink-400">Address</dt><dd>{{ $c->address }}</dd></div> @endif
                        @if ($c->tin) <div class="flex gap-2"><dt class="w-20 shrink-0 text-ink-400">TIN</dt><dd>{{ $c->tin }}</dd></div> @endif
                        @php $owes = $c->balance(); @endphp
                        @if ($owes > 0) <div class="flex gap-2"><dt class="w-20 shrink-0 text-ink-400">Owes in all</dt><dd class="font-bold text-brand-600">{{ money($owes) }}</dd></div> @endif
                    </dl>
                    <a href="{{ route('customers.show', $c) }}" wire:navigate class="btn-light btn-sm mt-4 w-full justify-center">Open customer · all purchases</a>
                @else
                    <p class="text-lg font-bold text-ink-900">{{ $inv->walk_in_name ?: 'Walk-in customer' }}</p>
                    <p class="mt-1 text-sm text-ink-500">Not saved as a customer.</p>
                @endif
            </div>

            {{-- where it came from --}}
            @if ($inv->jobCard || $order)
                <div class="card p-5 text-sm">
                    <h3 class="card-title mb-3">{{ $inv->jobCard ? 'Garage job' : 'Website order' }}</h3>
                    @if ($inv->jobCard)
                        <a href="{{ route('job-cards.show', $inv->jobCard) }}" wire:navigate class="font-mono font-bold text-ink-900 hover:text-brand-600">{{ $inv->jobCard->number }}</a>
                        <p class="mt-1 text-ink-500">{{ $inv->jobCard->vehicle?->reg_no }} · {{ trim($inv->jobCard->vehicle?->make.' '.$inv->jobCard->vehicle?->model) }}</p>
                    @else
                        <a href="{{ route('orders.index', ['search' => $order->number]) }}" wire:navigate class="font-mono font-bold text-ink-900 hover:text-brand-600">{{ $order->number }}</a>
                        <p class="mt-1 text-ink-500">{{ \App\Models\Order::FULFILMENT[$order->fulfilment] ?? $order->fulfilment }} · {{ $order->contact_phone }}</p>
                        @if ($order->delivery_address) <p class="mt-1 text-ink-500">{{ $order->delivery_address }}</p> @endif
                    @endif
                </div>
            @endif

            {{-- payments --}}
            <div class="card overflow-hidden">
                <div class="card-header"><h3 class="card-title">Payments</h3></div>
                <ul class="divide-y divide-ink-100 text-sm">
                    @forelse ($inv->payments as $p)
                        @php $undone = (bool) $p->reversal; $canEditPay = $canEditPayments && ! $cancelled && $inv->job_card_id; $canUndo = $canManage && ! $cancelled && ! $undone && (float) $p->amount > 0; @endphp
                        <li class="px-5 py-3" wire:key="pay{{ $p->id }}" x-data="{ undo: false }">
                            <div class="flex items-center gap-3">
                                <div class="min-w-0 flex-1">
                                    <p class="font-semibold {{ (float) $p->amount < 0 ? 'text-brand-600' : ($undone ? 'text-ink-400 line-through' : 'text-ink-900') }}">{{ money($p->amount) }} <span class="font-normal text-ink-500 no-underline">· {{ $p->mode }}</span></p>
                                    <p class="text-xs text-ink-400"><span class="font-mono">{{ $p->number }}</span> · {{ $p->date?->format('d M Y') }}@if ($p->reference) · ref {{ $p->reference }}@endif · {{ $p->creator?->name ?? '—' }}</p>
                                    @if ($undone) <p class="text-xs font-semibold text-amber-700">Undone by {{ $p->reversal->number }}</p> @endif
                                    @if ($p->reverses_id && $p->note) <p class="text-xs text-ink-500">{{ $p->note }}</p> @endif
                                </div>
                                @if ($canEditPay && (float) $p->amount > 0 && ! $p->reverses_id && ! $p->reversal && ($p->invoice?->status ?? '') !== 'cancelled')<button type="button" class="btn-icon" wire:click="startEditPayment({{ $p->id }})" title="Change amount" aria-label="Change amount of {{ $p->number }}"><x-icon name="pencil" class="h-4 w-4" /></button>@endif
                                @if ($canUndo)
                                    <button type="button" class="btn-icon" title="Undo this payment" aria-label="Undo payment {{ $p->number }}" x-on:click="undo = ! undo"><x-icon name="return" class="h-4 w-4" /></button>
                                @endif
                                <a href="{{ route('print.receipt', $p) }}" target="_blank" class="btn-icon" title="Print receipt" aria-label="Print receipt {{ $p->number }}"><x-icon name="printer" class="h-4 w-4" /></a>
                            </div>
                                @if ($canEditPay && $editPaymentId === $p->id)
                                    <form wire:submit="saveEditPayment" class="mt-3 space-y-2 rounded-lg bg-amber-50 p-3">
                                        <p class="text-xs text-amber-900">Change what was actually received. The old amount and the reason are kept on record.</p>
                                        <div><label class="label" for="epa{{ $p->id }}">Amount received</label><input id="epa{{ $p->id }}" type="number" step="any" min="1" class="input" wire:model="editPaymentAmount"></div>
                                        <input type="text" class="input" wire:model="editPaymentReason" placeholder="Why? e.g. only an advance was paid" maxlength="200" aria-label="Reason">
                                        @error('editPaymentAmount') <p class="error">{{ $message }}</p> @enderror
                                        @error('editPaymentReason') <p class="error">{{ $message }}</p> @enderror
                                        <div class="flex justify-end gap-2">
                                            <button type="button" class="btn-light btn-sm" wire:click="$set('editPaymentId', null)">Keep as is</button>
                                            <button type="submit" class="btn-primary btn-sm" wire:loading.attr="disabled" wire:target="saveEditPayment">Save amount</button>
                                        </div>
                                    </form>
                                @endif
                            @if ($canUndo)
                                <form x-show="undo" x-cloak class="mt-3 space-y-2 rounded-lg bg-amber-50 p-3" wire:submit="undoPayment({{ $p->id }})">
                                    <p class="text-xs text-amber-900">Use this when the payment was never actually received. {{ money($p->amount) }} is taken off and the sale goes back to unpaid or part paid. The original entry stays on record.</p>
                                    <input type="text" class="input" wire:model="undoReason" placeholder="Why? e.g. marked paid by mistake" required maxlength="200">
                                    <div class="flex justify-end gap-2">
                                        <button type="button" class="btn-light btn-sm" x-on:click="undo = false">Keep payment</button>
                                        <button type="submit" class="btn-primary btn-sm" wire:loading.attr="disabled" wire:target="undoPayment">Undo payment</button>
                                    </div>
                                </form>
                            @endif
                        </li>
                    @empty
                        <li class="px-5 py-6 text-center text-ink-400">No payment yet.</li>
                    @endforelse
                </ul>
            </div>

            @if ($inv->returns->isNotEmpty())
                <div class="card p-5 text-sm">
                    <h3 class="card-title mb-3">Returns</h3>
                    @foreach ($inv->returns as $r)
                        <p><span class="font-mono font-semibold">{{ $r->number }}</span> · {{ $r->date?->format('d M Y') }} · {{ $r->items->count() }} {{ $r->items->count() === 1 ? 'line' : 'lines' }}</p>
                    @endforeach
                </div>
            @endif

            @if ($inv->notes)
                <div class="card p-5 text-sm"><h3 class="card-title mb-2">Notes</h3><p class="whitespace-pre-line text-ink-600">{{ $inv->notes }}</p></div>
            @endif
        </div>
    </div>

    <livewire:payments.record-form />
</div>
