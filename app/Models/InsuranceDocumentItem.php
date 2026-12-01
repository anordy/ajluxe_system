<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InsuranceDocumentItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['insurance_document_id', 'position', 'description', 'qty', 'rate', 'cost', 'amount'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:2', 'rate' => 'decimal:2', 'cost' => 'decimal:2', 'amount' => 'decimal:2'];
    }

    public function qtyLabel(): string
    {
        return rtrim(rtrim(number_format((float) $this->qty, 2, '.', ''), '0'), '.');
    }
}
