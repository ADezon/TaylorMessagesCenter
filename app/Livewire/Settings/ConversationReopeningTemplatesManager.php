<?php

namespace App\Livewire\Settings;

use App\Enums\ConversationLanguage;
use App\Models\Setting;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Templates de reinicio de conversación')]
class ConversationReopeningTemplatesManager extends Component
{
    public bool $showForm = false;

    #[Locked]
    public ?string $editingLanguage = null;

    public string $language = '';

    public string $metaLanguage = '';

    public string $personalizedName = '';

    public string $neutralName = '';

    public function boot(): void
    {
        $user = auth()->user();

        abort_unless($user?->isAdmin() || $user?->isSupervisor(), 403);
    }

    public function create(): void
    {
        $this->reset('editingLanguage', 'language', 'metaLanguage', 'personalizedName', 'neutralName');
        $this->resetValidation();
        $this->showForm = true;
    }

    public function edit(string $language): void
    {
        $templates = Setting::reopeningTemplatesByLanguage();
        abort_unless(array_key_exists($language, $templates), 404);

        $template = $templates[$language];

        $this->resetValidation();
        $this->editingLanguage = $language;
        $this->language = $language;
        $this->metaLanguage = $template['metaLanguage'] ?? $language;
        $this->personalizedName = $template['personalizedName'] ?? '';
        $this->neutralName = $template['neutralName'] ?? '';
        $this->showForm = true;
    }

    public function updatedLanguage(): void
    {
        if ($this->editingLanguage === null) {
            $this->resetValidation();
            $this->metaLanguage = ConversationLanguage::tryFrom($this->language)?->value ?? '';
        }
    }

    public function save(): void
    {
        $this->language = $this->editingLanguage ?? $this->language;
        $this->metaLanguage = trim($this->metaLanguage);
        $this->personalizedName = trim($this->personalizedName);
        $this->neutralName = trim($this->neutralName);

        $data = $this->validate([
            'language' => ['required', Rule::enum(ConversationLanguage::class)],
            'metaLanguage' => ['required', 'regex:/\A[a-z]{2,3}(?:_[A-Z]{2})?\z/'],
            'personalizedName' => ['required', 'string', 'max:255', 'regex:/\A[a-z0-9_]+\z/'],
            'neutralName' => ['required', 'string', 'max:255', 'regex:/\A[a-z0-9_]+\z/', 'different:personalizedName'],
        ], [
            'metaLanguage.regex' => 'Introduce el código exacto del idioma en Meta, como es o en.',
            'personalizedName.regex' => 'Usa el nombre exacto de Meta, con minúsculas, números y guiones bajos.',
            'neutralName.regex' => 'Usa el nombre exacto de Meta, con minúsculas, números y guiones bajos.',
            'neutralName.different' => 'Registra un nombre distinto para la plantilla con saludo neutro.',
        ]);

        $language = ConversationLanguage::from($data['language']);
        $key = Setting::reopeningTemplateKey($language);
        $attributes = [
            'type' => 'json',
            'value' => json_encode([
                'metaLanguage' => $data['metaLanguage'],
                'personalizedName' => $data['personalizedName'],
                'neutralName' => $data['neutralName'],
            ], JSON_THROW_ON_ERROR),
        ];

        if ($this->editingLanguage === null) {
            try {
                Setting::query()->create(['key' => $key, ...$attributes]);
            } catch (UniqueConstraintViolationException) {
                $this->addError('language', 'Ya existen plantillas para este idioma. Usa Editar para actualizarlas.');

                return;
            }
        } else {
            Setting::query()->where('key', $key)->firstOrFail()->update($attributes);
        }

        $this->showForm = false;
        session()->flash('status', 'Plantillas guardadas para '.$language->label().'.');
    }

    public function render(): View
    {
        return view('livewire.settings.conversation-reopening-templates-manager', [
            'languages' => array_column(ConversationLanguage::cases(), null, 'value'),
            'templates' => Setting::reopeningTemplatesByLanguage(),
        ]);
    }
}
