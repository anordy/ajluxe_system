<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Part;
use App\Models\Payment;
use App\Models\StockMovement;
use App\Support\Audit;
use App\Support\Numbering;
use Illuminate\Support\Facades\DB;

/**
 * Parts-counter sales (invoices of type "counter").
 * Stock leaves immediately; the sale can be paid in full, in part, or on credit (saved customers only).
 */
class SalesManager
{
    /**
     * @param  array  $lines  [[part_id, qty, rate], ...]
     * @param  array  $sale   customer_id?, walk_in_name?, discount, tax_rate, paid, mode, reference?, notes?
     */
    public function createCounterSale(array $lines, array $sale): Invoice
    {
        $lines = array_values(array_filter($lines, fn ($l) => (float) ($l['qty'] ?? 0) > 0));
        if (! $lines) {
            throw new BusinessRuleException('Add at least one part to the sale.');
        }

        return DB::transaction(function () use ($lines, $sale) {
            // merge duplicate parts so the stock check is per part
            $byPart = [];
            foreach ($lines as $l) {
                $byPart[$l['part_id']] = ($byPart[$l['part_id']] ?? 0) + (float) $l['qty'];
            }
            $parts = Part::whereIn('id', array_keys($byPart))->lockForUpdate()->get()->keyBy('id');
            // parts we buy from a supplier when sold: buy what we don't hold first, so stock and cost stay true
            [$sourced, $pos] = $this->buyFromSuppliers($parts, $byPart, $sale);
            if ($sourced) {
                $parts = Part::whereIn('id', array_keys($byPart))->lockForUpdate()->get()->keyBy('id');
            }
            foreach ($byPart as $partId => $qty) {
                $p = $parts[$partId] ?? throw new BusinessRuleException('A part in the cart no longer exists.');
                if ($qty > (float) $p->stock_qty + 0.0001) {
                    $have = rtrim(rtrim(number_format((float) $p->stock_qty, 2), '0'), '.');
                    throw new BusinessRuleException("Not enough stock for {$p->name}: only {$have} {$p->unit} available.");
                }
            }

            $subtotal = 0;
            foreach ($lines as &$l) {
                $l['qty'] = round((float) $l['qty'], 2);
                $l['rate'] = max(0, round((float) $l['rate'], 2));
                $parts[$l['part_id']]->assertPriceAllowed($l['rate']);
                $l['amount'] = round($l['qty'] * $l['rate'], 2);
                $subtotal += $l['amount'];
            }
            unset($l);

            $discount = round(max(0, (float) ($sale['discount'] ?? 0)), 2);
            if ($discount > $subtotal) {
                throw new BusinessRuleException('The discount cannot be more than the sale total.');
            }
            $taxRate = max(0, min(100, (float) ($sale['tax_rate'] ?? 0)));
            $tax = round(($subtotal - $discount) * $taxRate / 100, 2);
            $total = round($subtotal - $discount + $tax, 2);
            $paid = round(max(0, (float) ($sale['paid'] ?? 0)), 2);

            if ($paid > $total + 0.01) {
                throw new BusinessRuleException('The amount paid is more than the total. Give change and enter the sale total.');
            }
            if ($paid < $total - 0.01 && empty($sale['customer_id'])) {
                throw new BusinessRuleException('Credit (unpaid balance) is only allowed for a saved customer. Pick the customer or take full payment.');
            }

            $invoice = Invoice::create([
                'number'       => Numbering::next('invoice'),
                'type'         => 'counter',
                'sold_via'     => array_key_exists((string) ($sale['sold_via'] ?? ''), \App\Models\WhatsappEnquiry::SOURCES) ? $sale['sold_via'] : null,
                'customer_id'  => $sale['customer_id'] ?? null,
                'walk_in_name' => empty($sale['customer_id']) ? (trim((string) ($sale['walk_in_name'] ?? '')) ?: null) : null,
                'date'         => now()->toDateString(),
                'subtotal'     => $subtotal,
                'discount'     => $discount,
                'tax_amount'   => $tax,
                'grand_total'  => $total,
                'balance'      => $total,
                'status'       => Invoice::UNPAID,
                'notes'        => trim((string) ($sale['notes'] ?? '')) ?: null,
                'created_by'   => auth()->id(),
            ]);

            foreach ($lines as $l) {
                $part = $parts[$l['part_id']];
                // how much of this line was bought from the supplier (shared out over repeated lines of one part)
                $fromSupplier = min($l['qty'], $sourced[$part->id] ?? 0);
                if ($fromSupplier > 0) {
                    $sourced[$part->id] -= $fromSupplier;
                }
                InvoiceItem::create([
                    'invoice_id'  => $invoice->id,
                    'part_id'     => $part->id,
                    'description' => $l['description'] ?? $part->name,
                    'qty'         => $l['qty'],
                    'sourced_qty' => $fromSupplier,
                    'source_supplier_id' => $fromSupplier > 0 ? $part->source_supplier_id : null,
                    'rate'        => $l['rate'],
                    'tax_rate'    => $taxRate,
                    'amount'      => $l['amount'],
                    'cost'        => round($l['qty'] * (float) $part->purchase_price, 2),
                    'stock_cost'  => round($l['qty'] * (float) $part->purchase_price, 2),
                ]);
                StockMovement::record($part, 'counter_sale', out: $l['qty'], unitCost: (float) $part->purchase_price,
                    reference: $invoice, referenceNo: $invoice->number);
            }

            foreach ($pos as $po) {
                $po->forceFill(['notes' => trim($po->notes.' Sale '.$invoice->number.'.')])->save();
            }

            if ($paid > 0) {
                Payment::create([
                    'number'      => Numbering::next('receipt'),
                    'invoice_id'  => $invoice->id,
                    'customer_id' => $invoice->customer_id,
                    'date'        => now()->toDateString(),
                    'amount'      => $paid,
                    'mode'        => $sale['mode'] ?? 'Cash',
                    'reference'   => ($sale['reference'] ?? null) ?: null,
                    'created_by'  => auth()->id(),
                ]);
            }
            $invoice->refreshPaid();

            Audit::log('POS', 'SALE', $invoice->number, money($total).' — '.$invoice->customerName());

            return $invoice;
        });
    }

