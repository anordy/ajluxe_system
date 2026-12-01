<?php

namespace App\Livewire\Sales;

use App\Models\Invoice;
use App\Models\Order;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * One sale / invoice on one page: who bought, exactly what, what was paid and how,
 * returns, and the print buttons. Spare-parts sales (POS and website orders) and garage invoices.
 */
class Show extends Component
{
    public Invoice $invoice;

    public function mount(Invoice $invoice): void
    {
        abort_unless(auth()->user()->allows('sales.view', 'pos'), 403);
        $this->invoice = $invoice;
    }

    public string $undoReason = '';

    /** Admin / manager: undo a payment that was entered by mistake. */
    public function undoPayment(int $paymentId, \App\Services\JobCardManager $m): void
    {
        abort_unless(auth()->user()->allows('sales.manage'), 403);
        $payment = $this->invoice->payments()->whereKey($paymentId)->firstOrFail();
        try {
            $m->reversePayment($payment, $this->undoReason);
        } catch (\App\Exceptions\BusinessRuleException $e) {
            $this->dispatch('toast', message: $e->getMessage(), type: 'error');

            return;
        }
        $this->undoReason = '';
        $this->invoice->refresh();
        $this->dispatch('toast', message: "Payment {$payment->number} undone. The sale is now ".strtolower(\App\Models\Invoice::STATUS_LABELS[$this->invoice->status] ?? $this->invoice->status).'.', type: 'success');
    }

    // ------------------------------------------------------------ change a payment (admin / manager)

    public ?int $editPaymentId = null;
    public string $editPaymentAmount = '';
    public string $editPaymentReason = '';

    public function startEditPayment(int $id): void
    {
        abort_unless(\App\Services\JobCardManager::canEditPayments(), 403);
        $p = $this->invoice->payments()->whereKey($id)->firstOrFail();
        $this->editPaymentId = $p->id;
        $this->editPaymentAmount = (string) (float) $p->amount;
        $this->editPaymentReason = '';
        $this->resetErrorBag();
    }

    public function saveEditPayment(\App\Services\JobCardManager $m): void
    {
        abort_unless(\App\Services\JobCardManager::canEditPayments(), 403);
        $this->validate(['editPaymentAmount' => 'required|numeric|min:1', 'editPaymentReason' => 'required|string|max:200'],
            [], ['editPaymentAmount' => 'amount', 'editPaymentReason' => 'reason']);
        $p = $this->invoice->payments()->whereKey($this->editPaymentId)->firstOrFail();
        try {
            $m->editPayment($p, (float) $this->editPaymentAmount, $this->editPaymentReason);
        } catch (\App\Exceptions\BusinessRuleException $e) {
            $this->addError('editPaymentAmount', $e->getMessage());

            return;
        }
        $this->editPaymentId = null;
        $this->invoice->refresh();
        $this->dispatch('toast', message: "Payment {$p->number} changed to ".money($p->amount).'.', type: 'success');
    }

    // ------------------------------------------------------------ edit items

    public bool $editing = false;

    /** [['key', 'item_id', 'part_id', 'name', 'sku', 'unit', 'qty', 'rate', 'min'], ...] */
    public array $lines = [];

    public string $editDiscount = '0';

    public string $editReason = '';

    public string $editMode = 'Cash';

    public string $partSearch = '';

    public function startEdit(\App\Services\SalesManager $sales): void
    {
        abort_unless(auth()->user()->allows('sales.edit'), 403);
        if ($why = $sales->editBlocker($this->invoice)) {
            $this->dispatch('toast', message: $why, type: 'error');

            return;
        }
        $this->lines = $this->invoice->items()->with('part:id,sku,name,unit')->get()->map(fn ($it) => [
            'key'     => 'i'.$it->id,
            'item_id' => $it->id,
            'part_id' => $it->part_id,
            'name'    => $it->description,
            'sku'     => $it->part?->sku,
            'unit'    => $it->part?->unit,
            'qty'     => $it->qtyLabel(),
            'rate'    => rtrim(rtrim(number_format((float) $it->rate, 2, '.', ''), '0'), '.'),
        ])->all();
        $this->editDiscount = rtrim(rtrim(number_format((float) $this->invoice->discount, 2, '.', ''), '0'), '.') ?: '0';
        $this->editReason = '';
        $this->editMode = 'Cash';
        $this->partSearch = '';
        $this->resetErrorBag();
        $this->editing = true;
    }

    public function cancelEdit(): void
    {
        $this->editing = false;
        $this->lines = [];
    }

    public function removeLine(int $i): void
    {
        unset($this->lines[$i]);
        $this->lines = array_values($this->lines);
    }

    public function addPart(int $partId): void
    {
        abort_unless($this->editing, 403);
        $p = \App\Models\Part::active()->findOrFail($partId);
        foreach ($this->lines as $i => $l) {
            if (empty($l['item_id']) && (int) $l['part_id'] === $p->id) {
                $this->lines[$i]['qty'] = (string) ((float) $l['qty'] + 1);
                $this->partSearch = '';

                return;
            }
        }
        $this->lines[] = [
            'key' => 'n'.$p->id.'_'.count($this->lines), 'item_id' => null, 'part_id' => $p->id, 'name' => $p->name,
            'sku' => $p->sku, 'unit' => $p->unit, 'qty' => '1',
            'rate' => rtrim(rtrim(number_format((float) $p->selling_price, 2, '.', ''), '0'), '.'),
        ];
        $this->partSearch = '';
    }

