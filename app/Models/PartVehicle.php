<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A part fits this car model (and engine, when set). */
class PartVehicle extends Model
{
    protected $fillable = ['part_id', 'car_model_id', 'car_engine_id', 'year_from', 'year_to'];

    protected $casts = ['year_from' => 'integer', 'year_to' => 'integer'];

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }

    public function carModel(): BelongsTo
    {
        return $this->belongsTo(CarModel::class);
    }

    public function engine(): BelongsTo
    {
        return $this->belongsTo(CarEngine::class, 'car_engine_id');
    }

    public function label(): string
    {
        return ($this->carModel?->name() ?? '?').' '.self::yearsText($this->year_from, $this->year_to)
            .($this->engine ? ' – '.$this->engine->shortLabel() : '');
    }

    /** "2008–2013", "2008 on", "up to 2013" or "all years" */
    public static function yearsText(?int $from, ?int $to): string
    {
        return match (true) {
            $from && $to => $from === $to ? (string) $from : $from.'–'.$to,
            (bool) $from => $from.' on',
            (bool) $to   => 'up to '.$to,
            default      => 'all years',
        };
    }
}