    /**
     * Void a counter sale: stock goes back, money taken is recorded as refunded, the invoice is marked cancelled.
     */
    public function voidCounterSale(Invoice $invoice, string $reason, string $refundMode = 'Cash'): void
    {
        if (! $invoice->isCounter()) {
            throw new BusinessRuleException('Only counter sales can be voided here.');
        }
        if ($invoice->status === Invoice::CANCELLED) {
            throw new BusinessRuleException('This sale is already voided.');
        }
        if ($invoice->returns()->exists()) {
            throw new BusinessRuleException('This sale has returns recorded. Use a return for the remaining items instead.');
        }

        DB::transaction(function () use ($invoice, $reason, $refundMode) {
            foreach ($invoice->items()->whereNotNull('part_id')->get() as $item) {
                StockMovement::record(Part::withTrashed()->findOrFail($item->part_id), 'counter_sale', in: (float) $item->qty,
                    unitCost: $item->qty > 0 ? (float) $item->cost / (float) $item->qty : 0, reference: $invoice,
                    referenceNo: $invoice->number, note: 'Sale voided');
            }
            $paid = (float) $invoice->payments()->sum('amount');
            if ($paid > 0) {
                Payment::create([
                    'number'      => Numbering::next('receipt'),
                    'invoice_id'  => $invoice->id,
                    'customer_id' => $invoice->customer_id,
                    'date'        => now()->toDateString(),
                    'amount'      => -$paid,
                    'mode'        => $refundMode,
                    'note'        => 'Refund — sale voided',
                    'created_by'  => auth()->id(),
                ]);
            }
            $invoice->forceFill(['status' => Invoice::CANCELLED, 'paid' => 0, 'balance' => 0, 'void_reason' => $reason])->save();
            Audit::log('POS', 'VOID', $invoice->number, $reason.($paid > 0 ? ' — refunded '.money($paid) : ''));
        });
    }

