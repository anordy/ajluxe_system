<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A file kept with an insurance claim. Stored privately and opened only by logged-in staff; sent to the insurer as a file. */
class InsuranceAttachment extends Model
{
    public const KINDS = [
        'efd'         => 'EFD receipt',
        'signed_note' => 'Signed satisfaction note',
        'approval'    => 'Insurer approval',
        'other'       => 'Other document',
    ];

    protected $fillable = ['insurance_document_id', 'kind', 'path', 'original_name', 'mime', 'size', 'uploaded_by'];

    public function document(): BelongsTo
    {
        return $this->belongsTo(InsuranceDocument::class, 'insurance_document_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function label(): string
    {
        return self::KINDS[$this->kind] ?? 'Document';
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime, 'image/');
    }

}
