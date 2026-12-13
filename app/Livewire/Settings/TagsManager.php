<?php

namespace App\Livewire\Settings;

use App\Models\Tag;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class TagsManager extends Component
{
    use WithPagination;

    public string $search = '';

    public bool $creating = false;

    public string $createName = '';

    public string $createColor = '';

    public string $createDescription = '';

    public ?int $editingId = null;

    public string $editName = '';

    public string $editColor = '';

    public string $editDescription = '';

    public bool $confirmingDeletion = false;

    #[Locked]
    public ?int $deletingId = null;

    public string $deleteName = '';

    public ?string $deleteColor = null;

    public function authorizeAction(): void
    {
        abort_unless(
            auth()->user()?->isAdmin()
                || auth()->user()?->isSupervisor()
                || auth()->user()?->isOperator(),
            403,
        );
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $tags = Tag::query()
            ->when($this->search, fn ($query) => $query->where('name', 'like', '%'.$this->search.'%'))
            ->orderBy('name')
            ->paginate(15);

        return view('livewire.settings.tags-manager', ['tags' => $tags]);
    }

    public function create(): void
    {
        $this->authorizeAction();

        $this->creating = true;
        $this->createName = '';
        $this->createColor = '';
        $this->createDescription = '';
    }

    public function store(): void
    {
        $this->authorizeAction();

        $this->validate([
            'createName' => ['required', 'string', 'max:255'],
            'createColor' => ['nullable', 'string', 'max:50'],
            'createDescription' => ['nullable', 'string'],
        ]);

        $slug = Str::slug($this->createName);

        if (Tag::where('slug', $slug)->exists()) {
            $this->addError('createName', 'Ya existe una etiqueta cuyo nombre genera ese identificador (slug).');

            return;
        }

        Tag::create([
            'name' => $this->createName,
            'slug' => $slug,
            'color' => $this->createColor ?: null,
            'description' => $this->createDescription ?: null,
        ]);

        $this->creating = false;

        session()->flash('status', 'Etiqueta creada correctamente.');
    }

    public function cancelCreate(): void
    {
        $this->authorizeAction();

        $this->creating = false;
    }

    public function edit(int $id): void
    {
        $this->authorizeAction();

        $tag = Tag::findOrFail($id);
        $this->editingId = $id;
        $this->editName = $tag->name;
        $this->editColor = $tag->color ?? '';
        $this->editDescription = $tag->description ?? '';
    }

    public function save(): void
    {
        $this->authorizeAction();

        $this->validate([
            'editName' => ['required', 'string', 'max:255'],
            'editColor' => ['nullable', 'string', 'max:50'],
            'editDescription' => ['nullable', 'string'],
        ]);

        $tag = Tag::findOrFail($this->editingId);

        $tag->update([
            'name' => $this->editName,
            'color' => $this->editColor ?: null,
            'description' => $this->editDescription ?: null,
        ]);

        $this->editingId = null;

        session()->flash('status', 'Etiqueta actualizada correctamente.');
    }

    public function cancel(): void
    {
        $this->authorizeAction();

        $this->editingId = null;
    }

    public function confirmDelete(int $id): void
    {
        $this->authorizeAction();

        $tag = Tag::find($id);

        if ($tag === null) {
            $this->clearDeleteConfirmation();

            session()->flash('status', 'La etiqueta ya no está disponible.');

            return;
        }

        $this->deletingId = $tag->id;
        $this->deleteName = $tag->name;
        $this->deleteColor = $tag->color;
        $this->confirmingDeletion = true;
    }

    public function cancelDelete(): void
    {
        $this->authorizeAction();

        $this->clearDeleteConfirmation();
    }

    public function delete(): void
    {
        $this->authorizeAction();

        if (! $this->confirmingDeletion || $this->deletingId === null) {
            return;
        }

        $tag = Tag::find($this->deletingId);
        $tag?->delete();

        $this->clearDeleteConfirmation();

        session()->flash('status', $tag === null
            ? 'La etiqueta ya no está disponible.'
            : 'Etiqueta eliminada correctamente.');
    }

    private function clearDeleteConfirmation(): void
    {
        $this->reset('confirmingDeletion', 'deletingId', 'deleteName', 'deleteColor');
    }
}
