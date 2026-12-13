<?php

namespace App\Livewire\Settings;

use App\Models\ConversationStarterTemplate;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
#[Title('Templates de inicio de conversación')]
class ConversationStarterTemplatesManager extends Component
{
    use WithPagination;

    public bool $showForm = false;

    #[Locked]
    public ?int $editingId = null;

    public string $name = '';

    public string $language = 'en';

    public string $description = '';

    #[Locked]
    public ?int $deletingId = null;

    public bool $showDelete = false;

    public function boot(): void
    {
        $user = auth()->user();

        abort_unless($user?->isAdmin() || $user?->isSupervisor(), 403);
    }

    public function edit(?int $id = null): void
    {
        $this->resetValidation();

        $template = $id === null ? null : ConversationStarterTemplate::findOrFail($id);
        $this->editingId = $template?->id;
        $this->name = $template->name ?? '';
        $this->language = $template->language ?? 'en';
        $this->description = $template->description ?? '';
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->name = trim($this->name);
        $this->language = trim($this->language);
        $this->description = trim($this->description);

        $data = $this->validate([
            'name' => [
                'required', 'string', 'max:255', 'regex:/\A[a-z0-9_]+\z/',
                Rule::unique('conversation_starter_templates')
                    ->where('language', $this->language)
                    ->ignore($this->editingId),
            ],
            'language' => ['required', 'string', 'regex:/\A[a-z]{2,3}(?:_[A-Z]{2})?\z/'],
            'description' => ['required', 'string', 'max:1000'],
        ], [
            'name.regex' => 'Usa el nombre exacto de Meta, con minúsculas, números y guiones bajos.',
            'name.unique' => 'Ya existe una plantilla con ese nombre e idioma.',
            'language.regex' => 'Introduce el código de idioma de Meta, como en o es_ES.',
        ]);

        $template = $this->editingId === null
            ? new ConversationStarterTemplate
            : ConversationStarterTemplate::findOrFail($this->editingId);

        try {
            $template->fill($data)->save();
        } catch (UniqueConstraintViolationException) {
            $this->addError('name', 'Ya existe una plantilla con ese nombre e idioma.');

            return;
        }

        $this->showForm = false;
        $this->resetPage();
        session()->flash('status', 'Plantilla guardada.');
    }

    public function confirmDelete(int $id): void
    {
        $this->deletingId = ConversationStarterTemplate::findOrFail($id)->id;
        $this->showDelete = true;
    }

    public function delete(): void
    {
        if (! $this->showDelete || $this->deletingId === null) {
            return;
        }

        ConversationStarterTemplate::whereKey($this->deletingId)->delete();

        $this->reset('showDelete', 'deletingId');
        $this->resetPage();
        session()->flash('status', 'Plantilla eliminada.');
    }

    public function render(): View
    {
        return view('livewire.settings.conversation-starter-templates-manager', [
            'templates' => ConversationStarterTemplate::orderBy('name')->orderBy('language')->paginate(15),
            'deletingTemplate' => $this->showDelete ? ConversationStarterTemplate::find($this->deletingId) : null,
        ]);
    }
}
