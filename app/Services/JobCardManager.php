<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\JobCard;
use App\Models\JobCardItem;
use App\Models\JobStatusHistory;
use App\Models\Part;
use App\Models\Payment;
use App\Models\Service;
use App\Models\User;
use App\Models\StockMovement;
use App\Support\Audit;
use App\Support\Numbering;
use Illuminate\Support\Facades\DB;

/**
 * All garage rules live here so every screen behaves the same:
 *  - parts used on a job come out of stock immediately (and go back if removed / job cancelled)
 *  - totals are always recalculated on the server
 *  - a job needs items before "Ready for Delivery", and an invoice before "Delivered"
 *  - once invoiced, items are locked; advances are carried onto the invoice
 */
class JobCardManager
{
    // ------------------------------------------------------------------ create

    public function create(array $data, ?float $advance = null, ?string $advanceMode = null, ?string $advanceRef = null): JobCard
    {
        return DB::transaction(function () use ($data, $advance, $advanceMode, $advanceRef) {
            $job = JobCard::create($data + [
                'number'      => Numbering::next('job_card'),
                'status'      => JobCard::OPEN,
                'received_at' => now(),
                'tax_rate'    => (float) setting('default_tax_rate', 0),
                'created_by'  => auth()->id(),
            ]);
            $this->log($job, null, JobCard::OPEN, 'Job card opened');
            if ((float) $job->labour_charge > 0) {
                $this->recalc($job);
            }

            if ($advance && $advance > 0) {
                $this->recordPayment($job, null, $advance, $advanceMode ?: 'Cash', $advanceRef, 'Advance');
            }
            Audit::log('Job Cards', 'CREATE', $job->number, 'Vehicle: '.$job->vehicle?->reg_no);

            return $job;
        });
    }

    // ------------------------------------------------------------------ items

    /**
     * Add a line. $line = [type, service_id?, part_id?, description, qty, rate, cost?]
     * Parts are for reference only: they do not move stock. The spare-parts shop sells them to the
     * garage at the POS ("Order came from: Garage"), so stock comes out once, there.
     */
    public function addItem(JobCard $job, array $line): JobCardItem
    {
        $this->assertEditable($job);

        return DB::transaction(function () use ($job, $line) {
            $qty = round((float) $line['qty'], 2);
            if ($qty <= 0) {
                throw new BusinessRuleException('Quantity must be more than 0.');
            }
            $rate = max(0, round((float) $line['rate'], 2));
            $cost = max(0, round((float) ($line['cost'] ?? 0), 2));

            $stockCost = null;
            if ($line['type'] === 'part') {
                $part = Part::findOrFail($line['part_id']);
                $part->assertPriceAllowed($rate);
                // garage cost = what the spare-parts shop charges (its selling price)
                if (! isset($line['cost'])) {
                    $cost = round($qty * (float) $part->selling_price, 2);
                }
            }

            $item = $job->items()->create([
                'type'        => $line['type'],
                'service_id'  => $line['type'] === 'service' ? ($line['service_id'] ?? null) : null,
                'part_id'     => $line['type'] === 'part' ? $line['part_id'] : null,
                'description' => trim($line['description']),
                'qty'         => $qty,
                'rate'        => $rate,
                'amount'      => round($qty * $rate, 2),
                'cost'        => $cost,
                'stock_cost'  => $stockCost,
                'took_stock'  => false,
            ]);
            $this->recalc($job);
            Audit::log('Job Cards', 'ADD ITEM', $job->number, $item->description.' × '.$qty);

            return $item;
        });
    }

