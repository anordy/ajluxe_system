@php
    $steps = [
        'Proforma'          => (bool) $pf,
        'Approved'          => $pf ? in_array($pf->status, ['approved', 'invoiced'], true) : true,
        'Tax invoice'       => (bool) $inv,
        'Signed note'       => $files->where('kind', 'signed_note')->isNotEmpty(),
        'EFD receipt'       => $files->where('kind', 'efd')->isNotEmpty(),
        'Paid'              => $inv && $inv->status === 'paid',
    ];
    $editable = fn ($d) => $d && ! in_array($d->status, ['cancelled', 'invoiced', 'paid'], true) && ! ((float) $d->paid_amount > 0);
@endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="{{ route('insurance.index') }}" wire:navigate class="text-sm text-ink-500 hover:text-ink-900">← Insurance invoices</a>
            <h1 class="mt-1 flex flex-wrap items-center gap-2 text-xl font-extrabold">
                <span class="rounded border border-ink-900 bg-amber-100 px-2 font-mono text-base">{{ $root->vehicle_reg }}</span>
                {{ $root->insurer_name }}
            </h1>
            <p class="text-sm text-ink-500">{{ $root->vehicle }}@if ($root->insured_name) · insured {{ $root->insured_name }}@endif @if ($root->claim_no) · claim {{ $root->claim_no }}@endif</p>
        </div>
    </div>

    {{-- progress --}}
    <ol class="grid grid-cols-3 gap-2 sm:grid-cols-6">
        @foreach ($steps as $label => $done)
            <li class="rounded-lg px-3 py-2 text-center text-xs font-semibold {{ $done ? 'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-200' : 'bg-ink-50 text-ink-400' }}">
                {{ $done ? '✓' : '○' }} {{ $label }}</li>
        @endforeach
    </ol>

    <div class="grid gap-5 lg:grid-cols-[1fr_380px]">
        <div class="space-y-5">
            {{-- 1. proforma --}}
            @if ($pf)
                <div class="card">
                    <div class="card-header flex flex-wrap items-center justify-between gap-2">
                        <h2 class="card-title">1 · Proforma invoice</h2>
                        <span class="{{ \App\Models\InsuranceDocument::BADGES[$pf->status] ?? 'badge-gray' }}">{{ \App\Models\InsuranceDocument::STATUSES[$pf->status] ?? $pf->status }}</span>
                    </div>
                    <div class="card-body flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <p class="font-mono font-semibold">{{ $pf->number }}</p>
                            <p class="text-sm text-ink-500">{{ $pf->date->format('d M Y') }} · {{ $pf->items->count() }} lines · <b class="text-ink-900">{{ money($pf->grand_total) }}</b></p>
                            @if ($seeCost && (float) $pf->cost_total > 0)<p class="text-xs text-ink-400">Expected profit {{ money($pf->profit()) }} (only the tax invoice counts)</p>@endif
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <a href="{{ route('print.insurance', $pf) }}" target="_blank" class="btn-light btn-sm"><x-icon name="printer" class="h-4 w-4" /> Print</a>
                            @if ($editable($pf)) <a href="{{ route('insurance.edit', $pf) }}" wire:navigate class="btn-light btn-sm"><x-icon name="pencil" class="h-4 w-4" /> Edit</a> @endif
                            @if (in_array($pf->status, ['draft', 'rejected'], true)) <button type="button" class="btn-light btn-sm" wire:click="setStatus('sent')">Mark sent</button> @endif
                            @if (in_array($pf->status, ['draft', 'sent', 'rejected'], true)) <button type="button" class="btn-light btn-sm" wire:click="setStatus('approved')">Insurer approved</button> @endif
                            @if ($pf->status === 'sent') <button type="button" class="btn-light btn-sm" wire:click="setStatus('rejected')">Rejected</button> @endif
                        </div>
                    </div>
                </div>
            @endif

            {{-- 2. tax invoice --}}
            <div class="card">
                <div class="card-header flex flex-wrap items-center justify-between gap-2">
                    <h2 class="card-title">{{ $pf ? '2' : '1' }} · Tax invoice</h2>
                    @if ($inv)<span class="{{ \App\Models\InsuranceDocument::BADGES[$inv->status] ?? 'badge-gray' }}">{{ \App\Models\InsuranceDocument::STATUSES[$inv->status] ?? $inv->status }}</span>@endif
                </div>
                <div class="card-body">
                    @if ($inv)
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <p class="font-mono font-semibold">{{ $inv->number }}</p>
                                <p class="text-sm text-ink-500">{{ $inv->date->format('d M Y') }} · {{ $inv->items->count() }} lines · <b class="text-ink-900">{{ money($inv->grand_total) }}</b>
                                    @if ($pf && abs((float) $inv->grand_total - (float) $pf->grand_total) > 0.009)
                                        <span class="text-xs">({{ (float) $inv->grand_total > (float) $pf->grand_total ? '+' : '−' }}{{ money(abs((float) $inv->grand_total - (float) $pf->grand_total)) }} from the proforma)</span>
                                    @endif</p>
                                @if ($seeCost)
                                    <p class="text-sm font-semibold {{ $inv->profit() < 0 ? 'text-brand-600' : 'text-emerald-700' }}">Profit {{ money($inv->profit()) }}@if ((float) $inv->cost_total <= 0) <span class="font-normal text-ink-400">(add your costs on the tax invoice)</span>@endif</p>
                                @endif
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <a href="{{ route('print.insurance', $inv) }}" target="_blank" class="btn-dark btn-sm"><x-icon name="printer" class="h-4 w-4" /> Print</a>
                                @if ($editable($inv)) <a href="{{ route('insurance.edit', $inv) }}" wire:navigate class="btn-light btn-sm"><x-icon name="pencil" class="h-4 w-4" /> Edit</a> @endif
                            </div>
                        </div>

                        {{-- payment --}}
                        <div class="mt-4 rounded-lg bg-ink-50 p-3 text-sm">
                            <div class="flex flex-wrap justify-between gap-2">
                                <span>Paid <b>{{ money($inv->paid_amount) }}</b> of {{ money($inv->grand_total) }}@if ($inv->paid_on) · last on {{ $inv->paid_on->format('d M Y') }}@endif</span>
                                @if ($inv->balance() > 0 && $inv->status !== 'cancelled')<span class="font-semibold text-brand-600">Owes {{ money($inv->balance()) }}</span>@endif
                            </div>
                            @if ($inv->payment_ref)<p class="mt-1 text-xs text-ink-500">{{ $inv->payment_ref }}</p>@endif
                            @if (in_array($inv->status, ['unpaid', 'part_paid'], true))
                                <form wire:submit="savePay" class="mt-3 flex flex-wrap items-end gap-2">
                                    <div><label class="label" for="pa">Amount received</label><input id="pa" type="number" step="1" class="input w-36" wire:model="payAmount" placeholder="{{ (int) $inv->balance() }}">@error('payAmount')<p class="error">{{ $message }}</p>@enderror</div>
                                    <div><label class="label" for="pd">Date</label><input id="pd" type="date" class="input" wire:model="payDate">@error('payDate')<p class="error">{{ $message }}</p>@enderror</div>
                                    <div class="grow"><label class="label" for="pr">Bank / cheque reference</label><input id="pr" class="input" wire:model="payRef"></div>
                                    <button class="btn-primary">Record payment</button>
                                </form>
                            @endif
                        </div>
                    @elseif ($pf && $pf->status !== 'cancelled')
                        <p class="text-sm text-ink-600">When the insurer approves, make the tax invoice from this proforma. Everything is copied (insurer, car, lines and your costs); change the amounts the insurer agreed, then save.</p>
                        <a href="{{ route('insurance.create', ['from' => $pf->id]) }}" wire:navigate class="btn-primary mt-3">Make tax invoice from {{ $pf->number }}</a>
                        @if ($pf->status !== 'approved')<p class="hint mt-2">The proforma is not marked approved yet.</p>@endif
                    @else
                        <p class="text-sm text-ink-400">This proforma was cancelled.</p>
                    @endif
                </div>
            </div>

            {{-- 3. satisfaction note + files --}}
            <div class="card">
                <div class="card-header"><h2 class="card-title">{{ $pf ? '3' : '2' }} · Satisfaction note, EFD receipt &amp; files</h2></div>
                <div class="card-body space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-dashed border-ink-200 p-3">
                        <p class="text-sm">Print the <b>Repairs satisfaction note</b> for the owner to sign when collecting the car, then upload the signed copy below.</p>
                        <a href="{{ route('print.insurance-note', $inv ?? $root) }}" target="_blank" class="btn-light btn-sm"><x-icon name="printer" class="h-4 w-4" /> Print blank note</a>
                    </div>

                    <form wire:submit="saveUpload" class="grid gap-3 sm:grid-cols-[13rem_1fr_auto] sm:items-end">
                        <div><label class="label" for="uk">What is it?</label>
                            <select id="uk" class="input" wire:model="uploadKind">@foreach (\App\Models\InsuranceAttachment::KINDS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                        <div><label class="label" for="uf">File (PDF or photo, up to 10 MB)</label>
                            <input id="uf" type="file" class="input py-1.5" wire:model="upload" accept=".pdf,image/*">
                            <div wire:loading wire:target="upload" class="hint">Uploading…</div>
                            @error('upload')<p class="error">{{ $message }}</p>@enderror</div>
                        <button class="btn-primary" wire:loading.attr="disabled" wire:target="upload,saveUpload">Upload</button>
                    </form>

                    <ul class="divide-y divide-ink-100 rounded-lg border border-ink-100">
                        @forelse ($files as $f)
                            <li class="flex items-center justify-between gap-3 px-3 py-2.5" wire:key="f{{ $f->id }}">
                                <a href="{{ route('insurance.file', $f) }}" target="_blank" class="min-w-0">
                                    <span class="block text-sm font-semibold text-ink-900">{{ $f->label() }}</span>
                                    <span class="block truncate text-xs text-ink-400">{{ $f->original_name }} · {{ number_format($f->size / 1024) }} KB · {{ $f->created_at->format('d M Y, H:i') }}@if ($f->uploader) · {{ $f->uploader->name }}@endif</span>
                                </a>
                                <span class="flex shrink-0 gap-1">
                                    <a href="{{ route('insurance.file', $f) }}" target="_blank" class="btn-icon" title="Open" aria-label="Open {{ $f->label() }}"><x-icon name="eye" class="h-4 w-4" /></a>
                                    @if ($canDelete || $f->uploaded_by === auth()->id())
                                        <button type="button" class="btn-icon text-brand-600" wire:click="deleteAttachment({{ $f->id }})" wire:confirm="Remove {{ $f->label() }} ({{ $f->original_name }})?" title="Remove" aria-label="Remove {{ $f->label() }}"><x-icon name="trash" class="h-4 w-4" /></button>
                                    @endif
                                </span>
                            </li>
                        @empty
                            <li class="px-3 py-4 text-center text-sm text-ink-400">No files yet. Upload the EFD receipt and the signed satisfaction note.</li>
                        @endforelse
                    </ul>
                </div>
            </div>
        </div>

        {{-- 4. send --}}
        <div class="space-y-5">
            <div class="card lg:sticky lg:top-4">
                <div class="card-header"><h2 class="card-title">Send to {{ $root->insurer_name }}</h2></div>
                <div class="card-body space-y-3">
                    <form wire:submit="saveContact" class="space-y-2 rounded-lg bg-ink-50 p-3">
                        <p class="label">Contact person</p>
                        <input class="input" wire:model.live.debounce.500ms="contactName" placeholder="Name" aria-label="Contact name">
                        <div class="grid grid-cols-2 gap-2">
                            <input type="tel" class="input" wire:model.live.debounce.500ms="contactPhone" placeholder="Phone / WhatsApp" aria-label="Contact phone">
                            <input type="email" class="input" wire:model.live.debounce.500ms="contactEmail" placeholder="Email" aria-label="Contact email">
                        </div>
                        @error('contactEmail')<p class="error">{{ $message }}</p>@enderror
                        <button class="btn-light btn-sm">Save contact</button>
                    </form>
                    <fieldset class="space-y-1.5 text-sm">
                        <legend class="label">Include</legend>
                        <label class="flex items-center gap-2"><input type="checkbox" class="rounded border-ink-300 text-brand-600" wire:model.live="send.invoice"> {{ $inv ? 'Tax invoice '.$inv->number : 'Proforma '.$root->number }}</label>
                        @foreach (['signed_note', 'efd', 'approval', 'other'] as $k)
                            @php $n = $files->where('kind', $k)->count(); @endphp
                            <label class="flex items-center gap-2 {{ $n ? '' : 'text-ink-300' }}">@if ($n)<input type="checkbox" class="rounded border-ink-300 text-brand-600" wire:model.live="send.{{ $k }}">@else<input type="checkbox" class="rounded border-ink-200" disabled>@endif
                                {{ \App\Models\InsuranceAttachment::KINDS[$k] }}@if (! $n) <span class="text-xs">(not uploaded)</span>@elseif ($n > 1) <span class="text-xs">({{ $n }} files)</span>@endif</label>
                        @endforeach
                        <label class="flex items-center gap-2"><input type="checkbox" class="rounded border-ink-300 text-brand-600" wire:model.live="send.note"> Blank satisfaction note</label>
                    </fieldset>

                    <textarea readonly rows="9" class="input font-mono text-xs leading-relaxed" aria-label="Message">{{ $message }}</textarea>
                    <div x-data="{ busy: false, note: '' }" class="space-y-2">
                        @php $payload = ['items' => array_map(fn ($i) => ['kind' => $i[1], 'url' => $i[2], 'name' => $i[3]], $items), 'text' => $message, 'title' => $root->vehicle_reg, 'waUrl' => $waUrl, 'mailUrl' => $mailUrl]; @endphp
                        <div class="grid grid-cols-2 gap-2">
                            @foreach (['whatsapp' => ['WhatsApp', 'btn-primary'], 'email' => ['Email', 'btn-dark']] as $via => [$label, $cls])
                                <button type="button" class="{{ $cls }} justify-center" @disabled(! $items) x-bind:disabled="busy"
                                        x-on:click="busy = true; note = 'Preparing the PDF files…';
                                            window.ajClaimShare(Object.assign(@js($payload), { via: '{{ $via }}' }))
                                                .then(r => note = r === 'downloaded' ? 'The files were downloaded. Attach them to the {{ $via === 'email' ? 'email' : 'WhatsApp chat' }} that opened.' : (r === 'shared' ? 'Sent to the share menu.' : ''))
                                                .catch(e => note = 'Could not prepare the files: ' + e.message)
                                                .finally(() => busy = false)">{{ $label }}</button>
                            @endforeach
                        </div>
                        <button type="button" class="btn-light btn-sm w-full justify-center" @disabled(! $items) x-bind:disabled="busy"
                                x-on:click="busy = true; note = 'Preparing the PDF files…'; window.ajClaimShare(Object.assign(@js($payload), { via: 'download' })).then(() => note = 'Downloaded.').catch(e => note = e.message).finally(() => busy = false)">Download the files (PDF)</button>
                        <p class="hint" x-show="note" x-text="note"></p>
                        <p class="hint">The documents are sent as PDF files, with no links. On a phone the share menu opens (choose WhatsApp or Mail); on a computer the files download and WhatsApp / your mail app opens so you can attach them.</p>
                    </div>
                    @if (trim($contactPhone) === '' || trim($contactEmail) === '')
                        <p class="hint">@if (trim($contactPhone) === '') No phone: WhatsApp will ask who to send to. @endif @if (trim($contactEmail) === '') No email: your mail app opens without an address. @endif</p>
                    @endif
                </div>
            </div>

            <div class="card">
                <div class="card-header"><h2 class="card-title">History</h2></div>
                <ul class="card-body space-y-2 text-sm">
                    @if ($pf)<li><b>{{ $pf->number }}</b> proforma · {{ $pf->date->format('d M Y') }}@if ($pf->creator) · {{ $pf->creator->name }}@endif</li>@endif
                    @if ($inv)<li><b>{{ $inv->number }}</b> tax invoice · {{ $inv->date->format('d M Y') }}@if ($inv->creator) · {{ $inv->creator->name }}@endif</li>@endif
                    @foreach ($files->sortBy('id') as $f)<li>{{ $f->label() }} uploaded · {{ $f->created_at->format('d M Y') }}</li>@endforeach
                    @if ($inv && $inv->paid_on)<li>Payment received · {{ $inv->paid_on->format('d M Y') }}</li>@endif
                </ul>
            </div>
        </div>
    </div>
</div>
