{{-- Google Analytics 4 (G-…) or Google Tag Manager (GTM-…) for the public website.
     Set the ID in Settings › Business Profile; empty = off.
     The shop moves between pages with wire:navigate (history.pushState). GA4's enhanced measurement
     ("page changes based on browser history events", on by default) counts those page views. --}}
@php $tag = strtoupper(trim((string) setting('ga_measurement_id', ''))); @endphp
@if (preg_match('/^GTM-[A-Z0-9]{4,16}$/', $tag))
<script data-navigate-once>
    (function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});
    var f=d.getElementsByTagName(s)[0],j=d.createElement(s);j.async=true;
    j.src='https://www.googletagmanager.com/gtm.js?id='+i;f.parentNode.insertBefore(j,f);
    })(window,document,'script','dataLayer',@json($tag));
</script>
@elseif (preg_match('/^G-[A-Z0-9]{4,16}$/', $tag))
<script async src="https://www.googletagmanager.com/gtag/js?id={{ $tag }}" data-navigate-once></script>
<script data-navigate-once>
    window.dataLayer = window.dataLayer || [];
    function gtag(){ dataLayer.push(arguments); }
    gtag('js', new Date());
    gtag('config', @json($tag));
</script>
@endif