    public function updateItem(JobCardItem $item, array $changes): JobCardItem
    {
        $job = $item->jobCard;
        $this->assertEditable($job);

        return DB::transaction(function () use ($item, $job, $changes) {
            $qty = round((float) ($changes['qty'] ?? $item->qty), 2);
            if ($qty <= 0) {
                throw new BusinessRuleException('Quantity must be more than 0.');
            }
            $diff = round($qty - (float) $item->qty, 2);
            $rate = max(0, round((float) ($changes['rate'] ?? $item->rate), 2));
            $stockCost = $item->stock_cost;
            if ($item->type === 'part') {
                $part = Part::withTrashed()->findOrFail($item->part_id);
                $part->assertPriceAllowed($rate);
                // only lines from before parts became reference-only still move stock
                if ($diff != 0.0 && $item->took_stock) {
                    $diff > 0 ? $this->takeStock($job, $part, $diff) : $this->returnStock($job, $part, -$diff, 'Quantity reduced');
                    $unit = (float) $item->qty > 0 && $item->stock_cost !== null ? (float) $item->stock_cost / (float) $item->qty : (float) $part->purchase_price;
                    $stockCost = round($unit * $qty, 2);
                }
            }
            $item->update([
                'description' => trim($changes['description'] ?? $item->description),
                'qty'         => $qty,
                'rate'        => $rate,
                'amount'      => round($qty * $rate, 2),
                'cost'        => max(0, round((float) ($changes['cost'] ?? $item->cost), 2)),
                'stock_cost'  => $stockCost,
            ]);
            $this->recalc($job);

            return $item;
        });
    }

    public function removeItem(JobCardItem $item): void
    {
        $job = $item->jobCard;
        $this->assertEditable($job);

        DB::transaction(function () use ($item, $job) {
            if ($item->type === 'part' && $item->part_id && $item->took_stock) {
                $this->returnStock($job, Part::withTrashed()->findOrFail($item->part_id), (float) $item->qty, 'Removed from job');
            }
            $item->delete();
            $this->recalc($job);
            Audit::log('Job Cards', 'REMOVE ITEM', $job->number, $item->description);
        });
    }

    /** Discount and tax are both percentages (0–100). */
    /** Discount %, tax % and the labour charge (one amount, printed on its own line in the totals). */
    public function setDiscountAndTax(JobCard $job, float $discountRate, float $taxRate, ?float $labourCharge = null): void
    {
        $this->assertEditable($job);
        if ($discountRate < 0 || $discountRate > 100 || $taxRate < 0 || $taxRate > 100) {
            throw new BusinessRuleException('Discount and tax must be between 0% and 100%.');
        }
        if ($labourCharge !== null && $labourCharge < 0) {
            throw new BusinessRuleException('The labour charge cannot be below 0.');
        }
        DB::transaction(function () use ($job, $discountRate, $taxRate, $labourCharge) {
            $before = (float) $job->labour_charge;
            $job->forceFill(['discount_rate' => round($discountRate, 2), 'tax_rate' => round($taxRate, 2)]
                + ($labourCharge !== null ? ['labour_charge' => round($labourCharge, 2)] : []))->save();
            $this->recalc($job);
            if ($labourCharge !== null && abs($before - $labourCharge) > 0.009) {
                Audit::log('Job Cards', 'UPDATE', $job->number, 'Labour charge '.money($before).' → '.money($labourCharge));
            }
        });
    }

    public function recalc(JobCard $job): void
    {
        // subtotal = the lines + the labour charge
        $subtotal = round((float) $job->items()->sum('amount') + (float) $job->labour_charge, 2);
        $discount = round($subtotal * (float) $job->discount_rate / 100, 2);
        $taxable = max(0, $subtotal - $discount);
        $tax = round($taxable * (float) $job->tax_rate / 100, 2);
        $job->forceFill([
            'subtotal'    => $subtotal,
            'discount'    => $discount,
            'tax_amount'  => $tax,
            'grand_total' => round($taxable + $tax, 2),
        ])->save();
        $this->syncInvoice($job);
    }

