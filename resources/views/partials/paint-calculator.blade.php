{{-- Paint job calculator (App\Livewire\Concerns\PaintCalculator). Expects $paint = $this->paintQuote(). --}}
@php $tariffParts = \Database\Seeders\GarageTariffSeeder::PARTS; @endphp
<div class="space-y-4">
    <div class="grid gap-3 sm:grid-cols-2">
        <div>
            <p class="label">Where</p>
            <div class="grid grid-cols-2 gap-2">
                @foreach (['S' => 'Spray booth', 'W' => 'Workshop'] as $k => $l)
                    <button type="button" wire:click="$set('paintArea', '{{ $k }}')"
                            class="rounded-lg border px-3 py-2 text-sm font-semibold {{ $paintArea === $k ? 'border-brand-600 bg-brand-50 text-brand-700' : 'border-ink-200 text-ink-600 hover:border-ink-400' }}">{{ $l }}</button>
                @endforeach
            </div>
        </div>
        <div>
            <p class="label">Painter / price</p>
            <div class="grid grid-cols-3 gap-2">
                @foreach (['I' => 'Our painter (IP)', 'E' => 'Outside painter (EP)', 'G' => 'Garage charge'] as $k => $l)
                    <button type="button" wire:click="$set('paintPainter', '{{ $k }}')"
                            class="rounded-lg border px-3 py-2 text-sm font-semibold {{ $paintPainter === $k ? 'border-brand-600 bg-brand-50 text-brand-700' : 'border-ink-200 text-ink-600 hover:border-ink-400' }}">{{ $l }}</button>
                @endforeach
            </div>
        </div>
    </div>

    <label class="flex items-center gap-2 text-sm font-semibold">
        <input type="checkbox" wire:model.live="paintFull" class="rounded border-ink-300 text-brand-600"> Full car
    </label>

    @unless ($paintFull)
        <div>
            <p class="label">Parts painted <span class="font-normal normal-case text-ink-400">(tap + for each one)</span></p>
            <div class="grid gap-2 sm:grid-cols-2">
                @foreach ($tariffParts as $key => $label)
                    @php $n = (int) ($paintParts[$key] ?? 0); @endphp
                    <div class="flex items-center justify-between rounded-lg border px-3 py-1.5 {{ $n ? 'border-brand-300 bg-brand-50/50' : 'border-ink-200' }}" wire:key="pp{{ $key }}">
                        <span class="text-sm font-medium">{{ $label }}</span>
                        <span class="flex items-center gap-2">
                            <button type="button" class="btn-icon h-7 w-7" wire:click="paintStep('{{ $key }}', -1)" @disabled(! $n) aria-label="One less {{ $label }}">−</button>
                            <span class="w-5 text-center font-bold">{{ $n }}</span>
                            <button type="button" class="btn-icon h-7 w-7" wire:click="paintStep('{{ $key }}', 1)" aria-label="One more {{ $label }}">+</button>
                        </span>
                    </div>
                @endforeach
            </div>
        </div>
    @endunless

    <div>
        <p class="label">Same price for everyone</p>
        <div class="grid gap-2 sm:grid-cols-2">
            @foreach (\App\Support\Tariff::EXTRAS as $code => $label)
                @php $n = (int) ($paintExtras[$code] ?? 0); @endphp
                <div class="flex items-center justify-between rounded-lg border px-3 py-1.5 {{ $n ? 'border-brand-300 bg-brand-50/50' : 'border-ink-200' }}" wire:key="px{{ $code }}">
                    <span class="text-sm font-medium">{{ $label }}</span>
                    <span class="flex items-center gap-2">
                        <button type="button" class="btn-icon h-7 w-7" wire:click="paintStep('{{ $code }}', -1)" @disabled(! $n) aria-label="One less {{ $label }}">−</button>
                        <span class="w-5 text-center font-bold">{{ $n }}</span>
                        <button type="button" class="btn-icon h-7 w-7" wire:click="paintStep('{{ $code }}', 1)" aria-label="One more {{ $label }}">+</button>
                    </span>
                </div>
            @endforeach
        </div>
    </div>

    <div>
        <label class="label" for="pbeat">Panel beating ({{ setting('currency') }})</label>
        <input id="pbeat" type="number" min="0" step="1000" class="input sm:max-w-xs" wire:model.live.debounce.400ms="paintBeating" placeholder="0">
        <p class="hint">Starts at 0. Type the amount for the damage on this car.</p>
    </div>

    <div class="rounded-xl bg-ink-50 p-4">
        @forelse ($paint['lines'] as $l)
            <div class="flex justify-between gap-3 py-1 text-sm">
                <span>{{ $l['description'] }}@if ($l['qty'] > 1) <b>× {{ $l['qty'] }}</b>@endif</span>
                <span class="whitespace-nowrap font-semibold">{{ money($l['qty'] * $l['rate']) }}</span>
            </div>
        @empty
            <p class="text-sm text-ink-400">Choose the parts painted or Full car, or type a panel beating amount.</p>
        @endforelse
        @if ($paint['unpriced'] ?? false)
            <p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">Some of these prices are still <b>0</b>. Set them in <b>Services</b> (category Body &amp; Painting, names ending “{{ $paintPainter === 'G' ? 'garage charge' : 'painter' }}”), or change the price on the line after adding.</p>
        @endif
        @if ($paint['lines'])
            <div class="mt-2 flex items-center justify-between border-t border-ink-200 pt-2">
                <span class="text-xs text-ink-500">@if ($paint['rule']) {{ $paint['rule'] }} @if ($paint['count'] > 1 && $paint['sum'] > 0) · parts added up {{ money($paint['sum']) }} @endif @endif</span>
                <span class="text-lg font-extrabold">{{ money($paint['total']) }}</span>
            </div>
        @endif
    </div>
</div>
