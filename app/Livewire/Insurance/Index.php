<?php

namespace App\Livewire\Insurance;

use App\Models\InsuranceDocument as Doc;
use App\Support\Audit;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Insurance Invoices')]
class Index extends Component
{
    use WithPagination;

    #[Url(except: 'proforma')]
    public string $tab = 'proforma';

    #[Url(except: '')]
    public string $search = '';

    /** the document just saved: offered for printing at the top */
    public ?int $justSaved = null;

    public function mount(): void
    {
        $this->justSaved = (int) request()->query('printed') ?: null;
    }

    /** "mark paid" form */
    public ?int $payingId = null;
    public string $payAmount = '';
    public string $payDate = '';
    public string $payRef = '';

    public function updating($field): void
    {
        if (in_array($field, ['tab', 'search'], true)) {
            $this->resetPage();
        }
    }

    public function setStatus(int $id, string $status): void
    {
        $doc = Doc::where('type', Doc::PROFORMA)->findOrFail($id);
        abort_unless(in_array($status, ['draft', 'sent', 'approved', 'rejected'], true) && $doc->status !== 'invoiced' && $doc->status !== 'cancelled', 422);
        $doc->update(['status' => $status]);
        Audit::log('Insurance', 'STATUS', $doc->number, Doc::STATUSES[$status]);
    }

    public function cancel(int $id): void
    {
        $doc = Doc::findOrFail($id);
        if ($doc->status === 'cancelled') {
            return;
        }
        $doc->update(['status' => 'cancelled']);
        if (! $doc->isProforma() && $doc->proforma && $doc->proforma->status === 'invoiced') {
            $doc->proforma->update(['status' => 'approved']);       // the proforma can be invoiced again
        }
        Audit::log('Insurance', 'CANCEL', $doc->number);
        $this->dispatch('toast', message: $doc->number.' cancelled.', type: 'success');
    }

    public function startPay(int $id): void
    {
        $doc = Doc::where('type', Doc::INVOICE)->findOrFail($id);
        $this->payingId = $doc->id;
        $this->payAmount = (string) $doc->balance();
        $this->payDate = now()->toDateString();
        $this->payRef = '';
        $this->resetErrorBag();
    }

    public function savePay(): void
    {
        $doc = Doc::where('type', Doc::INVOICE)->where('status', '!=', 'cancelled')->findOrFail($this->payingId);
        $this->validate([
            'payAmount' => 'required|numeric|min:1|max:'.max(1, $doc->balance()),
            'payDate'   => 'required|date|before_or_equal:today',
            'payRef'    => 'nullable|string|max:100',
        ], [], ['payAmount' => 'amount', 'payDate' => 'date', 'payRef' => 'reference']);
        $paid = round((float) $doc->paid_amount + (float) $this->payAmount, 2);
        $doc->update([
            'paid_amount' => $paid, 'paid_on' => $this->payDate,
            'payment_ref' => trim(collect([$doc->payment_ref, $this->payRef])->filter()->implode(' · ')) ?: null,
            'status' => $paid >= (float) $doc->grand_total - 0.009 ? 'paid' : 'part_paid',
        ]);
        Audit::log('Insurance', 'PAYMENT', $doc->number, money($this->payAmount).' '.$this->payRef);
        $this->payingId = null;
        $this->dispatch('toast', message: 'Payment recorded on '.$doc->number.'.', type: 'success');
    }

    public function render()
    {
        $s = trim($this->search);
        $rows = Doc::query()
            ->when($this->tab !== 'all', fn ($q) => $q->where('type', $this->tab))
            ->when($s !== '', fn ($q) => $q->where(fn ($q) => $q->where('number', 'like', "%$s%")->orWhere('vehicle_reg', 'like', '%'.str_replace(' ', '%', $s).'%')
                ->orWhere('insurer_name', 'like', "%$s%")->orWhere('claim_no', 'like', "%$s%")->orWhere('insured_name', 'like', "%$s%")))
            ->with(['taxInvoice:id,proforma_id,number', 'proforma:id,number'])
            ->latest('date')->latest('id')->paginate(25);

        $month = now()->startOfMonth()->toDateString();

        return view('livewire.insurance.index', [
            'rows'  => $rows,
            'seeCost' => Doc::canSeeCost(),
            'saved' => $this->justSaved ? Doc::find($this->justSaved) : null,
            'stats' => [
                'waiting'  => Doc::where('type', Doc::PROFORMA)->whereIn('status', ['draft', 'sent'])->count(),
                'approved' => Doc::where('type', Doc::PROFORMA)->where('status', 'approved')->count(),
                'unpaid'   => (float) Doc::where('type', Doc::INVOICE)->whereIn('status', ['unpaid', 'part_paid'])->selectRaw('COALESCE(SUM(grand_total - paid_amount), 0) as s')->value('s'),
                'month'    => (float) Doc::where('type', Doc::INVOICE)->where('status', '!=', 'cancelled')->whereDate('date', '>=', $month)->sum('grand_total'),
            ],
        ]);
    }
}
