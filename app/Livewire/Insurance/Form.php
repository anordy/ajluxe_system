<?php

namespace App\Livewire\Insurance;

use App\Models\InsuranceDocument as Doc;
use App\Models\Vehicle;
use App\Support\Audit;
use App\Support\Numbering;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

/** Create or edit an insurance proforma / tax invoice. ?type=invoice for a direct tax invoice, ?from=ID to invoice a proforma. */
class Form extends Component
{
    use \App\Livewire\Concerns\PaintCalculator;

    public bool $showPaint = false;

    public ?Doc $doc = null;

    public string $type = Doc::PROFORMA;
    public ?int $proformaId = null;

    public string $date = '';
    /** insurance company picked from Customers ('' = typed by hand) */
    public string $insurer_customer_id = '';
    public string $insurer_name = '';
    public string $insurer_vrn = '';
    public string $contact_name = '';
    public string $contact_phone = '';
    public string $contact_email = '';
    public string $insurer_address = '';
    public string $insurer_tin = '';
    public string $claim_no = '';
    public string $policy_no = '';
    public string $accident_date = '';
    public string $insured_name = '';
    public string $insured_phone = '';
    public string $vehicle_reg = '';
    public string $vehicle = '';
    public string $chassis_no = '';
    public string $labour_charge = '0';
    /** what we pay the panel beater / painter (never printed) */
    public string $labour_cost = '0';
    public string $vat_rate = '0';
    public string $notes = '';

    /** [['description', 'qty', 'rate', 'cost' (what we pay, per unit; never printed)], ...] */
    public array $lines = [];

    public function mount(?Doc $insurance = null): void
    {
        if ($insurance?->exists) {
            abort_if($insurance->status === 'cancelled' || $insurance->status === 'invoiced' || $insurance->status === 'paid', 403, 'This document can no longer be changed.');
            $this->doc = $insurance;
            $this->fillFrom($insurance);
            $this->type = $insurance->type;
            $this->proformaId = $insurance->proforma_id;
            $this->date = $insurance->date->toDateString();

            return;
        }

        $this->date = now()->toDateString();
        $this->vat_rate = rtrim(rtrim(number_format((float) setting('default_tax_rate', 0), 2, '.', ''), '0'), '.') ?: '0';
        $this->type = request()->query('type') === Doc::INVOICE ? Doc::INVOICE : Doc::PROFORMA;
        if ($from = Doc::where('type', Doc::PROFORMA)->whereNotIn('status', ['cancelled', 'invoiced', 'rejected'])->find((int) request()->query('from'))) {
            $this->type = Doc::INVOICE;
            $this->proformaId = $from->id;
            $this->fillFrom($from);
        }
        if (! $this->lines) {
            $this->lines = [self::blankLine()];
        }
    }

    private static function blankLine(): array
    {
        return ['description' => '', 'qty' => '1', 'rate' => '', 'cost' => ''];
    }

    public function canSeeCost(): bool
    {
        return Doc::canSeeCost();
    }

    private function fillFrom(Doc $d): void
    {
        $this->insurer_customer_id = (string) ($d->insurer_customer_id ?? '');
        $this->accident_date = $d->accident_date?->toDateString() ?? '';
        foreach (['insurer_name', 'insurer_address', 'insurer_tin', 'insurer_vrn', 'contact_name', 'contact_phone', 'contact_email', 'claim_no', 'policy_no', 'insured_name', 'insured_phone', 'vehicle_reg', 'vehicle', 'chassis_no', 'notes'] as $f) {
            $this->$f = (string) $d->$f;
        }
        $num = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.') ?: '0';
        $this->labour_charge = $num($d->labour_charge);
        $this->vat_rate = $num($d->vat_rate);
        // costs only reach the page for users allowed to see them
        $see = Doc::canSeeCost();
        $this->labour_cost = $see ? $num($d->labour_cost) : '0';
        $this->lines = $d->items->map(fn ($i) => ['description' => $i->description, 'qty' => $num($i->qty), 'rate' => $num($i->rate),
            'cost' => $see && (float) $i->cost ? $num($i->cost) : ''])->all();
    }

    /** Add the painting worked out by the garage rules as lines (every painted part named). */
    public function addPaintJob(): void
    {
        $q = $this->paintQuote();
        if (! $q['lines']) {
            $this->addError('paint', 'Choose the parts painted (or Full car), or type a panel beating amount.');

            return;
        }
        // drop the empty starting line
        $this->lines = array_values(array_filter($this->lines, fn ($l) => trim($l['description'] ?? '') !== '' || (float) ($l['rate'] ?? 0) > 0));
        foreach ($q['lines'] as $l) {
            $this->lines[] = ['description' => $l['description'], 'qty' => (string) $l['qty'], 'rate' => (string) $l['rate'], 'cost' => ''];
        }
        $this->resetPaint();
        $this->showPaint = false;
    }

