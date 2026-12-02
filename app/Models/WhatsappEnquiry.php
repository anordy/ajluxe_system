<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A tap on "Order on WhatsApp" on the website: someone was about to message us about this part. */
class WhatsappEnquiry extends Model
{
    public const NEW = 'new';
    public const SOLD = 'sold';
    public const NO_SALE = 'no_sale';

    protected $fillable = ['part_id', 'part_name', 'qty', 'unit_price', 'shop_customer_id', 'visitor', 'status', 'invoice_id', 'handled_by', 'handled_at', 'note'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:2', 'unit_price' => 'decimal:2', 'handled_at' => 'datetime'];
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class)->withTrashed();
    }

    public function shopCustomer(): BelongsTo
    {
        return $this->belongsTo(ShopCustomer::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    /** Where a sale came from: key => label. Null / '' = walk-in at the counter. */
    public const SOURCES = [
        'whatsapp'  => 'WhatsApp',
        'phone'     => 'Phone call',
        'instagram' => 'Instagram',
        'facebook'  => 'Facebook',
        'referral'  => 'Mechanic / referral',
        'garage'    => 'Garage (job card)',
    ];
}
