<?php

namespace App\Livewire\Settings;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class SettingsPage extends Component
{
    public string $tab = 'hours';

    public function render(): View
    {
        return view('livewire.settings.settings-page');
    }
}