    /** Totals of the form as typed, to show before saving. */
    public function editTotals(): array
    {
        $sub = 0;
        foreach ($this->lines as $l) {
            $sub += max(0, (float) $l['qty']) * max(0, (float) $l['rate']);
        }
        $sub = round($sub, 2);
        $discount = round(max(0, (float) $this->editDiscount), 2);
        $taxRate = (float) ($this->invoice->items()->value('tax_rate') ?? 0);
        $total = round($sub - $discount + ($sub - $discount) * $taxRate / 100, 2);
        $paid = round((float) $this->invoice->payments()->sum('amount'), 2);

        return ['subtotal' => $sub, 'total' => $total, 'paid' => $paid, 'diff' => round($total - (float) $this->invoice->grand_total, 2),
            'refund' => max(0, round($paid - $total, 2)),
            'collect' => ! $this->invoice->customer_id ? max(0, round(($total - $paid) - max(0, (float) $this->invoice->balance), 2)) : 0];
    }

    public function saveEdit(\App\Services\SalesManager $sales): void
    {
        abort_unless(auth()->user()->allows('sales.edit'), 403);
        $this->validate([
            'lines'          => 'required|array|min:1',
            'lines.*.qty'    => 'required|numeric|min:0.01|max:100000',
            'lines.*.rate'   => 'required|numeric|min:0|max:1000000000',
            'editDiscount'   => 'nullable|numeric|min:0',
            'editReason'     => 'required|string|max:200',
            'editMode'       => 'required|string|max:40',
        ], [], ['lines.*.qty' => 'quantity', 'lines.*.rate' => 'price', 'editReason' => 'reason', 'editMode' => 'payment method']);
        if (! auth()->user()->allows('price.edit')) {
            $old = $this->invoice->items()->pluck('rate', 'id');
            foreach ($this->lines as $l) {
                $was = $l['item_id'] ? (float) ($old[$l['item_id']] ?? -1) : (float) \App\Models\Part::whereKey($l['part_id'])->value('selling_price');
                if (abs($was - (float) $l['rate']) > 0.001) {
                    $this->addError('lines', 'You may change quantities, but not prices. Ask a manager to change a price.');

                    return;
                }
            }
        }
        try {
            $r = $sales->editCounterSale($this->invoice, $this->lines, [
                'discount' => (float) $this->editDiscount, 'reason' => $this->editReason, 'mode' => $this->editMode,
            ]);
        } catch (\App\Exceptions\BusinessRuleException $e) {
            $this->addError('lines', $e->getMessage());

            return;
        }
        $this->editing = false;
        $this->lines = [];
        $this->invoice->refresh();
        $msg = 'Sale '.$this->invoice->number.' updated.';
        if ($r['refund'] > 0) {
            $msg .= ' Give the customer back '.money($r['refund']).'.';
        } elseif ($r['collected'] > 0) {
            $msg .= ' Collected '.money($r['collected']).' extra.';
        }
        $this->dispatch('toast', message: $msg, type: 'success');
    }

    #[On('payment-saved')]
    public function refreshSale(): void
    {
        $this->invoice->refresh();
    }

    public function render()
    {
        $inv = $this->invoice->load([
            'items.part:id,sku,name,brand,unit,oem_no',
            'payments' => fn ($q) => $q->orderBy('date')->orderBy('id'),
            'payments.creator:id,name', 'payments.reversal:id,reverses_id,number',
            'customer', 'creator:id,name', 'jobCard.vehicle', 'returns.items',
        ]);
        $returned = [];
        foreach ($inv->returns as $r) {
            foreach ($r->items as $ri) {
                $returned[$ri->part_id] = ($returned[$ri->part_id] ?? 0) + (float) $ri->qty;
            }
        }

        $results = collect();
        if ($this->editing && mb_strlen(trim($this->partSearch)) >= 2) {
            $results = \App\Models\Part::active()->search($this->partSearch)->orderBy('name')->limit(8)
                ->get(['id', 'sku', 'name', 'brand', 'unit', 'oem_no', 'selling_price', 'stock_qty', 'sourced']);
        }

        return view('livewire.sales.show', [
            'results'  => $results,
            'totals'   => $this->editing ? $this->editTotals() : null,
            'canEdit'  => auth()->user()->allows('sales.edit') && ! app(\App\Services\SalesManager::class)->editBlocker($inv),
            'modes'    => list_options('payment_mode'),
            'inv'      => $inv,
            'order'    => Order::where('invoice_id', $inv->id)->first(),
            'returned' => $returned,
            'canManage'=> auth()->user()->allows('sales.manage'),
            'canEditPayments' => \App\Services\JobCardManager::canEditPayments(),
            'canReturn'=> auth()->user()->allows('returns'),
            'canPay'   => auth()->user()->allows('sales.view'),
        ])->title(($inv->isCounter() ? 'Sale ' : 'Invoice ').$inv->number);
    }
}
