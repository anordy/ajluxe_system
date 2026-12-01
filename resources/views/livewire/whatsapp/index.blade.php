<div class="space-y-5">
    <p class="text-sm text-ink-500">Every tap on “Order on WhatsApp” on the website. Match it with the chat, then sell it in the POS or mark it as no sale.</p>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="card p-5"><p class="text-sm text-ink-500">Waiting for an answer</p><p class="mt-1 text-2xl font-extrabold {{ $stats['new'] ? 'text-emerald-700' : '' }}">{{ $stats['new'] }}</p></div>
        <div class="card p-5"><p class="text-sm text-ink-500">Taps this month</p><p class="mt-1 text-2xl font-extrabold">{{ $stats['taps'] }}</p>
            <p class="text-xs text-ink-400">{{ $stats['sold'] }} turned into a sale</p></div>
        <div class="card p-5"><p class="text-sm text-ink-500">WhatsApp sales this month</p><p class="mt-1 text-2xl font-extrabold">{{ $stats['sales'] }}</p>
            <a href="{{ route('invoices.index', ['kind' => 'whatsapp']) }}" wire:navigate class="text-xs font-semibold text-brand-600 hover:underline">See the sales</a></div>
        <div class="card p-5"><p class="text-sm text-ink-500">WhatsApp sales value</p><p class="mt-1 text-2xl font-extrabold">{{ money($stats['value']) }}</p></div>
    </div>

    <div class="card overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-ink-100 px-5 py-3">
            <div class="flex gap-1 rounded-lg bg-ink-100 p-1 text-sm font-semibold" role="tablist">
                @foreach (['new' => 'Waiting', 'sold' => 'Sold', 'no_sale' => 'No sale', 'all' => 'All'] as $k => $label)
                    <button type="button" wire:click="$set('status', '{{ $k }}')" role="tab" aria-selected="{{ $status === $k ? 'true' : 'false' }}"
                            class="rounded-md px-3 py-1.5 {{ $status === $k ? 'bg-white text-ink-900 shadow-sm' : 'text-ink-500 hover:text-ink-900' }}">{{ $label }}</button>
                @endforeach
            </div>
            <p class="text-xs text-ink-400">A tap means the customer opened WhatsApp with this order typed. Check your WhatsApp for the message.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>When</th><th>Product</th><th class="text-right">Qty</th><th class="text-right">Price</th><th>Customer</th><th>Status</th><th class="text-right"></th></tr></thead>
                <tbody>
                @forelse ($rows as $e)
                    <tr wire:key="wa{{ $e->id }}">
                        <td class="whitespace-nowrap"><div class="font-medium">{{ $e->created_at->format('d M, H:i') }}</div><div class="text-xs text-ink-400">{{ $e->created_at->diffForHumans() }}</div></td>
                        <td>
                            <div class="font-semibold text-ink-900">{{ $e->part?->name ?? $e->part_name }}</div>
                            <div class="text-xs text-ink-400"><span class="font-mono">{{ $e->part?->sku }}</span>
                                @if ($e->part) · @if ($e->part->sourced) from supplier @else {{ rtrim(rtrim(number_format((float) $e->part->stock_qty, 2), '0'), '.') }} in stock @endif @endif</div>
                        </td>
                        <td class="text-right">{{ rtrim(rtrim(number_format((float) $e->qty, 2), '0'), '.') }}</td>
                        <td class="whitespace-nowrap text-right">{{ money($e->unit_price) }}</td>
                        <td>
                            @if ($e->shopCustomer)
                                <div class="font-medium">{{ $e->shopCustomer->name }}</div>
                                @if ($e->shopCustomer->phone) <a href="https://wa.me/{{ \App\Support\Phone::international($e->shopCustomer->phone) }}" target="_blank" rel="noopener" class="text-xs font-semibold text-emerald-700 hover:underline">{{ $e->shopCustomer->phone }}</a> @endif
                            @else
                                <span class="text-ink-400">Not logged in</span>
                            @endif
                        </td>
                        <td>
                            @switch($e->status)
                                @case('sold') <span class="badge-green">Sold</span>
                                    @if ($e->invoice) <a href="{{ route('invoices.show', $e->invoice) }}" wire:navigate class="block text-xs font-semibold text-brand-600 hover:underline">{{ $e->invoice->number }}</a> @endif @break
                                @case('no_sale') <span class="badge-gray">No sale</span> @break
                                @default <span class="badge-amber">Waiting</span>
                            @endswitch
                            @if ($e->handler) <div class="text-xs text-ink-400">{{ $e->handler->name }}</div> @endif
                        </td>
                        <td class="whitespace-nowrap text-right">
                            @if ($e->status === 'new')
                                @if (auth()->user()->allows('pos') && $e->part_id)
                                    <a href="{{ route('pos', ['enquiry' => $e->id]) }}" wire:navigate class="btn-primary btn-sm">Sell in POS</a>
                                @endif
                                <button type="button" class="btn-light btn-sm" wire:click="noSale({{ $e->id }})">No sale</button>
                            @elseif ($e->status === 'no_sale')
                                <button type="button" class="btn-light btn-sm" wire:click="reopen({{ $e->id }})">Reopen</button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-12 text-center text-ink-400">No WhatsApp taps here yet. They appear when a customer taps “Order on WhatsApp” on a product.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-5 py-3">{{ $rows->links() }}</div>
    </div>
</div>
