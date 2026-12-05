<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\URL;

/** A file kept with an insurance claim. Stored privately; opened by staff, or by the insurer through a share link. */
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

    /** A link the insurer can open without logging in (expires). */
    public function shareUrl(int $days = 30): string
    {
        return URL::temporarySignedRoute('share.insurance-file', now()->addDays($days), ['attachment' => $this->id]);
    }
}