    public function addLine(): void
    {
        $this->lines[] = self::blankLine();
    }

    public function removeLine(int $i): void
    {
        unset($this->lines[$i]);
        $this->lines = array_values($this->lines) ?: [self::blankLine()];
    }

    /** Choosing an insurance company from Customers fills its name, address, TIN and VRN. */
    public function updatedInsurerCustomerId(): void
    {
        $c = \App\Models\Customer::find((int) $this->insurer_customer_id);
        if (! $c) {
            $this->insurer_customer_id = '';

            return;
        }
        $this->insurer_name = $c->name;
        $this->insurer_address = (string) $c->address;
        $this->insurer_tin = (string) $c->tin;
        $this->insurer_vrn = (string) $c->vrn;
        $this->fillContact();
    }

    /** The contact person used last time for this insurer, else the insurer's own phone and email. */
    private function fillContact(): void
    {
        $last = Doc::where('insurer_name', trim($this->insurer_name))->where(fn ($q) => $q->whereNotNull('contact_phone')->orWhereNotNull('contact_email'))->latest('id')->first();
        $c = $this->insurer_customer_id !== '' ? \App\Models\Customer::find((int) $this->insurer_customer_id) : null;
        $this->contact_name = $this->contact_name ?: (string) ($last?->contact_name ?? '');
        $this->contact_phone = $this->contact_phone ?: (string) ($last?->contact_phone ?? $c?->phone ?? '');
        $this->contact_email = $this->contact_email ?: (string) ($last?->contact_email ?? $c?->email ?? '');
    }

    /** Picking an insurer we used before fills its address and TIN. */
    public function updatedInsurerName(): void
    {
        $last = Doc::where('insurer_name', trim($this->insurer_name))->latest('id')->first();
        if ($last) {
            $this->insurer_address = $this->insurer_address ?: (string) $last->insurer_address;
            $this->insurer_tin = $this->insurer_tin ?: (string) $last->insurer_tin;
        }
        $this->fillContact();
    }

    /**
     * A plate we know fills the car and chassis (from the insurer's copy when there is one)
     * and the insured owner (from the owner's own record).
     */
    public function updatedVehicleReg(): void
    {
        $reg = Vehicle::normalizeReg($this->vehicle_reg);
        $this->vehicle_reg = $reg;
        if ($reg === '' || Vehicle::isNoPlate($reg)) {
            return;                                         // no plate: type the car and chassis by hand
        }
        $mine = $this->insurer_customer_id !== '' ? Vehicle::plate($reg)->where('customer_id', (int) $this->insurer_customer_id)->first() : null;
        $owner = Vehicle::ownerRecord($reg);
        $car = $mine ?? $owner;
        if ($car) {
            $this->vehicle = $this->vehicle ?: trim($car->make.' '.$car->model.($car->year ? ' ('.$car->year.')' : ''));
            $this->chassis_no = $this->chassis_no ?: (string) $car->vin;
        }
        if ($owner && $owner->customer?->type !== 'Insurance') {
            $this->insured_name = $this->insured_name ?: (string) $owner->customer?->name;
            $this->insured_phone = $this->insured_phone ?: (string) $owner->customer?->phone;
        }
    }

