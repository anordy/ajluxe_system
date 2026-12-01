<?php

namespace Tests\Feature;

use App\Livewire\Settings\Edit;
use App\Models\InsuranceDocument as Doc;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class StampSignatureTest extends TestCase
{
    use RefreshDatabase;

    private function doc(): Doc
    {
        $d = Doc::create(['type' => 'invoice', 'number' => 'TI-2026-0009', 'date' => now(), 'status' => 'unpaid', 'insurer_name' => 'CRDB Insurance',
            'vehicle_reg' => 'T 426 EJE', 'materials_total' => 100, 'grand_total' => 100]);
        $d->items()->create(['description' => 'Bonnet', 'qty' => 1, 'rate' => 100, 'amount' => 100]);

        return $d;
    }

    public function test_tin_and_second_phone_are_filled_and_printed(): void
    {
        $this->seed();
        $this->assertSame('141-232-332', Settings::get('tin'));
        $this->assertSame('+255 754 711 117', Settings::get('phone2'));
        $this->actingAs(User::factory()->role('admin')->create());

        $this->get(route('print.insurance', $this->doc()))->assertOk()
            ->assertSee('141-232-332')->assertSee('+255 754 711 117')
            ->assertSee(mb_strtoupper(now()->format('d M Y')))          // stamp shows the day it is printed
            ->assertSee('KIJITONYAMA, DAR ES SALAAM')->assertSee('P.O. Box 14113');
    }

    public function test_signature_upload_and_switching_the_stamp_off(): void
    {
        Storage::fake('public');
        $this->seed();
        $this->actingAs(User::factory()->role('admin')->create());
        $img = imagecreatetruecolor(60, 30);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        imageline($img, 5, 20, 55, 8, imagecolorallocate($img, 20, 30, 120));
        ob_start(); imagepng($img); $png = 'data:image/png;base64,'.base64_encode(ob_get_clean());

        Livewire::test(Edit::class)->set('signatureData', $png)
            ->set('s.phone2', '+255 754 711 117')->call('save')->assertHasNoErrors();
        $path = Settings::get('signature_path');
        $this->assertStringEndsWith('-ink.png', $path);
        $pic = imagecreatefromstring(Storage::disk('public')->get($path));
        $this->assertSame(127, (imagecolorat($pic, 0, 0) >> 24) & 0x7F);      // white paper made see-through

        $doc = $this->doc();
        $this->get(route('print.insurance', $doc))->assertSee($path)->assertSee('Prepared by')->assertSee('Without stamp');
        $this->get(route('print.insurance', $doc).'?nostamp')->assertSee($path)->assertDontSee('Stamp of');   // signature stays

        Livewire::test(Edit::class)->set('s.stamp_on_print', '0')->call('save')->assertHasNoErrors();
        $this->get(route('print.insurance', $doc))->assertSee($path)->assertDontSee('Stamp of');
    }

    public function test_each_user_prints_their_own_signature(): void
    {
        Storage::fake('public');
        $this->seed();
        $img = imagecreatetruecolor(60, 30);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        imageline($img, 5, 20, 55, 8, imagecolorallocate($img, 20, 30, 120));
        ob_start(); imagepng($img); $png = 'data:image/png;base64,'.base64_encode(ob_get_clean());
        $doc = $this->doc();

        $juma = User::factory()->role('manager')->create(['name' => 'Juma Ali']);
        $this->actingAs($juma);
        $this->get(route('password.change'))->assertOk()->assertSee('My Signature');
        Livewire::test(\App\Livewire\Profile\Signature::class)->set('signatureData', $png)->call('save')->assertHasNoErrors();
        $jumaSig = $juma->fresh()->signature_path;
        $this->assertNotNull($jumaSig);
        $this->get(route('print.insurance', $doc))->assertSee($jumaSig)->assertSee('Juma Ali');

        $neema = User::factory()->role('manager')->create(['name' => 'Neema John']);
        $this->actingAs($neema);
        $this->get(route('print.insurance', $doc))->assertDontSee($jumaSig)->assertSee('Neema John');
    }

    public function test_the_issuing_users_own_signature_prints(): void
    {
        Storage::fake('public');
        $this->seed();
        $me = User::factory()->role('admin')->create(['name' => 'Neema Juma']);
        Storage::disk('public')->put('signatures/neema-ink.png', 'x');
        $me->forceFill(['signature_path' => 'signatures/neema-ink.png'])->save();
        Settings::set(['signature_path' => 'branding/company-ink.png']);
        $this->actingAs($me);
        $doc = $this->doc();

        $this->get(route('print.insurance', $doc))->assertSee('signatures/neema-ink.png')->assertDontSee('branding/company-ink.png')
            ->assertSee('Prepared by: <b style="color:#16181B">Neema Juma</b>', false);
        // the signature stays when printing without the stamp
        $this->get(route('print.insurance', $doc).'?nostamp')->assertSee('signatures/neema-ink.png')->assertDontSee('Stamp of');

        // someone without their own signature gets the company one
        $this->actingAs(User::factory()->role('admin')->create());
        $this->get(route('print.insurance', $doc))->assertSee('branding/company-ink.png');
    }
}
