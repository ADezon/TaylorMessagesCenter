<?php

namespace App\Livewire\Settings;

use App\Enums\TeamRole;
use App\Enums\UserRole;
use App\Models\Team;
use App\Models\User;
use App\Notifications\Auth\AccountSetup;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class UsersManager extends Component
{
    use WithPagination;

    public string $search = '';

    public ?int $teamFilter = null;

    public ?int $editingId = null;

    public string $editName = '';

    public string $editEmail = '';

    public string $editRole = 'operator';

    public ?int $editTeamId = null;

    public bool $creating = false;

    public string $createName = '';

    public string $createEmail = '';

    public string $createRole = 'operator';

    public ?int $createTeamId = null;

    public bool $confirmingDeletion = false;

    public ?int $deletingId = null;

    public string $deleteName = '';

    public function getAssignableRolesProperty(): array
    {
        if (auth()->user()?->isAdmin()) {
            return UserRole::cases();
        }

        return [UserRole::Supervisor, UserRole::Operator];
    }

    public function getTeamsProperty()
    {
        if (auth()->user()?->isSupervisor()) {
            return Team::query()
                ->where('id', auth()->user()->current_team_id)
                ->get(['id', 'name', 'is_personal']);
        }

        return Team::query()
            ->orderBy('name')
            ->get(['id', 'name', 'is_personal']);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingTeamFilter(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $query = User::query()->with('currentTeam');

        if (auth()->user()?->isSupervisor()) {
            $query->where('current_team_id', auth()->user()->current_team_id);
        }

        $query->when($this->search, function ($q) {
            $q->where(function ($q) {
                $q->where('name', 'like', '%'.$this->search.'%')
                    ->orWhere('email', 'like', '%'.$this->search.'%')
                    ->orWhereHas('currentTeam', fn ($q) => $q->where('name', 'like', '%'.$this->search.'%'));
            });
        });

        $query->when($this->teamFilter, fn ($q) => $q->where('current_team_id', $this->teamFilter));

        $users = $query->orderBy('name')->paginate(15);

        $filterTeams = auth()->user()?->isAdmin()
            ? Team::query()->orderBy('name')->get(['id', 'name'])
            : collect();

        return view('livewire.settings.users-manager', [
            'users' => $users,
            'roles' => UserRole::cases(),
            'assignableRoles' => $this->assignableRoles,
            'teams' => $this->teams,
            'filterTeams' => $filterTeams,
        ]);
    }

    public function create(): void
    {
        $this->creating = true;
        $this->createName = '';
        $this->createEmail = '';
        $this->createRole = auth()->user()?->isSupervisor() ? 'operator' : 'operator';
        $this->createTeamId = auth()->user()?->isSupervisor() ? auth()->user()->current_team_id : null;
    }

    public function store(): void
    {
        $rules = [
            'createName' => ['required', 'string', 'max:255'],
            'createEmail' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'createRole' => ['required'],
        ];

        if (auth()->user()?->isSupervisor()) {
            $rules['createRole'][] = 'in:supervisor,operator';
        } else {
            $rules['createRole'][] = 'in:admin,supervisor,operator';
        }

        if (auth()->user()?->isAdmin()) {
            $rules['createTeamId'] = ['required', 'exists:teams,id'];
        }

        $this->validate($rules);

        $password = Str::random(32);

        $user = User::create([
            'name' => $this->createName,
            'email' => $this->createEmail,
            'password' => $password,
        ]);

        $user->forceFill([
            'role' => $this->createRole,
            'email_verified_at' => now(),
        ])->save();

        $team = auth()->user()->isAdmin()
            ? Team::findOrFail($this->createTeamId)
            : auth()->user()->currentTeam;

        if (! $team) {
            $user->delete();

            session()->flash('status', 'Error: No tienes un equipo asignado. Contacta con un administrador.');

            $this->creating = false;

            return;
        }

        $team->members()->attach($user, ['role' => TeamRole::Member->value]);
        $user->switchTeam($team);

        $token = Password::createToken($user);
        $user->notify(new AccountSetup($token));

        $this->creating = false;

        session()->flash('status', 'Usuario creado correctamente. Se ha enviado un enlace para configurar su cuenta.');
    }

    public function cancelCreate(): void
    {
        $this->creating = false;
    }

    public function edit(int $id): void
    {
        $user = User::findOrFail($id);
        $this->editingId = $id;
        $this->editName = $user->name;
        $this->editEmail = $user->email;
        $this->editRole = $user->role->value;
        $this->editTeamId = $user->current_team_id;
    }

    public function save(): void
    {
        $rules = [
            'editName' => ['required', 'string', 'max:255'],
            'editEmail' => ['required', 'email', 'max:255', 'unique:users,email,'.$this->editingId],
            'editRole' => ['required'],
        ];

        if (auth()->user()?->isSupervisor()) {
            $rules['editRole'][] = 'in:supervisor,operator';
        } else {
            $rules['editRole'][] = 'in:admin,supervisor,operator';
        }

        if (auth()->user()?->isAdmin()) {
            $rules['editTeamId'] = ['nullable', 'exists:teams,id'];
        }

        $this->validate($rules);

        $user = User::findOrFail($this->editingId);
        $user->update([
            'name' => $this->editName,
            'email' => $this->editEmail,
        ]);

        $user->forceFill([
            'role' => $this->editRole,
        ])->save();

        if (auth()->user()?->isAdmin() && $this->editTeamId && $this->editTeamId !== $user->current_team_id) {
            $newTeam = Team::findOrFail($this->editTeamId);

            if (! $newTeam->members()->where('user_id', $user->id)->exists()) {
                $newTeam->members()->attach($user, ['role' => TeamRole::Member->value]);
            }

            $user->switchTeam($newTeam);
        }

        $this->editingId = null;

        session()->flash('status', 'Usuario actualizado correctamente.');
    }

    public function cancel(): void
    {
        $this->editingId = null;
    }

    public function confirmDelete(int $id): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $user = User::findOrFail($id);
        $this->deletingId = $id;
        $this->deleteName = $user->name;
        $this->confirmingDeletion = true;
    }

    public function cancelDelete(): void
    {
        $this->confirmingDeletion = false;
        $this->deletingId = null;
        $this->deleteName = '';
    }

    public function delete(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        if ($this->deletingId === auth()->id()) {
            $this->cancelDelete();

            session()->flash('status', 'No puedes eliminar tu propia cuenta.');

            return;
        }

        $user = User::findOrFail($this->deletingId);

        $user->delete();

        $this->cancelDelete();

        session()->flash('status', 'Usuario eliminado correctamente.');
    }
}
