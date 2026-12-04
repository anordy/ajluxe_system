<?php

namespace App\Livewire\Concerns;

use App\Support\Tariff;

/**
 * The paint job calculator shared by the job card and the insurance form
 * (view: resources/views/partials/paint-calculator.blade.php). The page using it decides
 * what to do with Tariff::quote()'s lines in its own addPaintJob().
 */
trait PaintCalculator
{
    public string $paintArea = 'S';        // W workshop · S spray booth
    public string $paintPainter = 'I';     // I our painter · E outside painter
    public array $paintParts = [];         // part key => count
    public bool $paintFull = false;
    public array $paintExtras = [];        // PNT-… => count
    public string $paintBeating = '';      // panel beating amount, typed by the damage

    public function paintQuote(): array
    {
        return Tariff::quote($this->paintArea, $this->paintPainter, $this->paintParts, $this->paintFull, $this->paintExtras, max(0, (float) $this->paintBeating));
    }

    public function paintStep(string $key, int $by): void
    {
        $bag = str_starts_with($key, 'PNT-') ? 'paintExtras' : 'paintParts';
        $this->$bag[$key] = max(0, min(20, (int) ($this->$bag[$key] ?? 0) + $by));
    }

    protected function resetPaint(): void
    {
        $this->paintParts = [];
        $this->paintExtras = [];
        $this->paintFull = false;
        $this->paintBeating = '';
    }
}
