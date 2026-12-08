<?php

namespace App\Livewire\Insurance;

use App\Models\InsuranceAttachment;
use App\Models\InsuranceDocument as Doc;
use App\Models\User;
use App\Support\Audit;
use App\Support\Phone;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * One insurance claim, start to end: proforma → approved → tax invoice → satisfaction note (print, then the
 * signed copy) → EFD receipt → send to the insurer → payment. Every document and file stays here as its history.
 */
#[Layout('components.layouts.app')]
#[Title('Insurance claim')]
class Show extends Component
{
    use WithFileUploads;

    public Doc $root;

    public string $uploadKind = 'efd';
    public $upload = null;

    /** what to send to the insurer */
    public array $send = ['invoice' => true, 'note' => false, 'signed_note' => true, 'efd' => true, 'approval' => false, 'other' => false];

    public string $contactName = '';
    public string $contactPhone = '';
    public string $contactEmail = '';

    public string $payAmount = '';
    public string $payDate = '';
    public string $payRef = '';

    public function mount(Doc $insurance): void
    {
        $this->root = $insurance->caseRoot();
        $this->payDate = today()->toDateString();
        $d = $this->invoice() ?? $this->root;
        $this->contactName = (string) ($d->contact_name ?? $this->root->contact_name ?? '');
        $this->contactPhone = (string) ($d->contact_phone ?? $this->root->contact_phone ?? $this->root->insurer?->phone ?? '');
        $this->contactEmail = (string) ($d->contact_email ?? $this->root->contact_email ?? $this->root->insurer?->email ?? '');
    }

    private function invoice(): ?Doc
    {
        return $this->root->isProforma() ? $this->root->taxInvoice : $this->root;
    }

    public function setStatus(string $status): void
    {
        abort_unless($this->root->isProforma() && in_array($status, ['sent', 'approved', 'rejected'], true)
            && ! in_array($this->root->status, ['invoiced', 'cancelled'], true), 422);
        $this->root->update(['status' => $status]);
        Audit::log('Insurance', 'STATUS', $this->root->number, Doc::STATUSES[$status]);
        $this->dispatch('toast', message: $this->root->number.' marked '.mb_strtolower(Doc::STATUSES[$status]).'.', type: 'success');
    }

    /** Who at the insurer gets the WhatsApp / email (kept on the proforma and the tax invoice). */
    public function saveContact(): void
    {
        $data = $this->validate([
            'contactName'  => 'nullable|string|max:120',
            'contactPhone' => 'nullable|string|max:30',
            'contactEmail' => 'nullable|email|max:150',
        ], [], ['contactName' => 'name', 'contactPhone' => 'phone', 'contactEmail' => 'email']);
        $set = ['contact_name' => trim($data['contactName']) ?: null, 'contact_phone' => trim($data['contactPhone']) ?: null, 'contact_email' => trim($data['contactEmail']) ?: null];
        $this->root->update($set);
        $this->invoice()?->update($set);
        $this->dispatch('toast', message: 'Contact person saved.', type: 'success');
    }

    // --------------------------------------------------------------- files

    public function saveUpload(): void
    {
        $this->validate([
            'uploadKind' => 'required|in:'.implode(',', array_keys(InsuranceAttachment::KINDS)),
            'upload'     => 'required|file|mimes:pdf,jpg,jpeg,png,webp,heic|max:10240',
        ], ['upload.max' => 'The file can be at most 10 MB.', 'upload.mimes' => 'Upload a PDF or a photo (JPG, PNG).'], ['upload' => 'file']);

        $path = $this->upload->store('insurance/'.$this->root->id, 'local');
        $a = $this->root->attachments()->create([
            'kind' => $this->uploadKind, 'path' => $path,
            'original_name' => mb_substr($this->upload->getClientOriginalName(), 0, 200),
            'mime' => $this->upload->getMimeType(), 'size' => (int) $this->upload->getSize(), 'uploaded_by' => auth()->id(),
        ]);
        Audit::log('Insurance', 'UPLOAD', $this->root->number, $a->label().': '.$a->original_name);
        $this->reset('upload');
        $this->send[$a->kind] = true;
        $this->dispatch('toast', message: $a->label().' uploaded.', type: 'success');
    }

    public function deleteAttachment(int $id): void
    {
        $a = $this->root->attachments()->findOrFail($id);
        abort_unless(auth()->user()->hasRole(User::ADMIN, User::MANAGER) || $a->uploaded_by === auth()->id(), 403);
        Storage::disk('local')->delete($a->path);
        $a->delete();
        Audit::log('Insurance', 'DELETE FILE', $this->root->number, $a->label().': '.$a->original_name);
        $this->dispatch('toast', message: $a->label().' removed.', type: 'success');
    }

    // --------------------------------------------------------------- payment

