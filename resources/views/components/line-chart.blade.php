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
    $dots = $n <= 40;   // with many days, dots only appear on hover
    /*
     * Smooth line through the points (monotone cubic, Fritsch–Carlson): it bends gently but never
     * swings above / below the real values between two points, so a curve can't suggest a dip that wasn't there.
     */
    $smooth = function (array $pts): string {
        $c = count($pts);
        if ($c === 0) return '';
        if ($c === 1) return 'M'.$pts[0][0].','.$pts[0][1];
        $dx = $dy = $m = [];
        for ($i = 0; $i < $c - 1; $i++) {
            $dx[$i] = $pts[$i + 1][0] - $pts[$i][0];
            $dy[$i] = $pts[$i + 1][1] - $pts[$i][1];
            $m[$i] = $dx[$i] != 0 ? $dy[$i] / $dx[$i] : 0;
        }
        $t = [$m[0]];
        for ($i = 1; $i < $c - 1; $i++) {
            $t[$i] = ($m[$i - 1] * $m[$i] <= 0) ? 0 : (3 * ($dx[$i - 1] + $dx[$i])) / ((2 * $dx[$i] + $dx[$i - 1]) / $m[$i - 1] + ($dx[$i] + 2 * $dx[$i - 1]) / $m[$i]);
        }
        $t[$c - 1] = $m[$c - 2];
        $d = 'M'.round($pts[0][0], 2).','.round($pts[0][1], 2);
        for ($i = 0; $i < $c - 1; $i++) {
            $h = $dx[$i] / 3;
            $d .= ' C'.round($pts[$i][0] + $h, 2).','.round($pts[$i][1] + $t[$i] * $h, 2)
                .' '.round($pts[$i + 1][0] - $h, 2).','.round($pts[$i + 1][1] - $t[$i + 1] * $h, 2)
                .' '.round($pts[$i + 1][0], 2).','.round($pts[$i + 1][1], 2);
        }

        return $d;
    };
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
                        <path fill="none" stroke="{{ $colors[$k] }}" stroke-width="{{ in_array($k, ['all', 'total'], true) ? 2.5 : 2 }}" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke"
                              d="{{ $smooth(collect($data)->values()->map(fn ($d, $i) => [$x($i), $y((float) ($d[$k] ?? 0))])->all()) }}" />
                    @endforeach
                </svg>
                {{-- crosshair --}}
                <div x-show="tip !== null" x-cloak class="pointer-events-none absolute inset-y-0 w-0 border-l border-dashed border-ink-400"
                     :style="tip !== null && `left: ${ {{ json_encode(array_map(fn ($i) => round($x($i) / $W * 100, 3), range(0, max(0, $n - 1)))) }}[tip] }%`"></div>
                {{-- markers (HTML so they stay round when the chart stretches) --}}
                @foreach ($keys as $k)
                    @foreach ($data as $i => $d)
                        <span class="pointer-events-none absolute h-2 w-2 -translate-x-1/2 -translate-y-1/2 rounded-full ring-2 ring-white"
                              @if ($dots) :class="tip === {{ $i }} ? 'scale-150' : ''" @else x-show="tip === {{ $i }}" x-cloak @endif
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
