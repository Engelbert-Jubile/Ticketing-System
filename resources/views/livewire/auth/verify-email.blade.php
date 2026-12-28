<?php

use App\Livewire\Actions\Logout;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.guest')] class extends Component
{
    public function logout(Logout $logout): void
    {
        $logout();

        $this->redirect('/', navigate: true);
    }
}; ?>

<div>
    @include('auth.verification-code-form')

    <button wire:click="logout" type="button" class="mt-4 text-sm font-medium text-slate-600 hover:underline">
        {{ __('Logout') }}
    </button>
</div>
