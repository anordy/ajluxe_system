@props(['data' => [], 'series' => [], 'colors' => [], 'height' => 240, 'first' => 'Month'])
{{--
    Line chart, plain SVG + Alpine: one line per series, a crosshair and tooltip on hover, a table view.
    data: [['label' => 'Jan 2026', 'garage' => 1200000, 'spares' => 400000, 'all' => 1600000], ...]
    Values may be below 0 (a loss): the axis then shows 0 as a darker line.
--}}
@php
    $keys = array_keys($series);
    $vals = collect($data)->flatMap(fn ($d) => collect($keys)->map(fn ($k) => (float) ($d[$k] ?? 0)));
    $max = max(0, (float) $vals->max());
    $min = min(0, (float) $vals->min());
    $nice = function ($v) {
        if ($v <= 0) return 0;
        $p = 10 ** floor(log10($v));
        foreach ([1, 2, 2.5, 5, 10] as $m) { if ($v <= $m * $p) return $m * $p; }
        return 10 * $p;
    };
    $step = $nice(max(($max - $min) / 4, 1000));
    $top = $step * ceil($max / $step) ?: $step;
    $bottom = $min < 0 ? -$step * ceil(-$min / $step) : 0;
    $ticks = range($bottom, $top, $step);
    $short = fn ($n) => ($n < 0 ? '−' : '').(abs($n) >= 1000000 ? rtrim(rtrim(number_format(abs($n) / 1000000, 1), '0'), '.').'M' : (abs($n) >= 1000 ? rtrim(rtrim(number_format(abs($n) / 1000, 1), '0'), '.').'K' : number_format(abs($n))));
    $n = count($data);
    $W = 1000; $H = $height;
    $x = fn ($i) => $n > 1 ? 14 + $i * ($W - 28) / ($n - 1) : $W / 2;
    $y = fn ($v) => $H - 8 - (($v - $bottom) / max($top - $bottom, 1)) * ($H - 16);
    $labelEvery = max(1, (int) ceil($n / 12));
    $uid = 'lc'.substr(md5(json_encode($data).json_encode($keys)), 0, 6);
