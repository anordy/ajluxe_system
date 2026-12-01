<form wire:submit="save" class="mx-auto max-w-4xl space-y-6">
    {{-- business profile --}}
    <div class="card">
        <div class="card-header"><h2 class="card-title">Business Profile</h2><span class="text-xs text-ink-400">Printed on invoices and receipts</span></div>
        <div class="card-body grid gap-4 sm:grid-cols-2">
            <div>
                <label class="label">Business name *</label>
                <input wire:model="s.business_name" class="input">
                @error('s.business_name') <p class="error">{{ $message }}</p> @enderror
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="label">Phone</label>
                    <input wire:model="s.phone" class="input" placeholder="0716 121 689">
                </div>
                <div>
                    <label class="label">Second phone <span class="font-normal normal-case text-ink-400">(optional)</span></label>
                    <input wire:model="s.phone2" class="input" placeholder="0754 711 117">
                </div>
            </div>
            <div class="sm:col-span-2">
                <label class="label">Business description (tagline)</label>
                <input wire:model="s.business_tagline" class="input">
            </div>
            <div>
                <label class="label">WhatsApp number (website)</label>
                <input wire:model="s.whatsapp" class="input" placeholder="0754 000 000">
            </div>
            <div>
                <label class="label">Opening hours (website)</label>
                <input wire:model="s.opening_hours" class="input" placeholder="Mon – Sat, 8:00 – 18:00">
            </div>
            <div class="sm:col-span-2">
                <label class="label">Google Analytics or Tag Manager ID (website visits)</label>
                <input wire:model="s.ga_measurement_id" class="input font-mono" placeholder="G-XXXXXXXXXX or GTM-XXXXXXX">
                @error('s.ga_measurement_id') <p class="error">{{ $message }}</p> @enderror
                <p class="mt-1 text-xs text-ink-400">Paste only the ID, not the code: G-… from Google Analytics (Admin › Data streams) or GTM-… from Tag Manager. Leave empty to turn tracking off. Only the online shop is counted, not this staff portal.</p>
            </div>
            <div class="sm:col-span-2">
                <label class="label">Address</label>
                <input wire:model="s.address" class="input" placeholder="Street, area, city">
            </div>
            <div>
                <label class="label">Email</label>
                <input type="email" wire:model="s.email" class="input">
                @error('s.email') <p class="error">{{ $message }}</p> @enderror
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div><label class="label">TIN <span class="font-normal normal-case text-ink-400">(printed on invoices)</span></label><input wire:model="s.tin" class="input" placeholder="141-737-392"></div>
                <div><label class="label">VRN</label><input wire:model="s.vrn" class="input"></div>
            </div>
        </div>
    </div>

    {{-- logo --}}
    <div class="card">
        <div class="card-header"><h2 class="card-title">Logo</h2></div>
        <div class="card-body flex flex-col gap-5 sm:flex-row sm:items-center">
            <div class="space-y-2">
                <x-photo-input model="logoData" :current="logo_url()" :max="800" format="image/png" reset="logo-saved" size="h-24 w-56 p-2" />
                <p class="hint">PNG with a white or transparent background works best. Click <b>Save Settings</b> to apply.</p>
                @error('logoData') <p class="error">{{ $message }}</p> @enderror
                @if (setting('logo_path'))
                    <button type="button" class="btn-danger btn-sm" wire:click="removeLogo" wire:confirm="Remove the uploaded logo?">Remove uploaded logo</button>
                @endif
            </div>
        </div>
    </div>

    {{-- stamp & signature --}}
    <div class="card">
        <div class="card-header"><h2 class="card-title">Stamp &amp; Signature</h2><span class="text-xs text-ink-400">Put on printed tax invoices and insurance documents</span></div>
        <div class="card-body grid gap-6 lg:grid-cols-[1fr_auto]">
            <div class="space-y-4">
                <div class="max-w-xs">
                    <label class="label" for="stp">Stamp printed documents</label>
                    <select id="stp" wire:model="s.stamp_on_print" class="input">
                        <option value="1">Yes, automatically</option>
                        <option value="0">No, I stamp by hand</option>
                    </select>
                </div>
                <div class="grid gap-3 sm:grid-cols-3">
                    <div><label class="label">Stamp: top text</label><input wire:model.live.debounce.500ms="s.stamp_top" class="input" placeholder="{{ mb_strtoupper(setting('business_name')) }}"></div>
                    <div><label class="label">Stamp: middle</label><input wire:model.live.debounce.500ms="s.stamp_middle" class="input" placeholder="P.O. Box 14113"></div>
                    <div><label class="label">Stamp: bottom text</label><input wire:model.live.debounce.500ms="s.stamp_bottom" class="input" placeholder="KIJITONYAMA, DAR ES SALAAM"></div>
                </div>
                <p class="hint">The date in the middle of the stamp is always the day you print, in red, like your dater stamp.</p>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="space-y-2">
                        <label class="label">Company signature <span class="font-normal normal-case text-ink-400">(used when the person printing has not uploaded their own)</span></label>
                        <x-photo-input model="signatureData" :current="setting('signature_path') ? asset('storage/'.setting('signature_path')) : null" :max="900" format="image/png" reset="logo-saved" size="h-20 w-48 p-2" />
                        <p class="hint">Sign on clean white paper with a blue or black pen and take a photo. The white is removed for you.</p>
                        @error('signatureData') <p class="error">{{ $message }}</p> @enderror
                        @if (setting('signature_path')) <button type="button" class="btn-danger btn-sm" wire:click="removeImage('signature_path')">Remove signature</button> @endif
                    </div>
                    <div class="space-y-2">
                        <label class="label">Use my own stamp picture instead <span class="font-normal normal-case text-ink-400">(optional)</span></label>
                        <x-photo-input model="stampData" :current="setting('stamp_path') ? asset('storage/'.setting('stamp_path')) : null" :max="900" format="image/png" reset="logo-saved" size="h-20 w-20 p-1" />
                        <p class="hint">A picture keeps the date it was stamped with. Leave empty to use the drawn stamp with today's date.</p>
                        @error('stampData') <p class="error">{{ $message }}</p> @enderror
                        @if (setting('stamp_path')) <button type="button" class="btn-danger btn-sm" wire:click="removeImage('stamp_path')">Remove stamp picture</button> @endif
                    </div>
                </div>
            </div>
            <div class="flex flex-col items-center gap-2 rounded-xl bg-ink-50 p-4">
                <p class="text-xs font-semibold uppercase tracking-wider text-ink-400">Preview</p>
                @php \App\Support\Settings::preview(['stamp_top' => $s['stamp_top'], 'stamp_middle' => $s['stamp_middle'], 'stamp_bottom' => $s['stamp_bottom']]); @endphp
                <x-print.stamp size="150px" />
                @php \App\Support\Settings::preview(null); @endphp
                @if (setting('signature_path')) <img src="{{ asset('storage/'.setting('signature_path')) }}" alt="Signature" class="h-14 w-auto"> @endif
            </div>
        </div>
    </div>

    {{-- invoices --}}
    <div class="card">
        <div class="card-header"><h2 class="card-title">Invoices &amp; Money</h2></div>
        <div class="card-body grid gap-4 sm:grid-cols-3">
            <div>
                <label class="label">Currency *</label>
                <input wire:model="s.currency" class="input uppercase">
                <p class="hint">Shown as <b>{{ $s['currency'] ?: 'TZS' }} 364,000</b></p>
            </div>
            <div>
                <label class="label">Default tax / VAT %</label>
                <input type="number" step="0.01" min="0" max="100" wire:model="s.default_tax_rate" class="input">
                @error('s.default_tax_rate') <p class="error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="label">Print size</label>
                <select wire:model="s.print_size" class="input">
                    <option>A4</option><option>4 inch</option><option>3 inch</option>
                </select>
            </div>
            <div class="sm:col-span-3">
                <label class="label">Payment details (one per line)</label>
                <textarea wire:model="s.payment_details" rows="3" class="input font-mono"></textarea>
                <p class="hint">Printed at the bottom of every proforma and tax invoice.</p>
            </div>
            <div class="sm:col-span-3">
                <label class="label">Invoice footer</label>
                <input wire:model="s.invoice_footer" class="input">
            </div>
        </div>
    </div>

    {{-- numbering --}}
    <div class="card">
        <div class="card-header"><h2 class="card-title">Document Numbers</h2><span class="text-xs text-ink-400">e.g. {{ $s['prefix_invoice'] ?: 'INV' }}-{{ date('Y') }}-0001</span></div>
        <div class="card-body grid grid-cols-2 gap-4 sm:grid-cols-4">
            @foreach ([
                'prefix_job_card' => 'Job card', 'prefix_invoice' => 'Invoice', 'prefix_receipt' => 'Receipt',
                'prefix_po' => 'Purchase order', 'prefix_supplier_payment' => 'Supplier payment',
                'prefix_credit_note' => 'Credit note', 'prefix_debit_note' => 'Debit note',
            ] as $key => $label)
                <div>
                    <label class="label">{{ $label }}</label>
                    <input wire:model="s.{{ $key }}" class="input font-mono uppercase">
                    @error('s.'.$key) <p class="error">{{ $message }}</p> @enderror
                </div>
            @endforeach
        </div>
    </div>

    <div class="sticky bottom-0 -mx-1 flex items-center justify-end gap-3 rounded-xl border border-ink-100 bg-white/95 px-4 py-3 shadow-lg backdrop-blur">
        <span class="mr-auto text-xs text-ink-400">Changes apply to new documents immediately.</span>
        <button type="submit" class="btn-primary px-6" wire:loading.attr="disabled" wire:target="save">
            <span wire:loading.remove wire:target="save">Save Settings</span>
            <span wire:loading wire:target="save">Saving…</span>
        </button>
    </div>
</form>