    /** Why a counter sale cannot be edited, or null when it can. */
    public function editBlocker(Invoice $invoice): ?string
    {
        if (! $invoice->isCounter() || $invoice->job_card_id) {
            return 'Only spare parts sales can be edited here. Change a garage invoice from its job card.';
        }
        if ($invoice->status === Invoice::CANCELLED) {
            return 'This sale is cancelled.';
        }
        if ($invoice->returns()->exists()) {
            return 'This sale has returns recorded, so its items can no longer be edited. Use Return items instead.';
        }
        if (\App\Models\Order::where('invoice_id', $invoice->id)->exists()) {
            return 'This sale comes from a website order, so it cannot be edited here.';
        }

        return null;
    }

    /**
     * Edit the items of a counter sale in place (quantities, prices, remove or add parts, discount).
     * Stock moves only by the difference, and the money is settled:
     *  - paid more than the new total → the extra is recorded as a refund ($opts['mode']);
     *  - a walk-in customer owes more → the extra must be collected now ($opts['mode']); saved customers simply owe it.
     *
     * @param  array  $lines  [['item_id' => ?int, 'part_id' => int, 'qty' => float, 'rate' => float], ...]
     * @param  array  $opts   discount, reason (required), mode
     * @return array{refund: float, collected: float}
     */
    public function editCounterSale(Invoice $invoice, array $lines, array $opts): array
    {
        $reason = trim((string) ($opts['reason'] ?? ''));
        if ($reason === '') {
            throw new BusinessRuleException('Write why the sale is being changed.');
        }
        $mode = trim((string) ($opts['mode'] ?? '')) ?: 'Cash';

        return DB::transaction(function () use ($invoice, $lines, $opts, $reason, $mode) {
            $invoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($why = $this->editBlocker($invoice)) {
                throw new BusinessRuleException($why);
            }

            $old = $invoice->items()->get()->keyBy('id');
            $lines = array_values(array_filter($lines, fn ($l) => (float) ($l['qty'] ?? 0) > 0));
            if (! $lines) {
                throw new BusinessRuleException('A sale needs at least one item. To undo the whole sale, cancel it instead.');
            }
            foreach ($lines as &$l) {
                $l['item_id'] = ! empty($l['item_id']) ? (int) $l['item_id'] : null;
                if ($l['item_id'] && ! $old->has($l['item_id'])) {
                    throw new BusinessRuleException('The sale changed while you were editing. Open it again.');
                }
                if ($l['item_id']) {
                    $l['part_id'] = (int) $old[$l['item_id']]->part_id;     // a line keeps its part
                }
                $l['part_id'] = (int) $l['part_id'];
                $l['qty'] = round((float) $l['qty'], 2);
                $l['rate'] = max(0, round((float) $l['rate'], 2));
            }
            unset($l);

            // how much more (or less) of each part leaves the shelf
            $delta = [];
            foreach ($old as $it) {
                if ($it->part_id) {
                    $delta[$it->part_id] = ($delta[$it->part_id] ?? 0) - (float) $it->qty;
                }
            }
            foreach ($lines as $l) {
                $delta[$l['part_id']] = round(($delta[$l['part_id']] ?? 0) + $l['qty'], 2);
            }
            $parts = Part::withTrashed()->whereIn('id', array_keys($delta))->lockForUpdate()->get()->keyBy('id');
            $more = array_filter($delta, fn ($d) => $d > 0.0001);
            [$sourced, $pos] = $more ? $this->buyFromSuppliers($parts, $more, ['notes' => 'Sale '.$invoice->number.' edited']) : [[], []];
            if ($sourced) {
                $parts = Part::withTrashed()->whereIn('id', array_keys($delta))->lockForUpdate()->get()->keyBy('id');
            }
            foreach ($more as $partId => $qty) {
                $p = $parts[$partId] ?? throw new BusinessRuleException('A part on this sale no longer exists.');
                if ($p->trashed()) {
                    throw new BusinessRuleException("{$p->name} was deleted, so more of it cannot be sold.");
                }
                if ($qty > (float) $p->stock_qty + 0.0001) {
                    $have = rtrim(rtrim(number_format((float) $p->stock_qty, 2), '0'), '.');
                    throw new BusinessRuleException("Not enough stock for {$p->name}: only {$have} {$p->unit} more available.");
                }
            }

            $taxRate = (float) ($old->first()?->tax_rate ?? 0);
            $before = $old->map(fn ($it) => $it->qtyLabel().' × '.$it->description.' @ '.amount($it->rate))->implode('; ');
            $kept = [];
            $subtotal = 0;

            foreach ($lines as $l) {
                $part = $parts[$l['part_id']];
                $amount = round($l['qty'] * $l['rate'], 2);
                $subtotal += $amount;
                $item = $l['item_id'] ? $old[$l['item_id']] : null;

                if (! $item || abs((float) $item->rate - $l['rate']) > 0.001) {
                    $part->assertPriceAllowed($l['rate']);
                }
                $newFromSupplier = 0;
                if (($sourced[$part->id] ?? 0) > 0) {
                    $grow = $item ? max(0, $l['qty'] - (float) $item->qty) : $l['qty'];
                    $newFromSupplier = min($grow, $sourced[$part->id]);
                    $sourced[$part->id] -= $newFromSupplier;
                }

                if ($item) {
                    $unitCost = (float) $item->qty > 0 ? (float) $item->cost / (float) $item->qty : (float) $part->purchase_price;
                    $diff = round($l['qty'] - (float) $item->qty, 2);
                    if ($diff > 0) {
                        StockMovement::record($part, 'counter_sale', out: $diff, unitCost: $unitCost, reference: $invoice,
                            referenceNo: $invoice->number, note: 'Sale edited');
                    } elseif ($diff < 0) {
                        StockMovement::record($part, 'counter_sale', in: -$diff, unitCost: $unitCost, reference: $invoice,
                            referenceNo: $invoice->number, note: 'Sale edited');
                    }
                    $fromSupplier = min($l['qty'], (float) $item->sourced_qty) + $newFromSupplier;
                    $item->forceFill([
                        'qty'         => $l['qty'],
                        'rate'        => $l['rate'],
                        'amount'      => $amount,
                        'cost'        => round($l['qty'] * $unitCost, 2),
                        'stock_cost'  => round($l['qty'] * $unitCost, 2),
                        'sourced_qty' => $fromSupplier,
                        'source_supplier_id' => $fromSupplier > 0 ? ($item->source_supplier_id ?: $part->source_supplier_id) : null,
                    ])->save();
                    $kept[] = $item->id;
                } else {
                    InvoiceItem::create([
                        'invoice_id'  => $invoice->id,
                        'part_id'     => $part->id,
                        'description' => $part->name,
                        'qty'         => $l['qty'],
                        'sourced_qty' => $newFromSupplier,
                        'source_supplier_id' => $newFromSupplier > 0 ? $part->source_supplier_id : null,
                        'rate'        => $l['rate'],
                        'tax_rate'    => $taxRate,
                        'amount'      => $amount,
                        'cost'        => round($l['qty'] * (float) $part->purchase_price, 2),
                        'stock_cost'  => round($l['qty'] * (float) $part->purchase_price, 2),
                    ]);
                    StockMovement::record($part, 'counter_sale', out: $l['qty'], unitCost: (float) $part->purchase_price,
                        reference: $invoice, referenceNo: $invoice->number, note: 'Sale edited');
                }
            }

            // lines taken off the sale go back on the shelf
            foreach ($old->except($kept) as $item) {
                if ($item->part_id && (float) $item->qty > 0) {
                    StockMovement::record($parts[$item->part_id], 'counter_sale', in: (float) $item->qty,
                        unitCost: (float) $item->cost / (float) $item->qty, reference: $invoice,
                        referenceNo: $invoice->number, note: 'Sale edited — line removed');
                }
                $item->delete();
            }

            $subtotal = round($subtotal, 2);
            $discount = round(max(0, (float) ($opts['discount'] ?? $invoice->discount)), 2);
            if ($discount > $subtotal) {
                throw new BusinessRuleException('The discount cannot be more than the sale total.');
            }
            $tax = round(($subtotal - $discount) * $taxRate / 100, 2);
            $total = round($subtotal - $discount + $tax, 2);
            $oldTotal = (float) $invoice->grand_total;
            $oldBalance = max(0, (float) $invoice->balance);
            $invoice->forceFill(['subtotal' => $subtotal, 'discount' => $discount, 'tax_amount' => $tax, 'grand_total' => $total])->save();

            foreach ($pos as $po) {
                $po->forceFill(['notes' => trim($po->notes.' Sale '.$invoice->number.'.')])->save();
            }

            $paid = round((float) $invoice->payments()->sum('amount'), 2);
            $refund = round(max(0, $paid - $total), 2);
            $collect = 0.0;
            if ($refund > 0) {
                Payment::create([
                    'number' => Numbering::next('receipt'), 'invoice_id' => $invoice->id, 'customer_id' => $invoice->customer_id,
                    'date' => now()->toDateString(), 'amount' => -$refund, 'mode' => $mode,
                    'note' => 'Refund — sale edited', 'created_by' => auth()->id(),
                ]);
            } elseif (! $invoice->customer_id) {
                // walk-in customers cannot owe: collect what the change added
                $collect = round(max(0, ($total - $paid) - $oldBalance), 2);
                if ($collect > 0) {
                    Payment::create([
                        'number' => Numbering::next('receipt'), 'invoice_id' => $invoice->id, 'customer_id' => null,
                        'date' => now()->toDateString(), 'amount' => $collect, 'mode' => $mode,
                        'note' => 'Extra for edited sale', 'created_by' => auth()->id(),
                    ]);
                }
            }
            $invoice->refreshPaid();

            $after = $invoice->items()->get()->map(fn ($it) => $it->qtyLabel().' × '.$it->description.' @ '.amount($it->rate))->implode('; ');
            Audit::log('POS', 'SALE_EDIT', $invoice->number, mb_substr($reason.' — '.money($oldTotal).' → '.money($total)
                .($refund > 0 ? ' (refunded '.money($refund).')' : '').($collect > 0 ? ' (collected '.money($collect).')' : '')
                .'. Before: '.$before.'. After: '.$after, 0, 2000));

            return ['refund' => $refund, 'collected' => $collect];
        });
    }

