<?php

namespace Tests\Feature;

use App\Livewire\Insurance\Form;
use App\Models\InsuranceDocument as Doc;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** The Repairs Satisfaction Note prints from an insurance proforma / tax invoice, filled in from it. */
class InsuranceSatisfactionNoteTest extends TestCase
{
    use RefreshDatabase;

    public function test_note_is_left_blank_for_the_owner_to_fill_by_hand(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->role(User::MANAGER)->create());
        Livewire::test(Form::class)
            ->set('insurer_name', 'CRDB Insurance')->set('vehicle_reg', 'T 426 EJE')->set('insured_name', 'Juventus Christopher')
            ->set('claim_no', 'CL-456')
            ->set('lines', [['description' => 'Front bumper', 'qty' => '1', 'rate' => '300000', 'cost' => '']])
            ->call('save')->assertHasNoErrors();
        $doc = Doc::latest('id')->first();

        $html = $this->get(route('print.insurance-note', $doc).'?noprint')->assertOk()
            ->assertSee('REPAIRS SATISFACTION NOTE')->assertSee('I hereby acknowledge')
            ->assertDontSee('T 426 EJE')->assertDontSee('CRDB Insurance')->assertDontSee('Juventus Christopher')
            ->assertDontSee('CL-456')->assertDontSee($doc->number)->assertDontSee('Prepared by')->assertDontSee('released by')
            ->getContent();
        $this->assertSame(8, substr_count($html, 'class="blank"'));   // garage, plate, insurer, day, month + name, signature, date
        $this->assertStringNotContainsString('received from <b>', $html);  // the garage name is written by the owner too
        $this->assertStringContainsString(mb_strtoupper(now()->format('d M Y')), $html); // stamp with today's date
        $this->assertStringNotContainsString(mb_strtoupper(now()->format('d M Y')), $this->get(route('print.insurance-note', $doc).'?noprint&nostamp')->getContent());
        $this->get(route('print.insurance', $doc).'?noprint')->assertSee('Satisfaction note');

        $this->actingAs(User::factory()->role(User::MECHANIC)->create());
        $this->get(route('print.insurance-note', $doc))->assertForbidden();
    }
}
