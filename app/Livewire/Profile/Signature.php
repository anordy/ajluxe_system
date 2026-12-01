<?php

namespace App\Livewire\Profile;

use App\Support\Audit;
use App\Support\ImageData;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;

/** "My signature": printed on the invoices and insurance documents this user issues. */
class Signature extends Component
{
    public ?string $signatureData = null;

    public function save(): void
    {
        $this->validate(['signatureData' => 'required|string'], ['signatureData.required' => 'Choose a photo of your signature first.']);
        try {
            $path = ImageData::inkOnly(ImageData::store($this->signatureData, 'signatures'));
        } catch (\InvalidArgumentException $e) {
            $this->addError('signatureData', $e->getMessage());

            return;
        }
        $user = auth()->user();
        if ($user->signature_path) {
            Storage::disk('public')->delete($user->signature_path);
        }
        $user->forceFill(['signature_path' => $path])->save();
        $this->signatureData = null;
        $this->dispatch('signature-saved');
        Audit::log('Users', 'SIGNATURE', $user->username, 'Uploaded own signature');
        $this->dispatch('toast', message: 'Your signature is saved. It prints on the documents you issue.', type: 'success');
    }

    public function remove(): void
    {
        $user = auth()->user();
        if ($user->signature_path) {
            Storage::disk('public')->delete($user->signature_path);
            $user->forceFill(['signature_path' => null])->save();
        }
        $this->dispatch('toast', message: 'Signature removed.', type: 'success');
    }

    public function render()
    {
        return view('livewire.profile.signature', ['current' => auth()->user()->signature_path]);
    }
}