    /**
     * A job card edited after its invoice was made: the invoice follows it (lines and totals).
     * The new total may drop below what was already paid: the invoice then shows as overpaid.
     */
    private function syncInvoice(JobCard $job): void
    {
        $invoice = $job->invoice()->lockForUpdate()->first();
        if (! $invoice) {
            return;
        }
        $before = (float) $invoice->grand_total;
        $invoice->items()->delete();
        foreach ($job->items()->get() as $item) {
            InvoiceItem::create([
                'invoice_id' => $invoice->id, 'part_id' => $item->part_id, 'service_id' => $item->service_id,
                'description' => $item->description, 'qty' => $item->qty, 'rate' => $item->rate, 'tax_rate' => $job->tax_rate,
                'amount' => $item->amount, 'cost' => $item->cost, 'stock_cost' => $item->stock_cost,
            ]);
        }
        $this->addLabourChargeLine($invoice, $job);
        $invoice->forceFill([
            'subtotal' => $job->subtotal, 'discount' => $job->discount, 'tax_amount' => $job->tax_amount, 'grand_total' => $job->grand_total,
        ])->save();
        $invoice->refreshPaid();
        if (abs($before - (float) $job->grand_total) > 0.009) {
            Audit::log('Invoices', 'UPDATE', $invoice->number, 'Job '.$job->number.' edited after invoicing: '.money($before).' → '.money($job->grand_total));
        }
    }

    /** The job's labour charge as one invoice line, so reports count it as labour (prints in the totals). */
    private function addLabourChargeLine(Invoice $invoice, JobCard $job): void
    {
        $amount = (float) $job->labour_charge;
        if ($amount > 0) {
            InvoiceItem::create([
                'invoice_id' => $invoice->id, 'is_labour_charge' => true, 'description' => 'Labour charge',
                'qty' => 1, 'rate' => $amount, 'tax_rate' => $job->tax_rate, 'amount' => $amount, 'cost' => 0,
            ]);
        }
    }

    // ------------------------------------------------------------------ status

    public function changeStatus(JobCard $job, string $to, ?string $note = null): void
    {
        if ($job->status === $to) {
            return;
        }
        if ($to === JobCard::CANCELLED) {
            $this->cancel($job, $note);

            return;
        }
        if ($job->isClosed()) {
            throw new BusinessRuleException('This job card is closed and cannot change status.');
        }
        if (! in_array($to, array_merge(JobCard::STATUSES, [JobCard::CANCELLED]), true)) {
            throw new BusinessRuleException('Unknown status.');
        }
        if (in_array($to, [JobCard::READY, JobCard::DELIVERED], true) && ! $job->items()->exists()) {
            throw new BusinessRuleException("Add at least one service or part before moving the job to \"{$to}\".");
        }
        if ($to === JobCard::DELIVERED && ! $job->isInvoiced()) {
            throw new BusinessRuleException('Generate the invoice before marking the vehicle as delivered.');
        }
        DB::transaction(function () use ($job, $to, $note) {
            $from = $job->status;
            $job->forceFill(['status' => $to, 'delivered_at' => $to === JobCard::DELIVERED ? now() : $job->delivered_at])->save();
            $this->log($job, $from, $to, $note);
            Audit::log('Job Cards', 'STATUS', $job->number, "{$from} → {$to}");
        });
    }

    /** Whether cancelling this job needs the admin or a manager (it has an invoice, money or was delivered). */
    public static function cancelNeedsManager(JobCard $job): bool
    {
        return $job->isInvoiced() || $job->isClosed() || $job->payments()->exists();
    }

