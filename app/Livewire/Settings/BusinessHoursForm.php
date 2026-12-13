<?php

namespace App\Livewire\Settings;

use App\Models\BusinessHour;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class BusinessHoursForm extends Component
{
    public array $hours = [];

    public function mount(): void
    {
        $all = BusinessHour::orderBy('weekday')->get();

        $this->hours = $all->map(fn (BusinessHour $bh) => [
            'id' => $bh->id,
            'weekday' => $bh->weekday,
            'is_open' => $bh->is_open,
            'opens_at' => $bh->opens_at,
            'closes_at' => $bh->closes_at,
        ])->toArray();
    }

    public function save(): void
    {
        foreach ($this->hours as $hour) {
            $bh = BusinessHour::find($hour['id']);

            if ($bh) {
                $bh->update([
                    'is_open' => (bool) $hour['is_open'],
                    'opens_at' => $hour['opens_at'],
                    'closes_at' => $hour['closes_at'],
                ]);
            }
        }

        session()->flash('status', 'Horarios actualizados correctamente.');
    }

    public function render(): View
    {
        return view('livewire.settings.business-hours-form', [
            'weekdayNames' => ['', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'],
        ]);
    }
}
