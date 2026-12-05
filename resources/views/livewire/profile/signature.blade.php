<form wire:submit="save" class="card mt-6">
    <div class="card-header"><h2 class="card-title">My Signature</h2><span class="text-xs text-ink-400">Printed on the invoices you issue</span></div>
    <div class="card-body space-y-3">
        <p class="text-sm text-ink-500">Sign on clean white paper with a blue or black pen and take a clear photo. The white paper is removed, so only your ink prints above <b>Authorised signature &amp; stamp</b> on the invoices you print.</p>
        <x-photo-input model="signatureData" :current="$current ? asset('storage/'.$current) : null" :max="900" format="image/png" reset="signature-saved" size="h-24 w-64 p-2" />
        @error('signatureData') <p class="error">{{ $message }}</p> @enderror
        <div class="flex gap-2">
            <button type="submit" class="btn-primary">Save signature</button>
            @if ($current) <button type="button" class="btn-danger" wire:click="remove" wire:confirm="Remove your signature?">Remove</button> @endif
        </div>
    </div>
</form>
