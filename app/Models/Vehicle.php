<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Vehicle extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'customer_id', 'reg_no', 'make', 'model', 'year', 'fuel_type', 'color',
        'vin', 'engine_no', 'odometer', 'notes',
    ];

    protected function casts(): array
    {
        return ['year' => 'integer', 'odometer' => 'integer'];
    }

    /** "t 123 abc" -> "T 123 ABC" (single spaces, upper case) */
    /** What a car without a registration number is saved as; any number of cars may share it. */
    public const NO_PLATE = 'NO PLATE';

    /** Ways staff write "no plate" that all mean the same. */
    private const NO_PLATE_WORDS = ['NOPLATE', 'NOPLATENUMBER', 'NOREG', 'NA', 'N/A', 'NONE', '-', '--', 'TBA', 'UNREGISTERED', 'NEW', 'NEWCAR'];

    public static function normalizeReg(string $reg): string
    {
        $reg = strtoupper(preg_replace('/\s+/', ' ', trim($reg)));

        return in_array(str_replace([' ', '.'], '', $reg), self::NO_PLATE_WORDS, true) ? self::NO_PLATE : $reg;
    }

    public static function isNoPlate(?string $reg): bool
    {
        return self::normalizeReg((string) $reg) === self::NO_PLATE;
    }

    public function hasPlate(): bool
    {
        return ! self::isNoPlate($this->reg_no);
    }

    /** Same plate, spaces and case ignored. */
    public function scopePlate($q, string $reg)
    {
        return $q->whereRaw("REPLACE(UPPER(reg_no), ' ', '') = ?", [str_replace(' ', '', self::normalizeReg($reg))]);
    }

    /** The car's real owner record for a plate: not the copy kept under an insurance company. */
    public static function ownerRecord(string $reg): ?self
    {
        if (self::isNoPlate($reg)) {
            return null;                                   // "NO PLATE" is shared by many cars
        }

        return self::plate($reg)->with('customer')->get()
            ->sortBy(fn ($v) => $v->customer?->type === 'Insurance' ? 1 : 0)->first();
    }

    /**
     * Why this plate cannot be saved for this owner, or null when it can. A plate may belong to one
     * owner, and may also be listed under any number of insurance companies (once each).
     */
    public static function plateProblem(string $reg, int $customerId, ?int $ignoreId = null): ?string
    {
        if (self::isNoPlate($reg)) {
            return null;
        }
        $others = self::withTrashed()->plate($reg)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->with('customer')->get();
        if ($others->contains('customer_id', $customerId)) {
            return 'This customer already has this registration number.';
        }
        $insurer = Customer::withTrashed()->find($customerId)?->type === 'Insurance';
        $owner = $others->first(fn ($v) => $v->customer?->type !== 'Insurance');
        if (! $insurer && $owner) {
            return 'This registration number is already registered under '.($owner->customer?->name ?? 'another customer')
                .'. A plate can be added again only under an insurance company.';
        }

        return null;
    }

    /**
     * For a car without a plate the chassis is what tells it apart: the same chassis may belong to
     * one owner (plus copies under insurance companies). Null when it is fine.
     */
    public static function chassisProblem(?string $vin, int $customerId, ?int $ignoreId = null): ?string
    {
        $vin = strtoupper(trim((string) $vin));
        if ($vin === '') {
            return null;
        }
        $others = self::whereRaw('UPPER(vin) = ?', [$vin])->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->with('customer')->get();
        if ($others->contains('customer_id', $customerId)) {
            return 'This customer already has a car with this chassis number.';
        }
        $owner = $others->first(fn ($v) => $v->customer?->type !== 'Insurance');
        if ($owner && Customer::withTrashed()->find($customerId)?->type !== 'Insurance') {
            return 'This chassis number is already registered ('.$owner->reg_no.') under '.($owner->customer?->name ?? 'another customer').'.';
        }

        return null;
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function title(): string
    {
        $plate = $this->hasPlate() ? $this->reg_no : self::NO_PLATE.($this->vin ? ' ('.$this->vin.')' : '');

        return trim($plate.' · '.trim($this->make.' '.$this->model), ' ·');
    }

    public function scopeSearch(Builder $q, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $q;
        }
        $compact = str_replace(' ', '', $term);

        return $q->where(fn ($q) => $q
            ->where('reg_no', 'like', "%{$term}%")
            ->orWhereRaw("REPLACE(reg_no, ' ', '') like ?", ["%{$compact}%"])
            ->orWhere('make', 'like', "%{$term}%")
            ->orWhere('model', 'like', "%{$term}%")
            ->orWhere('vin', 'like', "%{$term}%")
            ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%")));
    }

    public function deleteBlocker(): ?string
    {
        return DB::table('job_cards')->where('vehicle_id', $this->id)->exists()
            ? 'This vehicle has job cards and cannot be deleted.'
            : null;
    }
}
