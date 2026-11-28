{{-- Google Tag Manager (noscript), right after <body>. --}}
@php $tag = strtoupper(trim((string) setting('ga_measurement_id', ''))); @endphp
@if (preg_match('/^GTM-[A-Z0-9]{4,16}$/', $tag))
<noscript><iframe src="https://www.googletagmanager.com/ns.html?id={{ $tag }}" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
@endif
