@php
    $pf = $doc->isProforma();
    $title = $pf ? 'PROFORMA INVOICE' : 'TAX INVOICE';
    $sub = (float) $doc->materials_total + (float) $doc->labour_charge;
    $pay = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) setting('payment_details')))));
    $rows = max(0, 6 - $doc->items->count());      // keep the table looking like a full page form
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }} {{ $doc->number }} — {{ $doc->vehicle_reg }}</title>
<style>
    @page { size: A4; margin: 0; }
    * { box-sizing: border-box; }
    html, body { margin: 0; }
    body { font-family: "Segoe UI", "Helvetica Neue", Arial, sans-serif; color: #16181B; font-size: 11.5px; line-height: 1.45; background: #e9e9ea; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .page { width: 210mm; min-height: 297mm; margin: 16px auto; background: #fff; position: relative; box-shadow: 0 2px 18px rgba(0,0,0,.12); display: flex; flex-direction: column; overflow: hidden; }
    @media print { body { background: #fff; } .page { margin: 0; box-shadow: none; min-height: 296mm; } .no-print { display: none !important; } }
    .toolbar { max-width: 210mm; margin: 16px auto 0; display: flex; justify-content: flex-end; gap: 8px; }
    .toolbar button { font: 600 13px/1 inherit; padding: 9px 16px; border-radius: 8px; border: 1px solid #ccc; background: #fff; cursor: pointer; }
    .toolbar button.dark { background: #16181B; color: #fff; border-color: #16181B; }

    .top { display: flex; justify-content: space-between; align-items: center; gap: 20px; padding: 10mm 13mm 5mm; }
    .top img { height: 88px; width: auto; object-fit: contain; }
    .co { text-align: right; max-width: 58%; }
    .co .name { font-size: 25px; font-weight: 900; letter-spacing: 1.5px; margin: 0; }
    .co .name span { color: #E31B23; }
    .co .tag { font-size: 9.5px; color: #555; margin: 3px 0 6px; }
    .co .contact { font-size: 10.5px; color: #222; line-height: 1.55; }
    .co .contact b { color: #E31B23; font-weight: 700; }

    .band { position: relative; display: flex; align-items: stretch; height: 52px; margin-bottom: 6mm; }
    .band .t { background: #E31B23; color: #fff; display: flex; align-items: center; padding: 0 13mm; font-size: 24px; font-weight: 900; letter-spacing: 3px; clip-path: polygon(0 0, 100% 0, calc(100% - 26px) 100%, 0 100%); padding-right: 46px; }
    .band .r { flex: 1; background: #16181B; color: #fff; margin-left: -18px; clip-path: polygon(26px 0, 100% 0, 100% 100%, 0 100%); display: flex; justify-content: flex-end; align-items: center; gap: 26px; padding: 0 13mm 0 46px; }
    .band .r div { text-align: right; }
    .band .r small { display: block; font-size: 8.5px; letter-spacing: 1.4px; text-transform: uppercase; color: #b9bbc0; }
    .band .r b { font-family: Consolas, "Courier New", monospace; font-size: 14px; letter-spacing: .5px; white-space: nowrap; }

    .body { padding: 0 13mm; display: flex; flex-direction: column; flex: 1; }
    .info { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 6mm; }
    .box { border: 1px solid #e3e4e7; border-left: 4px solid #E31B23; border-radius: 6px; padding: 9px 12px; }
    .box.v { border-left-color: #16181B; }
    .box h4 { margin: 0 0 5px; font-size: 9px; letter-spacing: 1.6px; text-transform: uppercase; color: #E31B23; font-weight: 800; }
    .box.v h4 { color: #16181B; }
    .box .big { font-size: 14px; font-weight: 800; margin-bottom: 2px; }
    .box table { width: 100%; border-collapse: collapse; font-size: 11px; }
    .box td { padding: 1px 0; vertical-align: top; }
    .box td:first-child { color: #6b6e75; width: 30%; white-space: nowrap; padding-right: 8px; }
    .box td { padding: 2px 0; }
    .plate { display: inline-block; border: 1.5px solid #16181B; border-radius: 3px; padding: 0 6px; font-family: Consolas, monospace; font-weight: 900; letter-spacing: 1px; background: #fde047; font-size: 12px; }

    table.items { width: 100%; border-collapse: collapse; }
    table.items th { background: #16181B; color: #fff; font-size: 9.5px; letter-spacing: 1.2px; text-transform: uppercase; text-align: left; padding: 8px 9px; }
    table.items th.r, table.items td.r { text-align: right; white-space: nowrap; }
    table.items td { padding: 6px 9px; border-bottom: 1px solid #ececee; }
    table.items tbody tr:nth-child(even) td { background: #fafafa; }
    table.items td.n { color: #9a9ca2; width: 30px; }
    table.items tr.blank td { height: 26px; }

    .bottom { display: grid; grid-template-columns: 1fr 290px; gap: 18px; margin-top: 5mm; align-items: start; }
    table.totals { width: 100%; border-collapse: collapse; font-size: 12px; }
    table.totals td { padding: 5px 10px; border-bottom: 1px solid #ececee; white-space: nowrap; }
    table.totals td:last-child { text-align: right; font-weight: 700; white-space: nowrap; }
    table.totals tr.grand td { background: #E31B23; color: #fff; font-size: 15px; font-weight: 900; border: 0; padding: 9px 10px; }
    table.totals tr.paid td { color: #15803d; }
    table.totals tr.due td { color: #E31B23; font-weight: 800; }
    .words { font-size: 11px; color: #333; background: #f6f6f7; border-radius: 6px; padding: 8px 11px; }
    .words b { display: block; font-size: 9px; letter-spacing: 1.4px; text-transform: uppercase; color: #6b6e75; margin-bottom: 2px; }
    .note { margin-top: 8px; font-size: 10.5px; color: #333; white-space: pre-line; }
    .pfnote { margin-top: 8px; font-size: 10px; color: #6b6e75; font-style: italic; }

    .sign { display: grid; grid-template-columns: 1fr; width: 55%; margin-left: auto; gap: 30px; margin-top: auto; padding-top: 20mm; align-items: end; page-break-inside: avoid; }
    .sign > div:first-child { border-top: 1.5px solid #16181B; padding-top: 5px; font-size: 10px; color: #444; }
    .sign .stampbox { height: 0; }
    .thanks { text-align: center; font-weight: 800; letter-spacing: 2px; font-size: 12px; margin: 7mm 0 3mm; }

    .foot { display: flex; height: 40px; }
    .foot .a { background: #E31B23; color: #fff; font-weight: 900; letter-spacing: 1.5px; font-size: 13px; display: flex; align-items: center; padding: 0 13mm; clip-path: polygon(0 0, 100% 0, calc(100% - 20px) 100%, 0 100%); padding-right: 36px; white-space: nowrap; }
    .foot .b { flex: 1; background: #16181B; color: #fff; margin-left: -14px; clip-path: polygon(20px 0, 100% 0, 100% 100%, 0 100%); display: flex; align-items: center; justify-content: flex-end; gap: 22px; padding: 0 13mm 0 36px; font-size: 11px; font-weight: 600; }
    .foot .b span { white-space: nowrap; }

    .stamp { position: absolute; top: 48%; left: 50%; transform: translate(-50%, -50%) rotate(-16deg); font-size: 78px; font-weight: 900; letter-spacing: 8px; pointer-events: none; border: 8px solid; padding: 0 22px; border-radius: 14px; }
    .stamp.paid { color: rgba(21,128,61,.14); border-color: rgba(21,128,61,.14); }
    .stamp.cancel { color: rgba(227,27,35,.13); border-color: rgba(227,27,35,.13); }
</style>
</head>
<body>
<div class="toolbar no-print">
    <button onclick="window.close()">Close</button>
    @if (setting('stamp_on_print', '1') === '1')
        @if (request()->has('nostamp')) <button onclick="location.href=location.pathname+'?noprint'">With stamp</button>
        @else <button onclick="location.href=location.pathname+'?noprint&amp;nostamp'">Without stamp</button> @endif
    @endif
    <button class="dark" onclick="window.print()">Print / Save PDF</button>
</div>
<div class="page">
    @if ($doc->status === 'cancelled') <div class="stamp cancel">CANCELLED</div>
    @elseif ($doc->status === 'paid') <div class="stamp paid">PAID</div> @endif

    <div class="top">
        <img src="{{ logo_url() }}" alt="{{ setting('business_name') }}">
        <div class="co">
            @php $bn = (string) setting('business_name'); $parts = explode(' ', $bn, 2); @endphp
            <p class="name">{{ $parts[0] }} <span>{{ $parts[1] ?? '' }}</span></p>
            <p class="tag">{{ setting('business_tagline') }}</p>
        </div>
    </div>

    <div class="band">
        <div class="t">{{ $title }}</div>
        <div class="r">
            <div><small>{{ $pf ? 'Proforma no.' : 'Invoice no.' }}</small><b>{{ $doc->number }}</b></div>
            <div><small>Date</small><b>{{ $doc->date->format('d/m/Y') }}</b></div>
            @if (! $pf && $doc->proforma)<div><small>Proforma ref.</small><b>{{ $doc->proforma->number }}</b></div>@endif
        </div>
    </div>

    <div class="body">
        <div class="info">
            <div class="box">
                <h4>Bill to (M/S)</h4>
                <table>
                    <tr><td>Name</td><td><b style="font-size:13px">{{ $doc->insurer_name }}</b></td></tr>
                    @if ($doc->insurer_address)<tr><td>Address</td><td>{{ $doc->insurer_address }}</td></tr>@endif
                    @if ($doc->insurer_tin)<tr><td>TIN</td><td>{{ $doc->insurer_tin }}</td></tr>@endif
                    @if ($doc->insurer_vrn)<tr><td>VRN</td><td>{{ $doc->insurer_vrn }}</td></tr>@endif
                    <tr><td>Vehicle</td><td><span class="plate">{{ $doc->vehicle_reg }}</span>@if ($doc->vehicle) &nbsp;{{ $doc->vehicle }}@endif</td></tr>
                    @if ($doc->chassis_no)<tr><td>Chassis / VIN</td><td style="font-family:Consolas,monospace">{{ $doc->chassis_no }}</td></tr>@endif
                    @if ($doc->insured_name)<tr><td>Insured</td><td>{{ $doc->insured_name }}@if ($doc->insured_phone) · {{ $doc->insured_phone }}@endif</td></tr>@endif
                    @if ($doc->claim_no)<tr><td>Claim no.</td><td><b>{{ $doc->claim_no }}</b></td></tr>@endif
                    @if ($doc->policy_no)<tr><td>Policy no.</td><td>{{ $doc->policy_no }}</td></tr>@endif
                </table>
            </div>
            <div class="box v">
                @php $phones = collect([setting('phone2'), setting('phone')])->filter()->implode(' / '); @endphp
                <table>
                    @if (setting('tin'))<tr><td>TIN</td><td><b>{{ setting('tin') }}</b></td></tr>@endif
                    @if (setting('vrn'))<tr><td>VRN</td><td>{{ setting('vrn') }}</td></tr>@endif
                    @if ($phones)<tr><td>Mobile</td><td>{{ $phones }}</td></tr>@endif
                    @if (setting('email'))<tr><td>E-mail</td><td>{{ setting('email') }}</td></tr>@endif
                    @if (setting('address'))<tr><td>Address</td><td>{{ setting('address') }}</td></tr>@endif
                </table>
            </div>
        </div>

        <table class="items">
            <thead><tr><th>#</th><th>Particulars</th><th class="r" style="width:60px">Qty</th><th class="r" style="width:115px">Unit price</th><th class="r" style="width:125px">Amount (TZS)</th></tr></thead>
            <tbody>
            @foreach ($doc->items as $i => $it)
                <tr><td class="n">{{ $i + 1 }}</td><td>{{ $it->description }}</td><td class="r">{{ $it->qtyLabel() }}</td><td class="r">{{ amount($it->rate) }}</td><td class="r"><b>{{ amount($it->amount) }}</b></td></tr>
            @endforeach
            @for ($k = 0; $k < $rows; $k++) <tr class="blank"><td></td><td></td><td></td><td></td><td></td></tr> @endfor
            </tbody>
        </table>

        <div class="bottom">
            <div>
                <div class="words"><b>Amount in words</b>{{ \App\Support\NumberWords::shillings((float) $doc->grand_total) }}</div>
                @if ($doc->notes) <div class="note">{{ $doc->notes }}</div> @endif
                @if ($pf) <div class="pfnote">This proforma invoice is a quotation for insurance approval. It is not a tax invoice.</div> @endif
            </div>
            <table class="totals">
                <tr><td>Total materials</td><td>{{ money($doc->materials_total) }}</td></tr>
                <tr><td>Labour charge</td><td>{{ money($doc->labour_charge) }}</td></tr>
                <tr><td>Sub total</td><td>{{ money($sub) }}</td></tr>
                @if ((float) $doc->vat_amount > 0)<tr><td>VAT {{ rtrim(rtrim(number_format((float) $doc->vat_rate, 2), '0'), '.') }}%</td><td>{{ money($doc->vat_amount) }}</td></tr>@endif
                <tr class="grand"><td>GRAND TOTAL</td><td>{{ money($doc->grand_total) }}</td></tr>
                @if (! $pf && (float) $doc->paid_amount > 0)
                    <tr class="paid"><td>Paid{{ $doc->paid_on ? ' '.$doc->paid_on->format('d/m/Y') : '' }}</td><td>{{ money($doc->paid_amount) }}</td></tr>
                    <tr class="due"><td>Balance</td><td>{{ money($doc->balance()) }}</td></tr>
                @endif
            </table>
        </div>

        <div class="sign">
            <x-print.signoff />
        </div>
        <div class="thanks">THANK YOU FOR YOUR BUSINESS</div>
    </div>

    <div class="foot">
        <div class="a">{{ $pay[0] ?? setting('business_name') }}</div>
        <div class="b">@foreach (array_slice($pay, 1, 2) as $p) <span>{{ $p }}</span> @endforeach</div>
    </div>
</div>
@unless (request()->has('noprint'))
    <script>window.addEventListener('load', () => setTimeout(() => window.print(), 300));</script>
@endunless
</body>
</html>
