<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** A proforma invoice or tax invoice for an insurance company (see the migration). */
class InsuranceDocument extends Model
{
    public const PROFORMA = 'proforma';
    public const INVOICE = 'invoice';

    public const STATUSES = [
        'draft'     => 'Draft',
        'sent'      => 'Sent to insurer',
        'approved'  => 'Approved',
        'rejected'  => 'Rejected',
        'invoiced'  => 'Tax invoice made',
        'unpaid'    => 'Not paid',
        'part_paid' => 'Part paid',
        'paid'      => 'Paid',
        'cancelled' => 'Cancelled',
    ];

    public const BADGES = [
        'draft' => 'badge-gray', 'sent' => 'badge-amber', 'approved' => 'badge-green', 'rejected' => 'badge-red',
        'invoiced' => 'badge-blue', 'unpaid' => 'badge-red', 'part_paid' => 'badge-amber', 'paid' => 'badge-green', 'cancelled' => 'badge-gray',
    ];

    protected $fillable = [
        'type', 'number', 'date', 'status', 'proforma_id', 'insurer_customer_id', 'insurer_name', 'insurer_address', 'insurer_tin', 'insurer_vrn', 'contact_name', 'contact_phone', 'contact_email', 'claim_no', 'policy_no', 'accident_date',
        'insured_name', 'insured_phone', 'vehicle_reg', 'vehicle', 'chassis_no', 'materials_total', 'labour_charge', 'labour_cost', 'vat_rate',
        'vat_amount', 'grand_total', 'cost_total', 'paid_amount', 'paid_on', 'payment_ref', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date', 'accident_date' => 'date', 'paid_on' => 'date', 'materials_total' => 'decimal:2', 'labour_charge' => 'decimal:2',
            'vat_rate' => 'decimal:2', 'vat_amount' => 'decimal:2', 'grand_total' => 'decimal:2', 'paid_amount' => 'decimal:2',
            'labour_cost' => 'decimal:2', 'cost_total' => 'decimal:2',
        ];
    }

    /** Who may see what we paid and the profit (never printed). */
    public static function canSeeCost(): bool
    {
        $u = auth()->user();

        return (bool) $u && ($u->allows('dashboard.money') || $u->allows('job_cards.manage'));
    }

    /** Profit = what the insurer pays before VAT, less what we paid. */
    public function profit(): float
    {
        return round((float) $this->grand_total - (float) $this->vat_amount - (float) $this->cost_total, 2);
    }

    /** The claim this document belongs to: its proforma, or itself (a proforma, or a tax invoice made without one). */
    public function caseRoot(): self
    {
        return $this->proforma_id && $this->proforma ? $this->proforma : $this;
    }

    /** Files kept with the claim (stored on the claim's root document). */
    public function attachments(): HasMany
    {
        return $this->hasMany(InsuranceAttachment::class)->latest('id');
    }

    /** Links the insurer can open without logging in: the printed tax invoice / proforma, or the blank satisfaction note. */
    public function shareUrl(string $what = 'invoice', int $days = 30): string
    {
        return \Illuminate\Support\Facades\URL::temporarySignedRoute('share.insurance', now()->addDays($days), ['doc' => $this->id, 'what' => $what]);
    }

    /** Record money received from the insurer on a tax invoice. */
    public function recordPayment(float $amount, string $date, ?string $ref): void
    {
        $paid = round((float) $this->paid_amount + $amount, 2);
        $this->update([
            'paid_amount' => $paid, 'paid_on' => $date,
            'payment_ref' => trim(collect([$this->payment_ref, $ref])->filter()->implode(' · ')) ?: null,
            'status' => $paid >= (float) $this->grand_total - 0.009 ? 'paid' : 'part_paid',
        ]);
        \App\Support\Audit::log('Insurance', 'PAYMENT', $this->number, money($amount).' '.$ref);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InsuranceDocumentItem::class)->orderBy('position')->orderBy('id');
    }

    public function proforma(): BelongsTo
    {
        return $this->belongsTo(self::class, 'proforma_id');
    }

    public function taxInvoice(): HasOne
    {
        return $this->hasOne(self::class, 'proforma_id')->where('status', '!=', 'cancelled');
    }

    public function insurer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'insurer_customer_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isProforma(): bool
    {
        return $this->type === self::PROFORMA;
    }

    public function balance(): float
    {
        return max(0, round((float) $this->grand_total - (float) $this->paid_amount, 2));
    }

    /** Work out the totals from the lines, labour and VAT %. */
    public static function totals(iterable $lines, float $labour, float $vatRate): array
    {
        $materials = 0;
        foreach ($lines as $l) {
            $materials += round(max(0, (float) $l['qty']) * max(0, (float) $l['rate']), 2);
        }
        $sub = round($materials + max(0, $labour), 2);
        $vat = round($sub * max(0, $vatRate) / 100, 2);

        return ['materials' => round($materials, 2), 'subtotal' => $sub, 'vat' => $vat, 'total' => round($sub + $vat, 2)];
    }
}
