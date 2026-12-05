<form wire:submit="save" class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('insurance.index', ['tab' => $type]) }}" wire:navigate class="text-sm font-semibold text-ink-500 hover:text-ink-900">← Insurance invoices</a>
        @if ($from) <span class="badge-blue">Tax invoice for proforma {{ $from->number }}: change anything the insurer did not approve</span> @endif
    </div>

    <div class="grid gap-5 lg:grid-cols-2">
        <div class="card p-5">
            <h3 class="card-title mb-4">Insurance company (M/S)</h3>
            <div class="grid gap-3 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label class="label" for="pick">Choose from customers</label>
                    <select id="pick" class="input" wire:model.live="insurer_customer_id">
                        <option value="">— New insurance company (type below) —</option>
                        @foreach ($insurers as $c) <option value="{{ $c->id }}">{{ $c->name }}</option> @endforeach
                    </select>
                    <p class="hint">Customers of type <b>Insurance</b>. A new company you type is saved to Customers with its TIN and VRN.</p>
                </div>
                <div class="sm:col-span-2">
                    <label class="label" for="ins">Company name *</label>
                    <input id="ins" class="input" wire:model.blur="insurer_name" placeholder="e.g. CRDB Insurance">
                    @error('insurer_name') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-2"><label class="label" for="addr">Address</label><input id="addr" class="input" wire:model="insurer_address" placeholder="P.O Box 268, Dar es Salaam"></div>
                <div><label class="label" for="itin">Insurer TIN</label><input id="itin" class="input" wire:model="insurer_tin"></div>
                <div><label class="label" for="ivrn">Insurer VRN</label><input id="ivrn" class="input" wire:model="insurer_vrn"></div>
                <div class="sm:col-span-2 rounded-lg bg-ink-50 p-3">
                    <p class="label mb-2">Contact person at the insurer <span class="font-normal normal-case text-ink-400">— WhatsApp and email go here</span></p>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <div><label class="label" for="cn">Name</label><input id="cn" class="input" wire:model="contact_name" placeholder="e.g. Mr. Mushi, claims"></div>
                        <div><label class="label" for="cp">Phone / WhatsApp</label><input id="cp" type="tel" class="input" wire:model="contact_phone" placeholder="0754 000 000"></div>
                        <div><label class="label" for="ce">Email</label><input id="ce" type="email" class="input" wire:model="contact_email" placeholder="claims@…">@error('contact_email')<p class="error">{{ $message }}</p>@enderror</div>
                    </div>
                    <p class="hint mt-1">Filled from the last claim with this insurer. Change it when the contact person changes.</p>
                </div>
                <div class="sm:col-span-2"><label class="label" for="dt">Date *</label><input id="dt" type="date" class="input" wire:model="date">@error('date')<p class="error">{{ $message }}</p>@enderror</div>
                <div><label class="label" for="cl">Claim number</label><input id="cl" class="input" wire:model="claim_no"></div>
                <div><label class="label" for="po">Policy number</label><input id="po" class="input" wire:model="policy_no"></div>
            </div>
        </div>

        <div class="card p-5">
            <h3 class="card-title mb-4">Vehicle &amp; insured</h3>
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="label" for="reg">Registration no. *</label>
                    <input id="reg" list="regs" class="input font-mono uppercase" wire:model.blur="vehicle_reg" placeholder="T 426 EJE" autocomplete="off">
                    <datalist id="regs">@foreach ($vehicles as $v) <option value="{{ $v->reg_no }}">{{ trim($v->make.' '.$v->model) }}@if (! $v->hasPlate() && $v->vin) · chassis {{ $v->vin }}@endif @if ($v->customer) · {{ $v->customer->name }}@endif</option> @endforeach</datalist>
                    <p class="hint">No plate yet? Type <b>NO PLATE</b> and fill the chassis number.</p>
                    @error('vehicle_reg') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div><label class="label" for="veh">Make &amp; model</label><input id="veh" class="input" wire:model="vehicle" placeholder="Subaru Forester SJ"></div>
                <div class="sm:col-span-2"><label class="label" for="ch">Chassis / VIN</label><input id="ch" class="input font-mono" wire:model="chassis_no">@error('chassis_no')<p class="error">{{ $message }}</p>@enderror</div>
                <div><label class="label" for="iname">Insured (car owner)</label><input id="iname" class="input" wire:model="insured_name"></div>
                <div><label class="label" for="iph">Owner's phone</label><input id="iph" class="input" wire:model="insured_phone"></div>
            </div>
            <p class="mt-3 text-xs text-ink-400">@if ($insurer_customer_id !== '') The list shows {{ $insurer_name }}'s cars ({{ $vehicles->count() }}). @else Choose the insurance company first to see its cars. @endif A new plate is added under the insurer when you save, and the owner's details fill in from their own record.</p>
        </div>
    </div>

    <div class="card overflow-hidden">
        <div class="card-header"><h3 class="card-title">Particulars</h3><span class="text-sm text-ink-500">Parts, panel beating, paint &amp; materials</span></div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th class="w-10">#</th><th>Particulars</th><th class="w-28 text-right">Qty</th><th class="w-44 text-right">Unit price</th><th class="w-40 text-right">Amount</th>@if ($seeCost)<th class="w-40 bg-amber-50 text-right text-amber-800" title="What you pay for one — never printed">My cost / unit</th>@endif<th class="w-10"></th></tr></thead>
                <tbody>
                @foreach ($lines as $i => $l)
                    <tr wire:key="ln{{ $i }}-{{ count($lines) }}">
                        <td class="text-ink-400">{{ $i + 1 }}</td>
                        <td><input class="input" wire:model.blur="lines.{{ $i }}.description" placeholder="e.g. Front bumper complete" aria-label="Particulars, line {{ $i + 1 }}">
                            @error('lines.'.$i.'.description') <p class="error">{{ $message }}</p> @enderror</td>
                        <td><input type="number" step="0.01" min="0" class="input text-right" wire:model.live.debounce.400ms="lines.{{ $i }}.qty" aria-label="Quantity, line {{ $i + 1 }}"></td>
                        <td><input type="number" step="1" min="0" class="input text-right" wire:model.live.debounce.400ms="lines.{{ $i }}.rate" aria-label="Unit price, line {{ $i + 1 }}">
                            @error('lines.'.$i.'.rate') <p class="error">{{ $message }}</p> @enderror</td>
                        <td class="whitespace-nowrap text-right font-semibold">{{ amount(max(0, (float) $l['qty']) * max(0, (float) $l['rate'])) }}</td>
                        @if ($seeCost)
                            <td class="bg-amber-50/60"><input type="number" step="1" min="0" class="input border-amber-200 text-right" wire:model.live.debounce.400ms="lines.{{ $i }}.cost" placeholder="0" aria-label="My cost per unit, line {{ $i + 1 }}">
                                @error('lines.'.$i.'.cost') <p class="error">{{ $message }}</p> @enderror</td>
                        @endif
                        <td><button type="button" class="btn-icon text-brand-600" wire:click="removeLine({{ $i }})" title="Remove line" aria-label="Remove line {{ $i + 1 }}"><x-icon name="trash" class="h-4 w-4" /></button></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @error('lines') <p class="error px-5">{{ $message }}</p> @enderror
        <div class="flex gap-2 border-t border-ink-100 px-5 py-3">
            <button type="button" class="btn-light btn-sm" wire:click="addLine"><x-icon name="plus" class="h-4 w-4" /> Add line</button>
            <button type="button" class="btn-light btn-sm" wire:click="$toggle('showPaint')"><x-icon name="plus" class="h-4 w-4" /> Add painting (price list)</button>
        </div>
        @if ($showPaint)
            <div class="border-t border-ink-100 bg-ink-50/40 p-5">
                @include('partials.paint-calculator', ['paint' => $this->paintQuote()])
                @error('paint') <p class="error">{{ $message }}</p> @enderror
                <div class="mt-3 flex justify-end gap-2">
                    <button type="button" class="btn-light" wire:click="$set('showPaint', false)">Close</button>
                    <button type="button" class="btn-dark" wire:click="addPaintJob">Add to particulars</button>
                </div>
            </div>
        @endif

        <div class="grid gap-5 border-t border-ink-100 p-5 sm:grid-cols-2">
            <div class="space-y-3">
                <div class="grid grid-cols-2 gap-3">
                    <div><label class="label" for="lab">Labour charge (TZS)</label><input id="lab" type="number" step="1" min="0" class="input" wire:model.live.debounce.400ms="labour_charge"></div>
                    <div><label class="label" for="vat">VAT %</label><input id="vat" type="number" step="0.01" min="0" max="100" class="input" wire:model.live.debounce.400ms="vat_rate"><p class="hint">0 if you don't charge VAT</p></div>
                </div>
                <div><label class="label" for="nt">Notes on the document</label><textarea id="nt" rows="2" class="input" wire:model="notes" placeholder="e.g. Prices valid for 14 days. Excess to be paid by the insured."></textarea></div>
            </div>
            <dl class="space-y-1.5 text-sm">
                <div class="flex justify-between"><dt class="text-ink-500">Total materials</dt><dd>{{ money($totals['materials']) }}</dd></div>
                <div class="flex justify-between"><dt class="text-ink-500">Labour charge</dt><dd>{{ money((float) $labour_charge) }}</dd></div>
                <div class="flex justify-between"><dt class="text-ink-500">Sub total</dt><dd>{{ money($totals['subtotal']) }}</dd></div>
                @if ($totals['vat'] > 0)<div class="flex justify-between"><dt class="text-ink-500">VAT {{ (float) $vat_rate }}%</dt><dd>{{ money($totals['vat']) }}</dd></div>@endif
                <div class="flex justify-between border-t border-ink-100 pt-2 text-lg font-extrabold"><dt>Grand total</dt><dd>{{ money($totals['total']) }}</dd></div>
                <p class="pt-1 text-xs italic text-ink-400">{{ \App\Support\NumberWords::shillings($totals['total']) }}</p>
                @if ($seeCost)
                    @php $profit = round($totals['subtotal'] - $costs, 2); @endphp
                    <div class="mt-3 rounded-lg border border-dashed border-amber-300 bg-amber-50/70 p-3">
                        <p class="mb-2 text-xs font-semibold text-amber-800">Only for you — not printed on the proforma or tax invoice</p>
                        <div class="mb-2"><label class="label" for="lc">Labour I pay (panel beater, painter)</label>
                            <input id="lc" type="number" step="1" min="0" class="input border-amber-200" wire:model.live.debounce.400ms="labour_cost">@error('labour_cost')<p class="error">{{ $message }}</p>@enderror</div>
                        <div class="flex justify-between"><dt class="text-ink-500">Insurer pays (before VAT)</dt><dd>{{ money($totals['subtotal']) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-ink-500">My costs</dt><dd>− {{ money($costs) }}</dd></div>
                        <div class="mt-1 flex justify-between border-t border-amber-200 pt-1.5 text-base font-extrabold {{ $profit < 0 ? 'text-brand-600' : 'text-emerald-700' }}">
                            <dt>{{ $profit < 0 ? 'Loss' : 'Profit' }}</dt>
                            <dd>{{ money($profit) }}@if ($totals['subtotal'] > 0)<span class="ml-1 text-xs font-semibold">({{ round($profit / $totals['subtotal'] * 100) }}%)</span>@endif</dd></div>
                        @if ($costs == 0)<p class="hint mt-1">Type what you pay for each part in <b>My cost / unit</b>.</p>@endif
                    </div>
                @endif
            </dl>
        </div>
        <div class="flex justify-end gap-2 border-t border-ink-100 bg-ink-50/60 px-5 py-4">
            <a href="{{ route('insurance.index', ['tab' => $type]) }}" wire:navigate class="btn-light">Cancel</a>
            <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="save">Save {{ $type === 'proforma' ? 'proforma' : 'tax invoice' }}</button>
        </div>
    </div>
</form>
