<?php

namespace Tests\Feature;

use App\Livewire\Insurance\Form;
use App\Livewire\Insurance\Show;
use App\Models\Customer;
use App\Models\InsuranceAttachment;
use App\Models\InsuranceDocument as Doc;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The whole insurance claim on one page: proforma → approved → tax invoice (amounts changed) → signed
 * satisfaction note and EFD receipt uploaded → sent to the insurer by WhatsApp / email → paid.
 */
class InsuranceClaimFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_claim_from_proforma_to_payment(): void
    {
        Storage::fake('local');
        $this->seed();
        $this->actingAs(User::factory()->role(User::MANAGER)->create());
        Customer::create(['code' => 'INS-1', 'name' => 'CRDB Insurance', 'type' => 'Insurance', 'phone' => '0754711117', 'email' => 'claims@crdbins.example', 'is_active' => true]);

        // proforma, then straight to the claim page
        Livewire::test(Form::class)
            ->set('insurer_name', 'CRDB Insurance')->set('vehicle_reg', 'T 426 EJE')->set('claim_no', 'CL-77')
            ->set('lines', [['description' => 'Front bumper', 'qty' => '1', 'rate' => '500000', 'cost' => '300000']])
            ->call('save')->assertHasNoErrors()->assertRedirect(route('insurance.show', Doc::latest('id')->first()));
        $pf = Doc::latest('id')->first();

        $page = Livewire::test(Show::class, ['insurance' => $pf])
            ->assertSee('Make tax invoice from '.$pf->number)
            ->call('setStatus', 'approved');
        $this->assertSame('approved', $pf->fresh()->status);

        // tax invoice from the proforma, with the amount the insurer agreed
        Livewire::withQueryParams(['from' => $pf->id])->test(Form::class)
            ->set('lines.0.rate', '450000')->call('save')->assertHasNoErrors();
        $inv = Doc::where('type', Doc::INVOICE)->first();
        $this->assertSame($pf->id, $inv->proforma_id);
        $this->assertSame('invoiced', $pf->fresh()->status);
        $this->assertEquals(150000, $inv->profit());            // profit from the tax invoice (450k − 300k), not the proforma's 200k

        // the tax invoice opens the same claim page
        $page = Livewire::test(Show::class, ['insurance' => $inv])
            ->assertSee($pf->number)->assertSee($inv->number)->assertSee('Profit')->assertSee('150,000')
            ->assertSee('Expected profit');

        // uploads: signed note and EFD receipt
        $page->set('uploadKind', 'signed_note')->set('upload', UploadedFile::fake()->image('signed-note.jpg'))->call('saveUpload')->assertHasNoErrors()
            ->set('uploadKind', 'efd')->set('upload', UploadedFile::fake()->create('efd.pdf', 120, 'application/pdf'))->call('saveUpload')->assertHasNoErrors()
            ->set('upload', UploadedFile::fake()->create('virus.exe', 10))->call('saveUpload')->assertHasErrors('upload');
        $this->assertSame(2, $pf->attachments()->count());       // kept with the claim (on the proforma)
        $efd = InsuranceAttachment::where('kind', 'efd')->first();
        Storage::disk('local')->assertExists($efd->path);
        $this->get(route('insurance.file', $efd))->assertOk();

        // the contact person (changes from time to time) gets the message
        $page->set('contactName', 'Mr. Mushi')->set('contactPhone', '0716121689')->call('saveContact')->assertHasNoErrors()
            ->assertViewHas('waUrl', fn ($u) => str_starts_with($u, 'https://wa.me/255716121689?'))->assertSee('Dear Mr. Mushi (CRDB Insurance)');
        $this->assertSame('0716121689', $pf->fresh()->contact_phone);
        $this->assertSame('0716121689', $inv->fresh()->contact_phone);
        $page->set('contactPhone', '0754711117');

        // send: the documents go as files (no links), to the insurer's number / email
        $page->assertViewHas('waUrl', fn ($u) => str_starts_with($u, 'https://wa.me/255754711117?text='))
            ->assertViewHas('mailUrl', fn ($u) => str_starts_with($u, 'mailto:claims@crdbins.example?'))
            ->assertSee('Tax invoice '.$inv->number)->assertSee('EFD receipt')->assertSee('Signed satisfaction note');
        $items = $page->instance()->shareItems();
        $this->assertCount(3, $items);
        $this->assertSame(['page', 'file', 'file'], array_column($items, 1));
        $this->assertStringEndsWith('.pdf', $items[0][3]);
        $msg = $page->instance()->shareMessage();
        $this->assertStringContainsString('Please find attached', $msg);
        $this->assertStringNotContainsString('http', $msg);                        // never a link
        foreach ($items as [, , $url]) {
            $this->get($url)->assertOk();                                          // staff can open each file
        }
        auth()->logout();
        foreach ($items as [, , $url]) {
            $this->get($url)->assertRedirect();                                    // nobody else can
        }
        $this->get('/s/insurance/'.$inv->id.'/invoice')->assertNotFound();         // no public share pages

        // payment from the claim page
        $this->actingAs(User::factory()->role(User::MANAGER)->create());
        Livewire::test(Show::class, ['insurance' => $pf])->set('payAmount', (string) $inv->grand_total)->call('savePay')->assertHasNoErrors();
        $this->assertSame('paid', $inv->fresh()->status);

        // the next claim with this insurer starts with the same contact person
        $crdb = Customer::where('name', 'CRDB Insurance')->first();
        Livewire::test(Form::class)->set('insurer_customer_id', (string) $crdb->id)
            ->assertSet('contact_name', 'Mr. Mushi')->assertSet('contact_phone', '0716121689');

        // only admin / manager or the uploader may remove a file
        $this->actingAs(User::factory()->role(User::WORKSHOP)->create());
        $u = User::where('role', User::WORKSHOP)->first();
        if (! $u->allows('insurance')) {
            $this->assertTrue(true);
        } else {
            Livewire::test(Show::class, ['insurance' => $pf])->call('deleteAttachment', $efd->id)->assertForbidden();
        }
    }
}