@endphp
<div x-data="{ tip: null, table: false }" class="relative">
    <div class="mb-3 flex flex-wrap items-center gap-4 text-xs text-ink-600">
        @foreach ($series as $k => $label)
            <span class="flex items-center gap-1.5"><span class="h-0.5 w-4 rounded" style="background: {{ $colors[$k] }}; height: 3px"></span>{{ $label }}</span>
        @endforeach
        <button type="button" class="ml-auto font-semibold text-ink-400 hover:text-ink-900" @click="table = !table" x-text="table ? 'Show chart' : 'Show as table'"></button>
    </div>

    <div x-show="!table" class="flex gap-2">
        <div class="relative w-11 shrink-0 text-right text-[10px] text-ink-400" style="height: {{ $H }}px">
            @foreach ($ticks as $t)
                <span class="absolute right-0 -translate-y-1/2 leading-none" style="top: {{ $y($t) / $H * 100 }}%">{{ $short($t) }}</span>
            @endforeach
        </div>
        <div class="min-w-0 flex-1">
            <div class="relative" style="height: {{ $H }}px" @mouseleave="tip = null"
                 @mousemove="const r = $el.getBoundingClientRect(); tip = Math.max(0, Math.min({{ $n - 1 }}, Math.round((($event.clientX - r.left) / r.width * {{ $W }} - 14) / {{ $n > 1 ? ($W - 28) / ($n - 1) : 1 }})))">
                <svg viewBox="0 0 {{ $W }} {{ $H }}" preserveAspectRatio="none" class="absolute inset-0 h-full w-full overflow-visible" role="img" aria-label="{{ implode(', ', $series) }} by month">
                    @foreach ($ticks as $t)
                        <line x1="0" x2="{{ $W }}" y1="{{ $y($t) }}" y2="{{ $y($t) }}" stroke="{{ $t == 0 ? '#c5c8ce' : '#eef0f2' }}" stroke-width="1" vector-effect="non-scaling-stroke" />
                    @endforeach
                    @foreach ($keys as $k)
                        <polyline fill="none" stroke="{{ $colors[$k] }}" stroke-width="{{ $k === 'all' ? 2.5 : 2 }}" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke"
                                  points="{{ collect($data)->map(fn ($d, $i) => round($x($i), 1).','.round($y((float) ($d[$k] ?? 0)), 1))->implode(' ') }}" />
                    @endforeach
                </svg>
                {{-- crosshair --}}
                <div x-show="tip !== null" x-cloak class="pointer-events-none absolute inset-y-0 w-0 border-l border-dashed border-ink-400"
                     :style="tip !== null && `left: ${ {{ json_encode(array_map(fn ($i) => round($x($i) / $W * 100, 3), range(0, max(0, $n - 1)))) }}[tip] }%`"></div>
                {{-- markers (HTML so they stay round when the chart stretches) --}}
                @foreach ($keys as $k)
                    @foreach ($data as $i => $d)
                        <span class="pointer-events-none absolute h-2 w-2 -translate-x-1/2 -translate-y-1/2 rounded-full ring-2 ring-white"
                              :class="tip === {{ $i }} ? 'scale-150' : ''"
                              style="left: {{ $x($i) / $W * 100 }}%; top: {{ $y((float) ($d[$k] ?? 0)) / $H * 100 }}%; background: {{ $colors[$k] }}"></span>
                    @endforeach
                @endforeach
                {{-- tooltip --}}
                <template x-if="tip !== null">
                    <div class="pointer-events-none absolute top-0 z-10 min-w-[210px] -translate-x-1/2 -translate-y-[105%] whitespace-nowrap rounded-lg bg-ink-950 px-3 py-2 text-xs text-white shadow-lg"
                         :style="`left: clamp(110px, ${ {{ json_encode(array_map(fn ($i) => $x($i) / $W * 100, range(0, max(0, $n - 1)))) }}[tip] }%, calc(100% - 110px))`">
                        <div class="mb-1 font-semibold" x-text="$refs.{{ $uid }}.children[tip].dataset.label"></div>
                        @foreach ($series as $k => $label)
                            <div class="flex items-center justify-between gap-4"><span class="flex items-center gap-1.5"><span class="h-2 w-2 rounded-full" style="background: {{ $colors[$k] }}"></span>{{ $label }}</span>
                                <span class="font-semibold" x-text="$refs.{{ $uid }}.children[tip].dataset.{{ $k }}"></span></div>
                        @endforeach
                    </div>
                </template>
            </div>
            <div class="relative mt-1.5 h-4 text-[10px] text-ink-400">
                @foreach ($data as $i => $d)
                    @if ($i % $labelEvery === 0 || $i === $n - 1)
                        <span class="absolute -translate-x-1/2 whitespace-nowrap" style="left: {{ $x($i) / $W * 100 }}%">{{ $d['short'] ?? $d['label'] }}</span>
                    @endif
                @endforeach
            </div>
        </div>
    </div>

    <div x-ref="{{ $uid }}" class="hidden">
        @foreach ($data as $d)
            <span data-label="{{ $d['label'] }}" @foreach ($keys as $k) data-{{ $k }}="{{ money($d[$k] ?? 0) }}" @endforeach></span>
        @endforeach
    </div>

    <div x-show="table" x-cloak class="max-h-80 overflow-y-auto rounded-lg border border-ink-100">
        <table class="table">
            <thead><tr><th>{{ $first }}</th>@foreach ($series as $label) <th class="text-right">{{ $label }}</th> @endforeach</tr></thead>
            <tbody>
            @foreach ($data as $d)
                <tr><td>{{ $d['label'] }}</td>@foreach ($keys as $k) <td class="text-right {{ (float) ($d[$k] ?? 0) < 0 ? 'text-brand-600' : '' }}">{{ amount($d[$k] ?? 0) }}</td> @endforeach</tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