    public function savePay(): void
    {
        $inv = $this->invoice();
        abort_unless($inv && in_array($inv->status, ['unpaid', 'part_paid'], true), 422);
        $this->validate([
            'payAmount' => 'required|numeric|min:1|max:'.max(1, $inv->balance()),
            'payDate'   => 'required|date|before_or_equal:today',
            'payRef'    => 'nullable|string|max:100',
        ], [], ['payAmount' => 'amount', 'payDate' => 'date', 'payRef' => 'reference']);
        $inv->recordPayment((float) $this->payAmount, $this->payDate, trim($this->payRef) ?: null);
        $this->reset('payAmount', 'payRef');
        $this->dispatch('toast', message: 'Payment recorded on '.$inv->number.'.', type: 'success');
    }

    // --------------------------------------------------------------- send to the insurer

    /**
     * The files to send for what is ticked: [label, kind (page|file), url, file name]. Pages (tax invoice, blank note)
     * are turned into PDFs in the browser; uploaded files are sent as they are. Nothing is sent as a link.
     */
    public function shareItems(): array
    {
        $inv = $this->invoice();
        $doc = $inv ?? $this->root;
        $plate = trim(preg_replace('/[^A-Za-z0-9 ]+/', '', (string) $doc->vehicle_reg));
        $out = [];
        if ($this->send['invoice'] ?? false) {
            $out[] = [($inv ? 'Tax invoice ' : 'Proforma invoice ').$doc->number, 'page', route('print.insurance', $doc).'?noprint', $doc->number.' '.$plate.'.pdf'];
        }
        foreach (['signed_note', 'efd', 'approval', 'other'] as $kind) {
            if ($this->send[$kind] ?? false) {
                foreach ($this->root->attachments->where('kind', $kind)->values() as $i => $f) {
                    $ext = pathinfo($f->original_name, PATHINFO_EXTENSION) ?: 'pdf';
                    $out[] = [$f->label(), 'file', route('insurance.file', $f), $f->label().($i ? ' '.($i + 1) : '').' '.$plate.'.'.$ext];
                }
            }
        }
        if ($this->send['note'] ?? false) {
            $out[] = ['Repairs satisfaction note (blank)', 'page', route('print.insurance-note', $doc).'?noprint', 'Satisfaction note '.$plate.'.pdf'];
        }

        return $out;
    }

    public function shareMessage(): string
    {
        $doc = $this->invoice() ?? $this->root;
        $lines = ['Dear '.(trim($this->contactName) !== '' ? trim($this->contactName).' ('.$doc->insurer_name.')' : $doc->insurer_name).',', '',
            'Please find attached the documents for vehicle '.$doc->vehicle_reg.($doc->vehicle ? ' ('.$doc->vehicle.')' : '')
            .($doc->claim_no ? ', claim no. '.$doc->claim_no : '').($doc->insured_name ? ', insured '.$doc->insured_name : '').':', ''];
        foreach ($this->shareItems() as [$label]) {
            $lines[] = '• '.$label;
        }
        if ($this->invoice() && $this->invoice()->balance() > 0) {
            $lines[] = '';
            $lines[] = 'Amount due: '.money($this->invoice()->balance()).'.';
        }
        $lines[] = '';
        $lines[] = 'Kind regards,';
        $lines[] = setting('business_name').' · '.collect([setting('phone'), setting('phone2')])->filter()->implode(' / ');

        return implode("\n", $lines);
    }

    public function render()
    {
        $this->root->refresh()->load(['attachments.uploader', 'items', 'taxInvoice.items', 'creator', 'insurer']);
        $inv = $this->invoice();
        $insurer = $this->root->insurer;
        $msg = $this->shareMessage();
        $subject = ($inv ? 'Tax invoice '.$inv->number : 'Proforma '.$this->root->number).' — '.$this->root->vehicle_reg
            .($this->root->claim_no ? ' — claim '.$this->root->claim_no : '');

        return view('livewire.insurance.show', [
            'pf'       => $this->root->isProforma() ? $this->root : null,
            'inv'      => $inv,
            'files'    => $this->root->attachments,
            'seeCost'  => Doc::canSeeCost(),
            'items'    => $this->shareItems(),
            'message'  => $msg,
            'waUrl'    => 'https://wa.me/'.(trim($this->contactPhone) !== '' ? Phone::international($this->contactPhone) : '').'?text='.rawurlencode($msg),
            'mailUrl'  => 'mailto:'.(filter_var(trim($this->contactEmail), FILTER_VALIDATE_EMAIL) ?: '').'?subject='.rawurlencode($subject).'&body='.rawurlencode($msg),
            'insurer'  => $insurer,
            'canDelete' => auth()->user()->hasRole(User::ADMIN, User::MANAGER),
        ]);
    }
}
