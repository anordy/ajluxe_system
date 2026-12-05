@php
    $bn = (string) setting('business_name');
    $parts = explode(' ', $bn, 2);
    $pay = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) setting('payment_details')))));
    $ref = $doc->isProforma() && $doc->taxInvoice ? $doc->taxInvoice : $doc;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Repairs Satisfaction Note</title>
<style>
    @page { size: A4; margin: 0; }
    * { box-sizing: border-box; }
    html, body { margin: 0; }
    body { font-family: "Segoe UI", "Helvetica Neue", Arial, sans-serif; color: #16181B; font-size: 12px; line-height: 1.45; background: #e9e9ea; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .page { width: 210mm; min-height: 297mm; margin: 16px auto; background: #fff; box-shadow: 0 2px 18px rgba(0,0,0,.12); display: flex; flex-direction: column; overflow: hidden; }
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
    .co .contact { font-size: 10.5px; line-height: 1.55; }

    .band { background: #E31B23; color: #fff; text-align: center; font-size: 24px; font-weight: 900; letter-spacing: 4px; padding: 13px 13mm; margin-bottom: 14mm; }
    .body { padding: 0 20mm; flex: 1; display: flex; flex-direction: column; }
    .statement { font-size: 14px; line-height: 2.5; text-align: left; }
    .blank { display: inline-block; border-bottom: 1.5px dotted #16181B; height: 1.1em; vertical-align: baseline; }

    .signarea { margin-top: 16mm; display: flex; align-items: center; gap: 6mm; }
    .signs { width: 62%; }
    .signs .row { display: grid; grid-template-columns: 24mm 4mm 1fr; align-items: end; height: 16mm; font-size: 13px; }   /* equal gaps */
    .signs .row span:first-child { font-weight: 700; }
    .signs .blank { width: 100%; }
    .stampbox { flex: 1; display: flex; justify-content: center; }
    .foot { display: flex; height: 40px; }
    .foot .a { background: #E31B23; color: #fff; font-weight: 900; letter-spacing: 1.5px; font-size: 13px; display: flex; align-items: center; padding: 0 36px 0 13mm; clip-path: polygon(0 0, 100% 0, calc(100% - 20px) 100%, 0 100%); white-space: nowrap; }
    .foot .b { flex: 1; background: #16181B; color: #fff; margin-left: -14px; clip-path: polygon(20px 0, 100% 0, 100% 100%, 0 100%); display: flex; align-items: center; justify-content: flex-end; gap: 22px; padding: 0 13mm 0 36px; font-size: 11px; font-weight: 600; }
    .foot .b span { white-space: nowrap; }
</style>
</head>
<body>
<div class="toolbar no-print">
@unless ($public ?? false)
    <button onclick="window.close()">Close</button>
    <button onclick="location.href='{{ route('print.insurance', $ref) }}?noprint'">{{ $ref->isProforma() ? 'Proforma' : 'Tax invoice' }}</button>
@endunless
    <button class="dark" onclick="window.print()">Print / Save PDF</button>
</div>
<div class="page">
    <div class="top">
        <img src="{{ logo_url() }}" alt="{{ $bn }}">
        <div class="co">
            <p class="name">{{ $parts[0] }} <span>{{ $parts[1] ?? '' }}</span></p>
            <p class="tag">{{ setting('business_tagline') }}</p>
            <div class="contact">
                {{ setting('address') }}<br>
                {{ collect([setting('phone'), setting('phone2')])->filter()->implode(' / ') }}
                @if (setting('email')) · {{ setting('email') }} @endif
            </div>
        </div>
    </div>

    <div class="band"><div class="t">REPAIRS SATISFACTION NOTE</div></div>

    <div class="body">
        {{-- left blank on purpose: the owner fills it in by hand, as required --}}
        <p class="statement">
            I hereby acknowledge that I have received from <span class="blank" style="width:55mm"></span> my motor vehicle with
            Registration Number <span class="blank" style="width:62mm"></span> which has been repaired to my satisfaction,
            and I admit that the payment of account for such repairs by <span class="blank" style="width:88mm"></span>
            is in full discharge of my claim upon the said company in respect of damage following an accident which occurred
            on the <span class="blank" style="width:20mm"></span> day of <span class="blank" style="width:45mm"></span>.
        </p>

        <div class="signarea">
            <div class="signs">
                <div class="row"><span>Name</span><span>:</span><span class="blank"></span></div>
                <div class="row"><span>Signature</span><span>:</span><span class="blank"></span></div>
                <div class="row"><span>Date</span><span>:</span><span class="blank"></span></div>
            </div>
            {{-- the garage's stamp with the day the note is printed, beside the lines --}}
            @if (setting('stamp_on_print', '1') === '1' && ! request()->has('nostamp'))
                <div class="stampbox"><x-print.stamp size="40mm" style="transform:rotate(-8deg)" /></div>
            @endif
        </div>
    </div>

    <div class="foot">
        <div class="a">{{ $pay[0] ?? $bn }}</div>
        <div class="b">@foreach (array_slice($pay, 1, 2) as $p) <span>{{ $p }}</span> @endforeach</div>
    </div>
</div>
@unless (request()->has('noprint') || ($public ?? false))
    <script>window.addEventListener('load', () => setTimeout(() => window.print(), 300));</script>
@endunless
</body>
</html>
