<?php

namespace App\Console\Commands;

use App\Models\Part;
use App\Models\StockMovement;
use App\Support\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Finds stock that may have been counted twice after the old-system import, and reverses the entries you choose.
 *
 *   php artisan stock:check-opening                 report only (also saved as a CSV to open in Excel)
 *   php artisan stock:check-opening --fix=12,40     reverse movements 12 and 40 (ids from the report)
 *   php artisan stock:check-opening --fix=likely    reverse every entry the report marks LIKELY
 *   php artisan stock:check-opening --notes         how the opening / adjustment entries are named in this database
 *
 * Nothing is deleted: a fix records an adjustment that takes the extra quantity back out, with a note saying why.
 */
class CheckOpeningStock extends Command
{
    protected $signature = 'stock:check-opening {--fix= : movement ids to reverse (comma separated), or "likely"} {--force : do not ask for confirmation} {--notes : list how opening / adjustment entries are named in this database}';

    protected $description = 'Find stock added twice for parts that already had opening stock from the old system, and reverse chosen entries';


    public function handle(): int
    {
        $this->reversedIds = null;
        if ($this->option('notes')) {
            $this->notes();

            return self::SUCCESS;
        }
        $findings = $this->sameParts()->concat($this->duplicateParts())->values();

        if ($findings->isEmpty()) {
            $this->info('No double entries found: no part has a second opening stock or old-system stock added later.');

            return self::SUCCESS;
        }

        $this->table(['Move id', 'How sure', 'Part (SKU)', 'Stock now', 'Entry', 'Qty in', 'Date', 'By', 'Why it looks double'],
            $findings->map(fn ($f) => [$f['id'], $f['sure'], $f['part'], $f['stock'], $f['entry'], $f['qty'], $f['date'], $f['by'], $f['why']])->all());

        $csv = "Move id,How sure,Part,SKU,Stock now,Entry,Qty in,Date,By,Why\n".$findings->map(fn ($f) => collect([$f['id'], $f['sure'], $f['name'], $f['sku'], $f['stock'], $f['entry'], $f['qty'], $f['date'], $f['by'], $f['why']])
            ->map(fn ($v) => '"'.str_replace('"', '""', (string) $v).'"')->implode(','))->implode("\n");
        Storage::disk('local')->put('stock-check-opening.csv', $csv);
        $this->line('Saved for Excel: '.Storage::disk('local')->path('stock-check-opening.csv'));
        $this->newLine();
        $this->line($findings->count().' entries to review ('.$findings->where('sure', 'LIKELY')->count().' likely, '.$findings->where('sure', 'CHECK')->count().' to check by hand).');

        $fix = trim((string) $this->option('fix'));
        if ($fix === '') {
            $this->line('Nothing was changed. To reverse entries: --fix=ID,ID… (or --fix=likely).');

            return self::SUCCESS;
        }

        $ids = strtolower($fix) === 'likely'
            ? $findings->where('sure', 'LIKELY')->pluck('id')->all()
            : array_values(array_filter(array_map('intval', explode(',', $fix))));
        $chosen = $findings->whereIn('id', $ids);
        $unknown = array_diff($ids, $chosen->pluck('id')->all());
        if ($unknown) {
            $this->error('Not in this report (not reversed): '.implode(', ', $unknown));
        }
        if ($chosen->isEmpty()) {
            return self::FAILURE;
        }
        if (! $this->option('force') && ! $this->confirm('Reverse '.$chosen->count().' entries (total '.rtrim(rtrim(number_format($chosen->sum('qty'), 2), '0'), '.').' pieces taken back out)?')) {
            return self::SUCCESS;
        }

        foreach ($chosen as $f) {
            DB::transaction(function () use ($f) {
                $m = StockMovement::lockForUpdate()->findOrFail($f['id']);
                $part = Part::withTrashed()->findOrFail($m->part_id);
                $qty = (float) $m->qty_in;
                $stock = (float) $part->stock_qty;
                $take = min($qty, max(0, $stock));      // never below 0: what was already sold stays sold
                if ($take <= 0) {
                    $this->warn("#{$m->id} {$part->sku}: stock is already 0, nothing to take out.");

                    return;
                }
                StockMovement::record($part, 'adjustment', out: $take, unitCost: (float) $part->purchase_price,
                    note: "Reversed double entry: movement #{$m->id} ({$f['entry']}, {$f['date']}) — part already had opening stock from the old system");
                Audit::log('Stock', 'ADJUST', $part->sku, "-{$take} reversing double entry #{$m->id}");
                $this->info("#{$m->id} {$part->sku}: took out {$take}".($take < $qty ? " (only {$take} of {$qty} left in stock)" : '').'. Stock now '.(float) $part->fresh()->stock_qty.'.');
            });
        }

        return self::SUCCESS;
    }