    /**
     * Cancel a job card. Nothing is deleted: the job, its items, invoice and payments stay on record.
     * Its invoice is marked cancelled, money received is taken off with a minus entry (so cash stays right),
     * and parts go back to stock unless $returnParts is false (e.g. they were really fitted).
     */
    public function cancel(JobCard $job, ?string $note, bool $returnParts = true): void
    {
        if ($job->status === JobCard::CANCELLED) {
            throw new BusinessRuleException('This job card is already cancelled.');
        }
        if (self::cancelNeedsManager($job) && ! self::canEditPayments()) {
            throw new BusinessRuleException('This job card has an invoice or payments. Only the admin or a manager can cancel it.');
        }
        $note = trim((string) $note) ?: 'Job cancelled';
        DB::transaction(function () use ($job, $note, $returnParts) {
            $parts = $job->items()->where('type', 'part')->where('took_stock', true)->get();   // only lines that took stock
            if ($returnParts) {
                foreach ($parts as $item) {
                    $this->returnStock($job, Part::withTrashed()->findOrFail($item->part_id), (float) $item->qty, 'Job cancelled');
                }
            }
            $taken = 0.0;
            $invoice = $job->invoice()->lockForUpdate()->first();
            $payments = Payment::where(fn ($q) => $q->where('job_card_id', $job->id)->when($invoice, fn ($q) => $q->orWhere('invoice_id', $invoice->id)))
                ->where('amount', '>', 0)->whereNull('reverses_id')->whereDoesntHave('reversal')->get();
            foreach ($payments as $p) {
                Payment::create([
                    'number' => $p->number.'-U', 'invoice_id' => $p->invoice_id, 'reverses_id' => $p->id, 'job_card_id' => $p->job_card_id,
                    'customer_id' => $p->customer_id, 'date' => now()->toDateString(), 'amount' => -1 * (float) $p->amount,
                    'mode' => $p->mode, 'reference' => $p->reference, 'note' => 'Job card cancelled: '.$note, 'created_by' => auth()->id(),
                ]);
                $taken += (float) $p->amount;
            }
            if ($invoice && $invoice->status !== Invoice::CANCELLED) {
                $invoice->forceFill(['status' => Invoice::CANCELLED, 'paid' => 0, 'balance' => 0, 'void_reason' => 'Job card cancelled: '.$note])->save();
                Audit::log('Invoices', 'CANCEL', $invoice->number, 'Job '.$job->number.' cancelled: '.$note);
            }
            $from = $job->status;
            $job->forceFill(['status' => JobCard::CANCELLED])->save();
            $details = $note.($taken > 0 ? ' · '.money($taken).' taken off' : '')
                .($parts->isNotEmpty() ? ($returnParts ? ' · parts back to stock' : ' · parts NOT returned to stock') : '');
            $this->log($job, $from, JobCard::CANCELLED, $details);
            Audit::log('Job Cards', 'CANCEL', $job->number, $details);
        });
    }

    // ------------------------------------------------------------------ invoice & payments

    public function generateInvoice(JobCard $job): Invoice
    {
        if ($job->status === JobCard::CANCELLED) {
            throw new BusinessRuleException('A cancelled job cannot be invoiced.');
        }
        if ($job->isInvoiced()) {
            throw new BusinessRuleException('This job card already has an invoice.');
        }
        if (! $job->items()->exists() && (float) $job->labour_charge <= 0) {
            throw new BusinessRuleException('Add at least one service or part (or a labour charge) before generating the invoice.');
        }

        return DB::transaction(function () use ($job) {
            $this->recalc($job);
            $job->refresh();

            $invoice = Invoice::create([
                'number'      => Numbering::next('invoice'),
                'type'        => 'garage',
                'job_card_id' => $job->id,
                'customer_id' => $job->customer_id,
                'date'        => now()->toDateString(),
                'subtotal'    => $job->subtotal,
                'discount'    => $job->discount,
                'tax_amount'  => $job->tax_amount,
                'grand_total' => $job->grand_total,
                'balance'     => $job->grand_total,
                'status'      => Invoice::UNPAID,
                'created_by'  => auth()->id(),
            ]);

            foreach ($job->items as $item) {
                InvoiceItem::create([
                    'invoice_id'  => $invoice->id,
                    'part_id'     => $item->part_id,
                    'service_id'  => $item->service_id,
                    'description' => $item->description,
                    'qty'         => $item->qty,
                    'rate'        => $item->rate,
                    'tax_rate'    => $job->tax_rate,
                    'amount'      => $item->amount,
                    'cost'        => $item->cost,
                    'stock_cost'  => $item->stock_cost,
                ]);
            }
            $this->addLabourChargeLine($invoice, $job);

            // advances paid on the job card now count towards this invoice
            Payment::where('job_card_id', $job->id)->whereNull('invoice_id')->update(['invoice_id' => $invoice->id]);
            $invoice->refreshPaid();

            $this->log($job, $job->status, $job->status, 'Invoice '.$invoice->number.' generated');
            Audit::log('Invoices', 'CREATE', $invoice->number, 'Job '.$job->number.' — '.money($invoice->grand_total));

            return $invoice;
        });
    }