    /**
     * For parts bought from a supplier when sold, buy the quantity we don't hold: one received purchase order per
     * supplier at the part's cost price (we then owe that shop). Returns [[part_id => qty bought], [POs]].
     */
    private function buyFromSuppliers($parts, array $byPart, array $sale): array
    {
        $need = [];
        foreach ($byPart as $partId => $qty) {
            $p = $parts[$partId] ?? null;
            $short = $p && $p->sourced ? round($qty - max(0, (float) $p->stock_qty), 2) : 0;
            if ($short > 0) {
                if (! $p->source_supplier_id) {
                    throw new BusinessRuleException("{$p->name} is set to be bought from a supplier, but no supplier is picked. Edit the part and pick the supplier.");
                }
                $need[$p->source_supplier_id][$partId] = $short;
            }
        }
        if (! $need) {
            return [[], []];
        }

        $buyer = app(PurchaseManager::class);
        $bought = [];
        $pos = [];
        foreach ($need as $supplierId => $items) {
            $po = $buyer->saveDraft(null, [
                'supplier_id' => $supplierId, 'date' => now()->toDateString(), 'expected_date' => null,
                'notes' => 'Bought from supplier for a sale.'.(! empty($sale['notes']) ? ' '.$sale['notes'].'.' : ''),
            ], collect($items)->map(fn ($qty, $partId) => ['part_id' => $partId, 'qty' => $qty, 'rate' => (float) $parts[$partId]->purchase_price])->values()->all());
            $buyer->markOrdered($po);
            $buyer->receive($po, $po->items()->pluck('qty', 'id')->all(), null, forSale: true);
            $pos[] = $po;
            $bought += $items;
        }

        return [$bought, $pos];
    }
}
