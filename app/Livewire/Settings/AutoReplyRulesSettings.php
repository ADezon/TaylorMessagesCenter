<?php

namespace App\Livewire\Settings;

use App\Models\AutoReplyRule;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class AutoReplyRulesSettings extends Component
{
    public array $rules = [];

    public function mount(): void
    {
        $this->rules = AutoReplyRule::orderBy('key')->get()
            ->map(fn (AutoReplyRule $rule) => [
                'id' => $rule->id,
                'key' => $rule->key,
                'enabled' => $rule->enabled,
                'message_body' => $rule->message_body,
                'delay_seconds' => $rule->delay_seconds,
            ])->toArray();
    }

    public function save(): void
    {
        foreach ($this->rules as $rule) {
            AutoReplyRule::where('id', $rule['id'])->update([
                'enabled' => (bool) $rule['enabled'],
                'message_body' => $rule['message_body'],
                'delay_seconds' => $rule['delay_seconds'] ?? null,
            ]);
        }

        session()->flash('status', 'Reglas de auto-respuesta actualizadas.');
    }

    public function render(): View
    {
        return view('livewire.settings.auto-reply-rules-settings');
    }
}
