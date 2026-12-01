<?php

namespace App\Http\Controllers;

use App\Models\Part;
use App\Models\WhatsappEnquiry;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The website calls this when someone taps "Order on WhatsApp", just before WhatsApp opens.
 * It keeps an enquiry for the staff's WhatsApp Orders page. Taps by the same visitor on the same part
 * within 6 hours count as one enquiry (the latest quantity is kept).
 */
class WhatsappTapController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $data = $request->validate([
            'part' => 'required|integer',
            'qty'  => 'nullable|numeric|min:1|max:1000',
        ]);
        $part = Part::online()->find($data['part']);
        if (! $part) {
            return response()->noContent();
        }
        $visitor = hash('sha256', $request->session()->getId().'|'.config('app.key'));
        $qty = (float) ($data['qty'] ?? 1);
        $customer = auth('shop')->id();

        $open = WhatsappEnquiry::where('visitor', $visitor)->where('part_id', $part->id)->where('status', WhatsappEnquiry::NEW)
            ->where('created_at', '>=', now()->subHours(6))->latest('id')->first();
        if ($open) {
            $open->update(['qty' => $qty, 'shop_customer_id' => $customer ?: $open->shop_customer_id]);
        } else {
            WhatsappEnquiry::create([
                'part_id' => $part->id, 'part_name' => $part->name, 'qty' => $qty, 'unit_price' => $part->salePrice(),
                'shop_customer_id' => $customer, 'visitor' => $visitor, 'status' => WhatsappEnquiry::NEW,
            ]);
        }

        return response()->noContent();
    }
}