    /** Advance on a job card ($invoice null) or payment on an invoice. */
    public function recordPayment(?JobCard $job, ?Invoice $invoice, float $amount, string $mode, ?string $reference = null, ?string $note = null): Payment
    {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw new BusinessRuleException('Enter an amount greater than 0.');
        }
        if ($invoice) {
            if ($invoice->status === Invoice::CANCELLED) {
                throw new BusinessRuleException('This invoice is cancelled.');
            }
            // paying more than the balance is allowed (the invoice shows it as overpaid)
            $job ??= $invoice->jobCard;
        }

        return DB::transaction(function () use ($job, $invoice, $amount, $mode, $reference, $note) {
            $payment = Payment::create([
                'number'      => Numbering::next('receipt'),
                'invoice_id'  => $invoice?->id,
                'job_card_id' => $job?->id,
                'customer_id' => $invoice?->customer_id ?? $job?->customer_id,
                'date'        => now()->toDateString(),
                'amount'      => $amount,
                'mode'        => $mode,
                'reference'   => $reference ?: null,
                'note'        => $note,
                'created_by'  => auth()->id(),
            ]);
            $invoice?->refreshPaid();
            Audit::log('Payments', 'CREATE', $payment->number, money($amount).' '.$mode.($invoice ? ' on '.$invoice->number : ' advance on '.$job?->number));

            return $payment;
        });
    }

    /**
     * Undo a payment entered by mistake. Nothing is deleted: a matching minus entry is
     * added (so the day's cash and the audit trail stay honest) and the invoice goes
     * back to unpaid / part paid.
     */
    public function reversePayment(Payment $payment, string $reason): Payment
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new BusinessRuleException('Say why the payment is being undone.');
        }
        if ((float) $payment->amount <= 0 || $payment->reverses_id) {
            throw new BusinessRuleException('This entry is itself a refund or an undo, so it cannot be undone.');
        }
        if ($payment->reversal()->exists()) {
            throw new BusinessRuleException("Payment {$payment->number} was already undone.");
        }
        $invoice = $payment->invoice;
        if ($invoice?->status === Invoice::CANCELLED) {
            throw new BusinessRuleException('This sale is cancelled, so its payments cannot be changed.');
        }

        return DB::transaction(function () use ($payment, $invoice, $reason) {
            $undo = Payment::create([
                'number'      => $payment->number.'-U',
                'invoice_id'  => $payment->invoice_id,
                'reverses_id' => $payment->id,
                'job_card_id' => $payment->job_card_id,
                'customer_id' => $payment->customer_id,
                'date'        => now()->toDateString(),
                'amount'      => -1 * (float) $payment->amount,
                'mode'        => $payment->mode,
                'reference'   => $payment->reference,
                'note'        => 'Undo of '.$payment->number.': '.$reason,
                'created_by'  => auth()->id(),
            ]);
            $invoice?->refreshPaid();
            Audit::log('Payments', 'REVERSE', $payment->number, money($payment->amount).' undone'.($invoice ? ' on '.$invoice->number : '').'. Reason: '.$reason);

            return $undo;
        });
    }

    /** Only the admin and managers may change the amount of a payment already recorded. */
    public static function canEditPayments(): bool
    {
        return (bool) auth()->user()?->hasRole(User::ADMIN, User::MANAGER);
    }

    /**
     * Change the amount of a payment recorded wrongly, e.g. marked fully paid when only an advance came in.
     * The amount can go down or up (more than the total is allowed). The change and the reason are kept.
     */
    public function editPayment(Payment $payment, float $amount, string $reason): Payment
    {
        if (! self::canEditPayments()) {
            throw new BusinessRuleException('Only the admin or a manager can change a payment.');
        }
        $amount = round($amount, 2);
        $reason = trim($reason);
        if ($amount <= 0) {
            throw new BusinessRuleException('Enter an amount greater than 0. To remove the whole payment, undo it instead.');
        }
        if ($reason === '') {
            throw new BusinessRuleException('Say why the amount is being changed.');
        }
        if ((float) $payment->amount <= 0 || $payment->reverses_id || $payment->reversal()->exists()) {
            throw new BusinessRuleException('This payment was undone or is an undo, so it cannot be changed.');
        }
        if ($payment->invoice?->status === Invoice::CANCELLED) {
            throw new BusinessRuleException('This invoice is cancelled, so its payments cannot be changed.');
        }
        $before = (float) $payment->amount;
        if (abs($before - $amount) < 0.009) {
            return $payment;
        }

        return DB::transaction(function () use ($payment, $amount, $reason, $before) {
            $payment->update([
                'amount' => $amount,
                'note'   => trim(($payment->note ? $payment->note.' · ' : '').'changed from '.money($before).': '.$reason),
            ]);
            $payment->invoice?->refreshPaid();
            Audit::log('Payments', 'EDIT', $payment->number, money($before).' → '.money($amount)
                .($payment->invoice ? ' on '.$payment->invoice->number : ' advance on '.$payment->jobCard?->number).'. Reason: '.$reason);

            return $payment;
        });
    }

    // ------------------------------------------------------------------ helpers

    /**
     * Open jobs can be changed by anyone who prices jobs. Once invoiced or delivered, only someone allowed to
     * edit sales (managers) can change it, and the invoice follows. Cancelled jobs are never changed.
     */
    private function assertEditable(JobCard $job): void
    {
        if ($job->status === JobCard::CANCELLED) {
            throw new BusinessRuleException('This job card is cancelled and cannot be changed.');
        }
        if (($job->isClosed() || $job->isInvoiced()) && ! auth()->user()?->allows('sales.edit')) {
            throw new BusinessRuleException('This job card is already '.($job->isInvoiced() ? 'invoiced' : 'delivered').'. Ask a manager to change it.');
        }
    }

    private function takeStock(JobCard $job, Part $part, float $qty): void
    {
        $available = (float) Part::whereKey($part->id)->value('stock_qty');
        if ($qty > $available + 0.0001) {
            $have = rtrim(rtrim(number_format($available, 2), '0'), '.');
            throw new BusinessRuleException("Not enough stock for {$part->name}: only {$have} {$part->unit} available.");
        }
        StockMovement::record($part, 'job', out: $qty, unitCost: (float) $part->purchase_price, reference: $job, referenceNo: $job->number);
    }

    private function returnStock(JobCard $job, Part $part, float $qty, string $note): void
    {
        StockMovement::record($part, 'job', in: $qty, unitCost: (float) $part->purchase_price, reference: $job, referenceNo: $job->number, note: $note);
    }

    private function log(JobCard $job, ?string $from, string $to, ?string $note = null): void
    {
        JobStatusHistory::create(['job_card_id' => $job->id, 'from_status' => $from, 'to_status' => $to, 'note' => $note, 'user_id' => auth()->id()]);
    }
}
