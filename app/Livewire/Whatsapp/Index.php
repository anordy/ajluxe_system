<?php

namespace App\Livewire\Whatsapp;

use App\Models\Invoice;
use App\Models\WhatsappEnquiry;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * WhatsApp Orders: every tap on "Order on WhatsApp" on the website, so staff can match the chats
 * and turn them into sales, plus what WhatsApp sold this month.
 */
#[Title('WhatsApp Orders')]
class Index extends Component
{
    use WithPagination;

    #[Url(except: 'new')]
    public string $status = 'new';

    public function updatingStatus(): void
    {
        $this->resetPage();
    }

    public function noSale(int $id): void
    {
        WhatsappEnquiry::whereKey($id)->where('status', WhatsappEnquiry::NEW)
            ->update(['status' => WhatsappEnquiry::NO_SALE, 'handled_by' => auth()->id(), 'handled_at' => now()]);
        $this->dispatch('toast', message: 'Marked as no sale.', type: 'success');
    }

    public function reopen(int $id): void
    {
        WhatsappEnquiry::whereKey($id)->where('status', WhatsappEnquiry::NO_SALE)
            ->update(['status' => WhatsappEnquiry::NEW, 'handled_by' => null, 'handled_at' => null]);
    }

    public function render()
    {
        $month = now()->startOfMonth();
        $monthTaps = WhatsappEnquiry::where('created_at', '>=', $month);
        $sales = Invoice::where('sold_via', 'whatsapp')->where('status', '!=', Invoice::CANCELLED)->whereDate('date', '>=', $month->toDateString());

        return view('livewire.whatsapp.index', [
            'rows' => WhatsappEnquiry::with(['part:id,sku,name,stock_qty,unit,sourced', 'shopCustomer:id,name,phone', 'invoice:id,number', 'handler:id,name'])
                ->when($this->status !== 'all', fn ($q) => $q->where('status', $this->status))
                ->latest('id')->paginate(25),
            'stats' => [
                'taps'      => (clone $monthTaps)->count(),
                'new'       => WhatsappEnquiry::where('status', WhatsappEnquiry::NEW)->count(),
                'sold'      => (clone $monthTaps)->where('status', WhatsappEnquiry::SOLD)->count(),
                'sales'     => (clone $sales)->count(),
                'value'     => (float) (clone $sales)->sum('grand_total'),
            ],
        ]);
    }
}
