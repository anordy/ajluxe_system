@props(['label' => null, 'user' => null])
{{-- "Authorised signature & stamp" with the saved signature and the stamp (today's date) on top, unless ?nostamp. --}}
@php
    $on = setting('stamp_on_print', '1') === '1' && ! request()->has('nostamp');
    // the signature of whoever is issuing (logged in); the company signature from Settings if they have none
    // (a share link has nobody logged in: the person who made the document)
    $u = auth()->user() ?? $user;
    $sig = $u?->signature_path ?: setting('signature_path');
@endphp
<div style="position:relative">
    @if ($sig)
        <img src="{{ asset('storage/'.$sig) }}" alt="Signature" style="position:absolute;left:4px;bottom:20px;height:50px;width:auto;max-width:48%;mix-blend-mode:multiply">
    @endif
    @if ($on)
        <x-print.stamp size="33mm" style="position:absolute;left:40%;bottom:4mm;transform:translateX(-50%) rotate(-8deg);mix-blend-mode:multiply" />
    @endif
    <div style="border-top:1.5px solid #16181B;padding-top:5px;font-size:10px;color:#444">
        {{ $label ?? 'Authorised signature & stamp — '.setting('business_name') }}@if ($u)<br>Prepared by: <b style="color:#16181B">{{ $u->name }}</b>@endif
    </div>
</div>
