<?php

namespace App\Support;

use App\Models\Service;
use Database\Seeders\GarageTariffSeeder;

/**
 * The paint price list as the website shows it, read from Services (codes PNT-…),
 * so changing a price in Services changes the website.
 */
class Tariff
{
    public const COLUMNS = ['WI' => 'Workshop, our painter', 'WE' => 'Workshop, outside painter', 'SI' => 'Spray booth, our painter', 'SE' => 'Spray booth, outside painter'];

    public static function load(): array
    {
        $rates = Service::where('code', 'like', 'PNT-%')->where('is_active', true)->pluck('rate', 'code')->map(fn ($r) => (int) $r);

        $grid = fn (array $keys) => collect($keys)->map(fn ($label, $key) => ['key' => $key, 'label' => $label]
            + collect(array_keys(self::COLUMNS))->mapWithKeys(fn ($col) => [$col => $rates["PNT-{$key}-{$col}"] ?? null])->all())
            ->filter(fn ($row) => collect(array_keys(self::COLUMNS))->contains(fn ($c) => $row[$c] !== null))->values()->all();

        $flat = collect([
            'PNT-MIR' => 'Side mirror (each)', 'PNT-RIM' => 'Rim (each)', 'PNT-RIM4' => 'Rims (all 4)',
            'PNT-POLH' => 'Car polish (half car)', 'PNT-POLF' => 'Car polish (full car)',
        ])->filter(fn ($l, $code) => isset($rates[$code]))->map(fn ($l, $code) => ['code' => $code, 'label' => $l, 'price' => $rates[$code]])->values()->all();

        $parts = $grid(GarageTariffSeeder::PARTS);

        return [
            'parts'   => $parts,
            'jobs'    => collect($grid(GarageTariffSeeder::JOBS))->keyBy('key')->all(),
            'flat'    => $flat,
            'columns' => self::COLUMNS,
            'from'    => collect($parts)->pluck('WI')->filter()->min(),          // cheapest single part, our painter
            'boothFrom' => collect($parts)->pluck('SI')->filter()->min(),
            'has'     => $parts !== [],
        ];
    }

    /**
     * Price a paint job by the garage rules (same for workshop and spray booth):
     *   1 part            → that part's single price
     *   2, 3 or 4 parts   → the parts added up, or the "2 – 4 parts" (half car) price, whichever is lower
     *   5 parts or more   → the "5+ parts" price (full car minus 10,000)
     *   full car          → the full car price
     * Every painted part is listed by name. Mirrors, rims and polish are added at their own price.
     *
     * @param  string  $area     W = workshop, S = spray booth
     * @param  string  $painter  I = our painter, E = outside painter
     * @param  array   $parts    part key => how many (e.g. ['DR' => 2, 'BN' => 1])
     * @param  array   $extras   PNT-MIR / PNT-RIM / PNT-RIM4 / PNT-POLH / PNT-POLF => how many
     * @return array{lines: array, total: float, count: int, rule: ?string, sum: float}
     */
    public static function quote(string $area, string $painter, array $parts, bool $fullCar = false, array $extras = []): array
    {
        $col = (in_array($area, ['W', 'S'], true) ? $area : 'S').(in_array($painter, ['I', 'E'], true) ? $painter : 'I');
        $services = Service::where('code', 'like', 'PNT-%')->where('is_active', true)->get()->keyBy('code');
        $rate = fn (string $code) => isset($services[$code]) ? (float) $services[$code]->rate : null;
        $where = self::AREA_LABELS[$col[0]].', '.self::PAINTER_LABELS[$col[1]];

        $chosen = [];
        $count = 0;
        $sum = 0.0;
        foreach (GarageTariffSeeder::PARTS as $key => $label) {
            $n = max(0, (int) ($parts[$key] ?? 0));
            if ($n > 0) {
                $chosen[] = $n > 1 ? "{$label} ×{$n}" : $label;
                $count += $n;
                $sum += $n * (float) ($rate("PNT-{$key}-{$col}") ?? 0);
            }
        }

        $lines = [];
        $rule = null;
        $total = 0.0;
        if ($fullCar) {
            $code = "PNT-FULL-{$col}";
            $total = (float) ($rate($code) ?? 0);
            $rule = 'Full car price';
            $lines[] = ['code' => $code, 'service_id' => $services[$code]->id ?? null, 'qty' => 1, 'rate' => $total,
                'description' => "Painting – full car ({$where})"];
        } elseif ($count > 0) {
            if ($count === 1) {
                [$code, $total, $rule] = ['PNT-'.array_key_first(array_filter($parts))."-{$col}", $sum, 'Single part price'];
            } elseif ($count <= 4) {
                $pkg = (float) ($rate("PNT-J24-{$col}") ?? $sum);
                [$code, $total, $rule] = $pkg < $sum
                    ? ["PNT-J24-{$col}", $pkg, '2 – 4 parts price (lower than the parts added up)']
                    : [null, $sum, 'Parts added up (lower than the 2 – 4 parts price)'];
            } else {
                $code = "PNT-J5-{$col}";
                [$total, $rule] = [(float) ($rate($code) ?? $sum), '5+ parts price'];
            }
            $lines[] = ['code' => $code, 'service_id' => $code ? ($services[$code]->id ?? null) : null, 'qty' => 1, 'rate' => $total,
                'description' => 'Painting – '.implode(', ', $chosen).($count > 1 ? " ({$count} parts)" : '')." ({$where})"];
        }

        foreach (['PNT-MIR', 'PNT-RIM', 'PNT-RIM4', 'PNT-POLH', 'PNT-POLF'] as $code) {
            $n = max(0, (int) ($extras[$code] ?? 0));
            if ($n > 0 && $rate($code) !== null) {
                $name = preg_replace('/^Paint: /', 'Painting – ', $services[$code]->name);
                $lines[] = ['code' => $code, 'service_id' => $services[$code]->id, 'qty' => $n, 'rate' => $rate($code), 'description' => $name];
                $total += $n * $rate($code);
            }
        }

        return ['lines' => $lines, 'total' => round($total, 2), 'count' => $count, 'rule' => $rule, 'sum' => round($sum, 2)];
    }

    public const AREA_LABELS = ['W' => 'workshop', 'S' => 'spray booth'];
    public const PAINTER_LABELS = ['I' => 'our painter', 'E' => 'outside painter'];

    public const EXTRAS = [
        'PNT-MIR' => 'Side mirror (each)', 'PNT-RIM' => 'Rim (each)', 'PNT-RIM4' => 'Rims (all 4)',
        'PNT-POLH' => 'Car polish (half car)', 'PNT-POLF' => 'Car polish (full car)',
    ];
}
