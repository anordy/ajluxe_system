<?php

namespace App\Http\Controllers;

use App\Models\InsuranceAttachment;
use App\Models\InsuranceDocument;
use Illuminate\Support\Facades\Storage;

/**
 * Insurance claim files and share links. Staff open files from the claim page; the insurer opens
 * the printed tax invoice, the satisfaction note and uploaded files through signed links (no login).
 */
class InsuranceFileController extends Controller
{
    /** Staff: open an uploaded file. */
    public function show(InsuranceAttachment $attachment)
    {
        abort_unless(auth()->user()?->allows('insurance'), 403);

        return $this->stream($attachment);
    }

    /** Share link: an uploaded file. */
    public function shared(InsuranceAttachment $attachment)
    {
        return $this->stream($attachment);
    }

    /** Share link: the printed document (invoice / proforma) or the satisfaction note. */
    public function sharedPrint(InsuranceDocument $doc, string $what)
    {
        abort_if($doc->status === 'cancelled', 410, 'This document was cancelled.');
        $doc->load(['items', 'proforma']);

        return match ($what) {
            'invoice' => view('print.insurance', ['doc' => $doc, 'public' => true]),
            'note'    => view('print.insurance-note', ['doc' => $doc, 'public' => true]),
            default   => abort(404),
        };
    }

    private function stream(InsuranceAttachment $a)
    {
        abort_unless(Storage::disk('local')->exists($a->path), 404);

        return Storage::disk('local')->response($a->path, $a->original_name, ['Content-Type' => $a->mime ?: 'application/octet-stream']);
    }
}
