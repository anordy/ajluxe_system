@props(['part'])
{{-- Share the product: the phone's share menu (WhatsApp, SMS…) where the browser has one, otherwise copy the link. --}}
@php $url = route('shop.product', [$part, $part->slug()]); @endphp
<button type="button"
        x-data="{ copied: false,
            async share() {
                const data = { title: @js($part->name), text: @js($part->name.' — '.money($part->salePrice()).' · '.setting('business_name')), url: @js($url) };
                window.gtag && gtag('event', 'share', { method: navigator.share ? 'share_menu' : 'copy_link', item_id: @js($part->sku) });
                if (navigator.share) { try { await navigator.share(data) } catch (e) {} return }
                try { await navigator.clipboard.writeText(data.url) } catch (e) {
                    const t = document.createElement('textarea'); t.value = data.url; document.body.appendChild(t); t.select(); document.execCommand('copy'); t.remove();
                }
                this.copied = true; setTimeout(() => this.copied = false, 2200);
            } }"
        @click="share()"
        class="relative flex h-12 w-12 shrink-0 items-center justify-center rounded-md border border-[#16181B]/15 bg-white transition-colors hover:border-[#16181B]"
        title="{{ __('Share') }}" aria-label="{{ __('Share this product') }}">
    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="18" cy="5" r="2.5"/><circle cx="6" cy="12" r="2.5"/><circle cx="18" cy="19" r="2.5"/><path d="m8.2 10.8 7.6-4.4M8.2 13.2l7.6 4.4"/></svg>
    <span x-show="copied" x-cloak x-transition.opacity role="status"
          class="absolute -top-10 left-1/2 -translate-x-1/2 whitespace-nowrap rounded-md bg-[#16181B] px-2.5 py-1.5 text-xs font-semibold text-white">{{ __('Link copied') }}</span>
</button>
