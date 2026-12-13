<?php

namespace App\Livewire\Settings;

use App\Enums\ConversationLanguage;
use App\Models\AutoReplyRule;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Locked;
use Livewire\Component;

class AutoReplyRulesSettings extends Component
{
    private const array LABELS = [
        'out_of_hours' => 'Fuera de horario',
        'operators_busy' => 'Operadores ocupados',
    ];

    public array $rules = [];

    #[Locked]
    public array $saved = [];

    #[Locked]
    public array $selected = [];

    public function boot(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
    }

    public function mount(): void
    {
        $rules = AutoReplyRule::whereIn('key', array_keys(self::LABELS))->get()->keyBy('key');
        foreach (array_keys(self::LABELS) as $key) {
            $rule = $rules->get($key);
            $this->selected[$key] = 'en';
            $this->rules[$key] = [
                'enabled' => $rule?->enabled ?? false,
                'minutes' => round(($rule?->delay_seconds ?? 300) / 60, 6),
                'messages' => ['en' => $rule?->message_body ?? ''] + ($rule?->translations()->pluck('body', 'language')->all() ?? []),
            ];
        }
        $this->saved = $this->rules;
    }

    public function selectLanguage(string $key, string $language): void
    {
        abort_unless(isset($this->saved[$key]) && ConversationLanguage::tryFrom($language), 404);
        $this->selected[$key] = $language;
        $this->resetValidation();
    }

    public function save(string $key): void
    {
        abort_unless(isset($this->saved[$key]), 404);
        $language = ConversationLanguage::from($this->selected[$key]);
        $field = "rules.$key.messages.$language->value";
        $constraints = [
            "rules.$key.enabled" => ['required', 'boolean'],
            $field => ['required', 'string', 'max:4096'],
        ];
        if ($key === 'operators_busy') {
            $constraints["rules.$key.minutes"] = ['required', 'numeric', 'min:0', 'lt:1440'];
        }

        $validator = Validator::make(['rules' => $this->rules], $constraints, [
            "$field.required" => $language === ConversationLanguage::English
                ? 'El mensaje en inglés es obligatorio.'
                : 'Escribe el mensaje para este idioma antes de guardar.',
            "$field.string" => 'Introduce un texto válido.',
            "$field.max" => 'El mensaje admite hasta 4096 caracteres.',
            "rules.$key.enabled.*" => 'Selecciona si la respuesta está activa.',
            "rules.$key.minutes.*" => 'Indica una espera de 0 a menos de 1440 minutos.',
        ]);
        $data = $validator->validate()['rules'][$key];
        $body = trim($data['messages'][$language->value]);
        if ($language !== ConversationLanguage::English && blank($this->saved[$key]['messages']['en'])) {
            $this->addError($field, 'Guarda primero el mensaje en inglés.');

            return;
        }

        DB::transaction(function () use ($key, $data, $language, $body): void {
            $rule = AutoReplyRule::where('key', $key)->lockForUpdate()->first();
            if (! $rule) {
                abort_unless($language === ConversationLanguage::English, 404);
                $rule = new AutoReplyRule(['key' => $key, 'message_body' => $body]);
            }

            $rule->enabled = $data['enabled'];
            if ($key === 'operators_busy') {
                $rule->delay_seconds = (int) round($data['minutes'] * 60);
            }
            $rule->save();
            $rule->saveTranslation($language, $body);
        }, attempts: 3);

        $this->saved[$key]['messages'][$language->value] = $body;
        $this->rules[$key]['messages'][$language->value] = $body;
        $this->resetValidation([$field, "rules.$key.minutes", "rules.$key.enabled"]);
        session()->flash("saved_$key", 'Cambios guardados.');
    }

    public function deleteTranslation(string $key): void
    {
        abort_unless(isset($this->saved[$key]), 404);
        $language = ConversationLanguage::from($this->selected[$key]);
        abort_if($language === ConversationLanguage::English, 403);

        AutoReplyRule::where('key', $key)->firstOrFail()->translations()
            ->where('language', $language->value)->delete();

        unset($this->rules[$key]['messages'][$language->value], $this->saved[$key]['messages'][$language->value]);
        $this->resetValidation("rules.$key.messages.$language->value");
        session()->flash("saved_$key", 'Traducción eliminada. Se utilizará el inglés.');
    }

    public function render(): View
    {
        return view('livewire.settings.auto-reply-rules-settings', [
            'labels' => self::LABELS,
            'languages' => array_column(ConversationLanguage::cases(), null, 'value'),
        ]);
    }
}
