<?php

namespace App\Livewire\Contacts;

use App\Jobs\AssignTagsToContacts;
use App\Models\Contact;
use App\Models\Tag;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class ContactInbox extends Component
{
    use WithPagination;

    public string $search = '';

    public ?int $tagFilter = null;

    public array $selectedContacts = [];

    public array $selectedTags = [];

    public bool $selectPage = false;

    public bool $selectAllFiltered = false;

    public bool $creating = false;

    public string $createPhoneNumber = '';

    public string $createDisplayName = '';

    public string $createProfileName = '';

    public array $createTags = [];

    public bool $editing = false;

    public ?int $editingId = null;

    public string $editPhoneNumber = '';

    public string $editDisplayName = '';

    public string $editProfileName = '';

    public array $editTags = [];

    public ?int $deletingId = null;

    public string $deleteName = '';

    public int $deleteConversationsCount = 0;

    public int $deleteMessagesCount = 0;

    public ?int $viewingId = null;

    public function updatingSearch(): void
    {
        $this->resetPage();
        $this->resetSelection();
    }

    public function updatingTagFilter(): void
    {
        $this->resetPage();
        $this->resetSelection();
    }

    public function updatedSelectPage(bool $value): void
    {
        $pageIds = $this->currentPageIds();

        if ($value) {
            $this->selectedContacts = array_values(array_unique(array_merge($this->selectedContacts, $pageIds)));
        } else {
            $this->selectedContacts = array_values(array_diff($this->selectedContacts, $pageIds));
        }
    }

    private function currentPageIds(): array
    {
        return $this->baseQuery()
            ->orderByDesc('last_seen_at')
            ->paginate(15)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function baseQuery(): Builder
    {
        $query = Contact::query()
            ->with('tags')
            ->withMax('conversations', 'last_message_at');

        $query->when($this->search, fn ($q) => $q->where(function ($q) {
            $q->where('display_name', 'like', '%'.$this->search.'%')
                ->orWhere('phone_number', 'like', '%'.$this->search.'%')
                ->orWhere('profile_name', 'like', '%'.$this->search.'%');
        }));

        $query->when($this->tagFilter, fn ($q) => $q->whereHas('tags', fn ($q) => $q->where('tags.id', $this->tagFilter)));

        return $query;
    }

    public function render(): View
    {
        $this->authorize('viewAny', Contact::class);

        $statsQuery = Contact::query();

        $totalContacts = (clone $statsQuery)->count();
        $newThisWeek = (clone $statsQuery)
            ->where('first_seen_at', '>=', now()->subWeek())
            ->count();

        $contacts = $this->baseQuery()
            ->orderByDesc('last_seen_at')
            ->paginate(15);

        $availableTags = Tag::query()->orderBy('name')->get();

        $viewingContact = null;

        if ($this->viewingId) {
            $viewingContact = Contact::query()
                ->with('conversations.assignedOperator', 'conversations.latestMessage')
                ->findOrFail($this->viewingId);
            $this->authorize('view', $viewingContact);
        }

        return view('livewire.contacts.contact-inbox', [
            'contacts' => $contacts,
            'totalContacts' => $totalContacts,
            'newThisWeek' => $newThisWeek,
            'availableTags' => $availableTags,
            'viewingContact' => $viewingContact,
        ]);
    }

    public function view(int $id): void
    {
        $contact = Contact::findOrFail($id);

        $this->authorize('view', $contact);

        $this->viewingId = $id;
    }

    public function closeView(): void
    {
        $this->viewingId = null;
    }

    public function create(): void
    {
        $this->authorize('create', Contact::class);

        $this->creating = true;
        $this->createPhoneNumber = '';
        $this->createDisplayName = '';
        $this->createProfileName = '';
        $this->createTags = [];
    }

    public function store(): void
    {
        $this->authorize('create', Contact::class);

        $this->validate([
            'createPhoneNumber' => ['required', 'string', 'max:255', 'unique:contacts,phone_number'],
            'createDisplayName' => ['nullable', 'string', 'max:255'],
            'createProfileName' => ['nullable', 'string', 'max:255'],
            'createTags' => ['array'],
            'createTags.*' => ['integer', 'exists:tags,id'],
        ]);

        $contact = Contact::create([
            'whatsapp_id' => $this->createPhoneNumber,
            'phone_number' => $this->createPhoneNumber,
            'display_name' => $this->createDisplayName ?: null,
            'profile_name' => $this->createProfileName ?: null,
            'first_seen_at' => now(),
            'last_seen_at' => now(),
        ]);

        if (! empty($this->createTags)) {
            $contact->tags()->sync($this->createTags);
        }

        $this->creating = false;

        session()->flash('status', 'Cliente creado correctamente.');
    }

    public function cancelCreate(): void
    {
        $this->creating = false;
    }

    public function edit(int $id): void
    {
        $contact = Contact::query()->with('tags')->findOrFail($id);

        $this->authorize('update', $contact);

        $this->editing = true;
        $this->editingId = $id;
        $this->editPhoneNumber = $contact->phone_number;
        $this->editDisplayName = $contact->display_name ?? '';
        $this->editProfileName = $contact->profile_name ?? '';
        $this->editTags = $contact->tags->pluck('id')->all();
    }

    public function save(): void
    {
        $contact = Contact::findOrFail($this->editingId);

        $this->authorize('update', $contact);

        $this->validate([
            'editPhoneNumber' => ['required', 'string', 'max:255', 'unique:contacts,phone_number,'.$this->editingId],
            'editDisplayName' => ['nullable', 'string', 'max:255'],
            'editProfileName' => ['nullable', 'string', 'max:255'],
            'editTags' => ['array'],
            'editTags.*' => ['integer', 'exists:tags,id'],
        ]);

        $contact->update([
            'phone_number' => $this->editPhoneNumber,
            'display_name' => $this->editDisplayName ?: null,
            'profile_name' => $this->editProfileName ?: null,
        ]);

        $contact->tags()->sync($this->editTags);

        $this->editing = false;
        $this->editingId = null;

        session()->flash('status', 'Contacto actualizado correctamente.');
    }

    public function cancel(): void
    {
        $this->editing = false;
        $this->editingId = null;
    }

    public function confirmDelete(int $id): void
    {
        $contact = Contact::findOrFail($id);

        $this->authorize('delete', $contact);

        $this->deletingId = $id;
        $this->deleteName = $contact->display_name ?? $contact->profile_name ?? $contact->phone_number;
        $this->deleteConversationsCount = $contact->conversations()->count();
        $this->deleteMessagesCount = $contact->messages()->count();
    }

    public function cancelDelete(): void
    {
        $this->deletingId = null;
        $this->deleteName = '';
        $this->deleteConversationsCount = 0;
        $this->deleteMessagesCount = 0;
    }

    public function delete(): void
    {
        $contact = Contact::findOrFail($this->deletingId);

        $this->authorize('delete', $contact);

        $contact->delete();

        $this->deletingId = null;
        $this->deleteName = '';
        $this->deleteConversationsCount = 0;
        $this->deleteMessagesCount = 0;

        session()->flash('status', 'Contacto eliminado correctamente.');
    }

    public function assignTags(): void
    {
        $this->authorize('manageTags', Contact::class);

        $this->validate([
            'selectedTags' => ['required', 'array', 'min:1'],
            'selectedTags.*' => ['integer', 'exists:tags,id'],
        ]);

        $tagIds = array_map('intval', $this->selectedTags);

        if ($this->selectAllFiltered) {
            $count = $this->baseQuery()->count();

            if ($count > 1000) {
                AssignTagsToContacts::dispatch($tagIds, $this->search, $this->tagFilter);

                $this->resetSelection();

                session()->flash('status', "Asignación de etiqueta(s) encolada para {$count} contactos.");

                return;
            }

            $this->baseQuery()->select('contacts.id')->chunkById(500, function ($contacts) use ($tagIds) {
                $this->attachTags($contacts->pluck('id')->all(), $tagIds);
            });

            $this->resetSelection();

            session()->flash('status', "Etiqueta(s) asignada(s) a {$count} contactos.");

            return;
        }

        $contactIds = array_map('intval', $this->selectedContacts);

        if ($this->selectPage) {
            $contactIds = array_values(array_unique(array_merge($contactIds, $this->currentPageIds())));
        }

        $this->attachTags($contactIds, $tagIds);

        $count = count($contactIds);

        $this->resetSelection();

        session()->flash('status', "Etiqueta(s) asignada(s) a {$count} contacto(s).");
    }

    public function removeTag(int $contactId, int $tagId): void
    {
        $contact = Contact::findOrFail($contactId);

        $this->authorize('manageTags', $contact);

        $contact->tags()->detach($tagId);
    }

    public function resetSelection(): void
    {
        $this->selectedContacts = [];
        $this->selectedTags = [];
        $this->selectPage = false;
        $this->selectAllFiltered = false;
    }

    private function attachTags(array $contactIds, array $tagIds): void
    {
        if (empty($contactIds) || empty($tagIds)) {
            return;
        }

        $rows = [];

        foreach ($contactIds as $contactId) {
            foreach ($tagIds as $tagId) {
                $rows[] = [
                    'contact_id' => $contactId,
                    'tag_id' => $tagId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }

        DB::table('contact_tag')->insertOrIgnore($rows);
    }
}
