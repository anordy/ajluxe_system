<?php

namespace Tests\Feature;

use App\Livewire\JobCards\Show;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\JobCardManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** A job card payment recorded as fully paid when only an advance came in can be corrected by admin / manager. */
class PaymentEditTest extends TestCase
{
    use RefreshDatabase;

    private function invoicedJob(): array
    {
        $c = Customer::create(['code' => 'CUS-1', 'name' => 'Mgosi', 'type' => 'Individual', 'is_active' => true]);
        $v = Vehicle::create(['customer_id' => $c->id, 'reg_no' => 'T 340 EHH', 'make' => 'Subaru']);
        $m = app(JobCardManager::class);
        $job = $m->create(['customer_id' => $c->id, 'vehicle_id' => $v->id, 'complaints' => 'Service', 'priority' => 'Normal']);
        $m->addItem($job, ['type' => 'service', 'description' => 'Labour', 'qty' => 1, 'rate' => 300000]);
        $inv = $m->generateInvoice($job->fresh());

        return [$m, $job, $inv];
    }

    public function test_manager_lowers_a_payment_from_the_job_card(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->role(User::MANAGER)->create());
        [$m, $job, $inv] = $this->invoicedJob();
        $pay = $m->recordPayment(null, $inv, 300000, 'Cash');               // marked fully paid by mistake
        $this->assertSame(Invoice::PAID, $inv->fresh()->status);

        Livewire::test(Show::class, ['jobCard' => $job->fresh()])
            ->assertSee('Change amount')
            ->call('startEditPayment', $pay->id)->assertSet('editPaymentAmount', '300000')
            ->set('editPaymentAmount', '100000')->call('saveEditPayment')->assertHasErrors('editPaymentReason')
            ->set('editPaymentReason', 'only an advance was paid')->call('saveEditPayment')->assertHasNoErrors()
            ->assertSet('editPaymentId', null);

        $inv->refresh();
        $this->assertEquals(100000, (float) $pay->fresh()->amount);
        $this->assertEquals(200000, (float) $inv->balance);
        $this->assertSame(Invoice::PARTIAL, $inv->status);
        $this->assertStringContainsString('only an advance was paid', $pay->fresh()->note);
        $this->assertTrue(AuditLog::where('action', 'EDIT')->where('module', 'Payments')->exists());
    }

    public function test_overpaying_is_allowed_and_shown(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->role(User::ADMIN)->create());
        [$m, $job, $inv] = $this->invoicedJob();
        $pay = $m->recordPayment(null, $inv, 350000, 'Cash');               // more than the 300,000 total
        $this->assertEquals(-50000, (float) $inv->fresh()->balance);
        $this->assertSame(Invoice::PAID, $inv->fresh()->status);
        $m->editPayment($pay, 400000, 'customer added a tip');              // raising is allowed too
        $this->assertEquals(-100000, (float) $inv->fresh()->balance);
        Livewire::test(Show::class, ['jobCard' => $job->fresh()])->assertSee('Overpaid')->assertSee('100,000');
    }

    public function test_other_roles_cannot_change_payments(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->role(User::MANAGER)->create());
        [$m, $job, $inv] = $this->invoicedJob();
        $pay = $m->recordPayment(null, $inv, 300000, 'Cash');

        foreach ([User::WORKSHOP, User::STAFF] as $role) {
            $this->actingAs(User::factory()->role($role)->create());
            $this->assertFalse(JobCardManager::canEditPayments());
            try {
                $m->editPayment($pay->fresh(), 100000, 'try');
                $this->fail('should be refused');
            } catch (\App\Exceptions\BusinessRuleException $e) {
                $this->assertStringContainsString('admin or a manager', $e->getMessage());
            }
        }
        $this->actingAs(User::factory()->role(User::WORKSHOP)->create());
        Livewire::test(Show::class, ['jobCard' => $job->fresh()])->assertDontSee('Change amount')
            ->call('startEditPayment', $pay->id)->assertForbidden();
        $this->assertEquals(300000, (float) $pay->fresh()->amount);
    }
}