    /**
     * Per part, every "opening-like" stock-in in date order: any Opening stock entry (whatever its wording, including
     * a second "Opening stock (old system)"), and adjustments that added stock with a reason about the old system /
     * opening stock. The first one is the real opening stock and is kept; every later one is listed.
     */
    private function sameParts(): Collection
    {
        $like = StockMovement::with(['part', 'user'])->where('qty_in', '>', 0)
            ->where(fn ($q) => $q->where('type', 'opening')
                ->orWhere(fn ($q) => $q->where('type', 'adjustment')->where(fn ($q) => $q
                    ->where('note', 'like', '%old%')->orWhere('note', 'like', '%opening%')->orWhere('note', 'like', '%zamani%')
                    ->orWhere('note', 'like', '%system%')->orWhere('note', 'like', '%awali%')->orWhere('note', 'like', '%import%'))))
            ->orderBy('date')->orderBy('id')->get()
            ->reject(fn ($m) => in_array($m->id, $this->reversed(), true))
            ->groupBy('part_id');

        return $like->filter(fn ($rows) => $rows->count() > 1)->flatMap(function ($rows) {
            $base = $rows->first();
            return $rows->slice(1)->map(function (StockMovement $m) use ($base) {
                $same = abs((float) $m->qty_in - (float) $base->qty_in) < 0.001;
                $what = $m->type === 'opening' ? 'another opening stock "'.$m->note.'"' : 'stock added, reason "'.$m->note.'"';

                return $this->row($m, $same || $m->type === 'opening' ? 'LIKELY' : 'CHECK',
                    $what.' after the first opening of '.(float) $base->qty_in.' ("'.$base->note.'", '.$base->date?->format('d M Y').')'.($same ? ' — same quantity' : ''));
            });
        })->values();
    }

    /** What the opening / old-system stock entries are called in this database, with how many of each. */
    private function notes(): void
    {
        $rows = StockMovement::where('qty_in', '>', 0)->whereIn('type', ['opening', 'adjustment'])
            ->selectRaw('type, note, count(*) as n, count(distinct part_id) as parts, sum(qty_in) as qty')
            ->groupBy('type', 'note')->orderBy('type')->orderByDesc('n')->get();
        $this->table(['Type', 'Note / reason', 'Entries', 'Parts', 'Qty in'],
            $rows->map(fn ($r) => [$r->type, $r->note ?: '(none)', $r->n, $r->parts, (float) $r->qty])->all());
        $twice = StockMovement::where('type', 'opening')->select('part_id')->groupBy('part_id')->havingRaw('count(*) > 1')->get()->count();
        $this->line("Parts with more than one opening stock entry: {$twice}");
    }

    /** A part created in this system with opening stock, when an imported part with the same name or OEM no. already existed. */
    private function duplicateParts(): Collection
    {
        $importedIds = StockMovement::where('type', 'opening')->where(fn ($q) => $q->where('note', 'like', '%old%')->orWhere('note', 'like', '%import%'))
            ->pluck('part_id')->unique()->all();
        $imported = Part::whereIn('id', $importedIds)->get(['id', 'sku', 'name', 'oem_no']);
        $key = fn ($s) => preg_replace('/[^a-z0-9]+/', '', mb_strtolower((string) $s));
        $byName = $imported->groupBy(fn ($p) => $key($p->name));
        $byOem = $imported->filter(fn ($p) => $key($p->oem_no) !== '')->groupBy(fn ($p) => $key($p->oem_no));

        return StockMovement::with(['part', 'user'])->where('type', 'opening')->where('qty_in', '>', 0)
            ->whereNotIn('part_id', $importedIds)
            ->whereNotIn('id', $this->reversed())
            ->get()
            ->map(function (StockMovement $m) use ($byName, $byOem, $key) {
                $p = $m->part;
                $twin = ($key($p?->oem_no) !== '' ? $byOem->get($key($p->oem_no))?->first() : null) ?? $byName->get($key($p?->name))?->first();

                return $twin ? $this->row($m, $key($p->oem_no) !== '' && $key($p->oem_no) === $key($twin->oem_no) ? 'LIKELY' : 'CHECK',
                    "new part with opening stock, but {$twin->sku} \"{$twin->name}\" was already imported (same ".($key($p->oem_no) !== '' && $key($p->oem_no) === $key($twin->oem_no) ? 'OEM no.' : 'name').')') : null;
            })->filter();
    }

    /** Movements already reversed by this command (so they don't show again). */
    private ?array $reversedIds = null;

    private function reversed(): array
    {
        return $this->reversedIds ??= StockMovement::where('note', 'like', 'Reversed double entry: movement #%')->pluck('note')
            ->map(fn ($n) => preg_match('/movement #(\d+)/', $n, $x) ? (int) $x[1] : null)->filter()->values()->all();
    }

    private function row(StockMovement $m, string $sure, string $why): array
    {
        return ['id' => $m->id, 'sure' => $sure, 'part' => mb_strimwidth((string) $m->part?->name, 0, 32, '…').' ('.$m->part?->sku.')',
            'name' => $m->part?->name, 'sku' => $m->part?->sku, 'stock' => (float) $m->part?->stock_qty,
            'entry' => StockMovement::TYPES[$m->type] ?? $m->type, 'qty' => (float) $m->qty_in,
            'date' => $m->date?->format('d M Y H:i'), 'by' => $m->user?->name ?? '—', 'why' => $why];
    }
}
