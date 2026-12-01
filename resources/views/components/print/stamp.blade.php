@props(['date' => null, 'size' => '42mm'])
{{--
    The company rubber stamp, drawn from Settings (an uploaded stamp picture is used instead when there is one).
    The date in the middle is the day the document is printed, like a dater stamp.
--}}
@php
    $date = ($date ?? now())->format('d M Y');
    $top = mb_strtoupper(setting('stamp_top') ?: setting('business_name'));
    $bottom = mb_strtoupper((string) setting('stamp_bottom'));
    $middle = (string) setting('stamp_middle');
    $blue = '#1F3A93';
    $uid = 'st'.substr(md5(uniqid('', true)), 0, 6);
@endphp
@if (setting('stamp_path'))
    <img src="{{ asset('storage/'.setting('stamp_path')) }}" alt="Stamp" {{ $attributes->merge(['style' => "width:$size;height:auto;mix-blend-mode:multiply"]) }}>
@else
<svg viewBox="0 0 200 200" role="img" aria-label="Stamp of {{ setting('business_name') }}" {{ $attributes->merge(['style' => "width:$size;height:$size;mix-blend-mode:multiply"]) }}>
    <defs>
        <path id="{{ $uid }}t" d="M 26,100 A 74,74 0 0 1 174,100" />
        <path id="{{ $uid }}b" d="M 12,100 A 88,88 0 0 0 188,100" />
        <filter id="{{ $uid }}ink" x="-5%" y="-5%" width="110%" height="110%">
            <feTurbulence type="fractalNoise" baseFrequency="1.6" numOctaves="2" seed="7" result="n" />
            <feColorMatrix in="n" type="matrix" values="0 0 0 0 0  0 0 0 0 0  0 0 0 0 0  0 0 0 -0.55 1.18" result="m" />
            <feComposite in="SourceGraphic" in2="m" operator="in" />
        </filter>
    </defs>
    <g filter="url(#{{ $uid }}ink)" opacity=".95">
        <g fill="none" stroke="{{ $blue }}">
            <circle cx="100" cy="100" r="96" stroke-width="5" />
            <circle cx="100" cy="100" r="66" stroke-width="3.2" />
        </g>
        <g fill="{{ $blue }}" font-family="Arial Black, Arial, Helvetica, sans-serif" font-weight="900">
            <text font-size="19" letter-spacing=".5"><textPath href="#{{ $uid }}t" startOffset="50%" text-anchor="middle">{{ $top }}</textPath></text>
            <text font-size="15" letter-spacing=".2"><textPath href="#{{ $uid }}b" startOffset="50%" text-anchor="middle">{{ $bottom }}</textPath></text>
            {{-- stars between the top and bottom texts --}}
            <path transform="translate(19 100) scale(.75)" d="M0,-10 2.9,-3.1 10,-3.1 4.3,1.2 6.5,8.1 0,3.9 -6.5,8.1 -4.3,1.2 -10,-3.1 -2.9,-3.1Z" />
            <path transform="translate(181 100) scale(.75)" d="M0,-10 2.9,-3.1 10,-3.1 4.3,1.2 6.5,8.1 0,3.9 -6.5,8.1 -4.3,1.2 -10,-3.1 -2.9,-3.1Z" />
        </g>
        <text x="100" y="98" text-anchor="middle" fill="#D7141F" font-family="Courier New, Courier, monospace" font-weight="700" font-size="17.5" letter-spacing=".3">{{ mb_strtoupper($date) }}</text>
        @if ($middle !== '')
            <text x="100" y="125" text-anchor="middle" fill="{{ $blue }}" font-family="Arial, Helvetica, sans-serif" font-weight="700" font-size="13.5">{{ $middle }}</text>
        @endif
    </g>
</svg>
@endif