    public function save()
    {
        $this->lines = array_values(array_filter($this->lines, fn ($l) => trim($l['description'] ?? '') !== '' || (float) ($l['rate'] ?? 0) > 0));
        $this->validate([
            'date'               => 'required|date',
            'insurer_name'       => 'required|string|max:255',
            'insurer_address'    => 'nullable|string|max:300',
            'insurer_tin'        => 'nullable|string|max:40',
            'insurer_vrn'        => 'nullable|string|max:40',
            'insurer_customer_id' => 'nullable|integer|exists:customers,id',
            'claim_no'           => 'nullable|string|max:60',
            'policy_no'          => 'nullable|string|max:60',
            'accident_date'      => 'nullable|date|before_or_equal:today',
            'insured_name'       => 'nullable|string|max:255',
            'insured_phone'      => 'nullable|string|max:40',
            'vehicle_reg'        => 'required|string|max:20',
            'chassis_no'         => [Vehicle::isNoPlate($this->vehicle_reg) ? 'required' : 'nullable', 'string', 'max:60'],
            'vehicle'            => 'nullable|string|max:100',
            'labour_charge'      => 'nullable|numeric|min:0',
            'vat_rate'           => 'nullable|numeric|min:0|max:100',
            'notes'              => 'nullable|string|max:1000',
            'lines'              => 'required|array|min:1',
            'lines.*.description' => 'required|string|max:255',
            'lines.*.qty'        => 'required|numeric|min:0.01',
            'lines.*.rate'       => 'required|numeric|min:0',
            'lines.*.cost'       => 'nullable|numeric|min:0',
            'labour_cost'        => 'nullable|numeric|min:0',
            'contact_name'       => 'nullable|string|max:120',
            'contact_phone'      => 'nullable|string|max:30',
            'contact_email'      => 'nullable|email|max:150',
        ], ['lines.required' => 'Add at least one item.'], [
            'insurer_name' => 'insurance company', 'vehicle_reg' => 'registration number', 'chassis_no' => 'chassis / VIN (needed when there is no plate)',
            'lines.*.description' => 'particulars', 'lines.*.qty' => 'quantity', 'lines.*.rate' => 'price', 'lines.*.cost' => 'cost', 'labour_cost' => 'labour cost',
        ]);
        $this->carryOverCosts();

        $t = Doc::totals($this->lines, (float) $this->labour_charge, (float) $this->vat_rate);
        $data = [
            'date' => $this->date, 'insurer_name' => trim($this->insurer_name), 'insurer_address' => trim($this->insurer_address) ?: null,
            'insurer_tin' => trim($this->insurer_tin) ?: null, 'insurer_vrn' => trim($this->insurer_vrn) ?: null,
            'contact_name' => trim($this->contact_name) ?: null, 'contact_phone' => trim($this->contact_phone) ?: null, 'contact_email' => trim($this->contact_email) ?: null,
            'claim_no' => trim($this->claim_no) ?: null, 'policy_no' => trim($this->policy_no) ?: null,
            'accident_date' => $this->accident_date ?: null,
            'insured_name' => trim($this->insured_name) ?: null, 'insured_phone' => trim($this->insured_phone) ?: null,
            'vehicle_reg' => Vehicle::normalizeReg($this->vehicle_reg), 'vehicle' => trim($this->vehicle) ?: null, 'chassis_no' => trim($this->chassis_no) ?: null,
            'materials_total' => $t['materials'], 'labour_charge' => max(0, (float) $this->labour_charge), 'vat_rate' => (float) $this->vat_rate,
            'vat_amount' => $t['vat'], 'grand_total' => $t['total'], 'labour_cost' => max(0, (float) $this->labour_cost),
            'cost_total' => self::costTotal($this->lines, (float) $this->labour_cost), 'notes' => trim($this->notes) ?: null,
        ];

        $doc = DB::transaction(function () use (&$data) {
            $data['insurer_customer_id'] = $this->rememberInsurer($data);
            $this->rememberVehicle($data);
            if ($this->doc) {
                $doc = $this->doc;
                if (! $doc->isProforma() && (float) $doc->paid_amount > $data['grand_total']) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['lines' => 'The total cannot be less than what the insurer already paid ('.money($doc->paid_amount).').']);
                }
                $doc->update($data + (! $doc->isProforma() ? ['status' => (float) $doc->paid_amount > 0 ? 'part_paid' : 'unpaid'] : []));
                $doc->items()->delete();
                Audit::log('Insurance', 'EDIT', $doc->number, money($data['grand_total']));
            } else {
                $isProforma = $this->type === Doc::PROFORMA;
                $doc = Doc::create($data + [
                    'type' => $this->type, 'number' => Numbering::next($isProforma ? 'insurance_proforma' : 'insurance_invoice'),
                    'status' => $isProforma ? 'draft' : 'unpaid', 'proforma_id' => $this->proformaId, 'created_by' => auth()->id(),
                ]);
                if ($this->proformaId) {
                    Doc::whereKey($this->proformaId)->update(['status' => 'invoiced']);
                }
                Audit::log('Insurance', 'CREATE', $doc->number, $data['insurer_name'].' · '.$data['vehicle_reg'].' · '.money($data['grand_total']));
            }
            foreach ($this->lines as $i => $l) {
                $doc->items()->create(['position' => $i, 'description' => trim($l['description']), 'qty' => (float) $l['qty'],
                    'rate' => (float) $l['rate'], 'cost' => max(0, (float) ($l['cost'] ?? 0)), 'amount' => round((float) $l['qty'] * (float) $l['rate'], 2)]);
            }

            return $doc;
        });

        session()->flash('toast', ['message' => $doc->number.' saved.', 'type' => 'success']);

        // straight to the claim page: print, upload the EFD receipt / signed note, send to the insurer
        session()->flash('toast', $doc->number.' saved.');

        return $this->redirect(route('insurance.show', $doc), navigate: true);
    }

    /** What we paid: each line's cost × qty, plus what we pay for labour. */
    public static function costTotal(array $lines, float $labourCost): float
    {
        $sum = max(0, $labourCost);
        foreach ($lines as $l) {
            $sum += max(0, (float) ($l['qty'] ?? 0)) * max(0, (float) ($l['cost'] ?? 0));
        }

        return round($sum, 2);
    }

    /**
     * A user who can't see costs never had them on the page: keep what was saved
     * (matched by particulars), and when invoicing a proforma take the proforma's.
     */
    private function carryOverCosts(): void
    {
        if (Doc::canSeeCost()) {
            return;
        }
        $source = $this->doc ?? ($this->proformaId ? Doc::find($this->proformaId) : null);
        if (! $source) {
            return;
        }
        $old = $source->items->groupBy(fn ($i) => mb_strtolower(trim($i->description)));
        foreach ($this->lines as $k => $l) {
            $this->lines[$k]['cost'] = (string) (float) ($old->get(mb_strtolower(trim($l['description'])))?->first()?->cost ?? 0);
        }
        $this->labour_cost = (string) (float) $source->labour_cost;
    }

    /**
     * Keep the insurance company in Customers (type Insurance) so its TIN and VRN are remembered:
     * update the chosen one with what was typed, or add a new one the first time.
     */
    private function rememberInsurer(array $data): int
    {
        $fields = ['address' => $data['insurer_address'], 'tin' => $data['insurer_tin'], 'vrn' => $data['insurer_vrn']];
        $c = $this->insurer_customer_id !== '' ? \App\Models\Customer::find((int) $this->insurer_customer_id) : null;
        $c ??= \App\Models\Customer::where('type', 'Insurance')->whereRaw('LOWER(name) = ?', [mb_strtolower($data['insurer_name'])])->first();
        if ($c) {
            // fill in what the customer card is missing; never wipe what it has
            $c->fill(array_filter($fields, fn ($v, $k) => $v !== null && $v !== '' && blank($c->$k), ARRAY_FILTER_USE_BOTH))->save();

            return $c->id;
        }
        $c = \App\Models\Customer::create(['code' => Numbering::code('customer', 'CUS'), 'name' => $data['insurer_name'], 'type' => 'Insurance', 'is_active' => true] + $fields);
        Audit::log('Customers', 'CREATE', $c->code, $c->name.' (insurance company, from '.($this->type === Doc::PROFORMA ? 'proforma' : 'tax invoice').')');

        return $c->id;
    }

    /** Keep the car under the insurance company too, so it is in that insurer's plate list next time. */
    private function rememberVehicle(array $data): void
    {
        $insurerId = $data['insurer_customer_id'];
        if (Vehicle::isNoPlate($data['vehicle_reg'])) {
            // no plate: keep it only when the chassis tells it apart, and only once
            if (! $data['chassis_no'] || Vehicle::where('customer_id', $insurerId)->where('vin', $data['chassis_no'])->exists()) {
                return;
            }
        } elseif (Vehicle::plate($data['vehicle_reg'])->where('customer_id', $insurerId)->exists()
            || Vehicle::plateProblem($data['vehicle_reg'], $insurerId) !== null) {
            return;
        }
        $from = Vehicle::ownerRecord($data['vehicle_reg']);
        [$make, $model] = $from ? [$from->make, $from->model] : array_pad(explode(' ', (string) $data['vehicle'], 2), 2, null);
        Vehicle::create([
            'customer_id' => $insurerId, 'reg_no' => $data['vehicle_reg'], 'make' => $make, 'model' => $model,
            'year' => $from?->year, 'fuel_type' => $from?->fuel_type, 'color' => $from?->color, 'vin' => $data['chassis_no'] ?? $from?->vin,
            'engine_no' => $from?->engine_no, 'notes' => 'Insured car'.($data['insured_name'] ? ' of '.$data['insured_name'] : ''),
        ]);
    }

    public function render()
    {
        $t = Doc::totals($this->lines, (float) $this->labour_charge, (float) $this->vat_rate);
        $title = ($this->doc ? 'Edit ' : 'New ').($this->type === Doc::PROFORMA ? 'proforma invoice' : 'tax invoice');

        return view('livewire.insurance.form', [
            'totals'   => $t,
            'seeCost'  => $see = Doc::canSeeCost(),
            'costs'    => $see ? self::costTotal($this->lines, (float) $this->labour_cost) : 0,
            'insurers' => \App\Models\Customer::where('type', 'Insurance')->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            // the chosen insurer's cars; all cars while no insurer is chosen
            'vehicles' => Vehicle::with('customer:id,name')->when($this->insurer_customer_id !== '', fn ($q) => $q->where('customer_id', (int) $this->insurer_customer_id))
                ->orderBy('reg_no')->limit(1000)->get(['id', 'reg_no', 'make', 'model', 'vin', 'customer_id']),
            'from'     => $this->proformaId ? Doc::find($this->proformaId) : null,
        ])->title(ucfirst($title));
    }
}
