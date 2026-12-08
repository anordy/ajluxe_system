<?php

namespace App\Http\Controllers;

use App\Models\InsuranceAttachment;
use Illuminate\Support\Facades\Storage;

/** Insurance claim files: opened only by logged-in staff (they are sent to the insurer as files, never as links). */
class InsuranceFileController extends Controller
{
    /** Staff: open an uploaded file. */
    public function show(InsuranceAttachment $attachment)
    {
        abort_unless(auth()->user()?->allows('insurance'), 403);

        return $this->stream($attachment);
    }


    private function stream(InsuranceAttachment $a)
    {
        abort_unless(Storage::disk('local')->exists($a->path), 404);

        return Storage::disk('local')->response($a->path, $a->original_name, ['Content-Type' => $a->mime ?: 'application/octet-stream']);
    }
}
