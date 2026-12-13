<div class="p-6 max-w-5xl mx-auto">
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-bold text-zinc-800 dark:text-zinc-100">Usuarios</h1>
        <flux:button variant="primary" wire:click="create" data-test="create-user-button">
            Crear Usuario
        </flux:button>
    </div>

    @if (session('status'))
        <div class="bg-emerald-50 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-400 px-4 py-2 rounded-lg mb-4 text-sm">{{ session('status') }}</div>
    @endif

    <div class="bg-white dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 rounded-xl overflow-hidden">
        <div class="p-4 border-b border-zinc-200 dark:border-zinc-700 flex flex-col sm:flex-row gap-3">
            <input
                type="text"
                wire:model.live.debounce.300ms="search"
                placeholder="Buscar por nombre, email o equipo..."
                class="w-full sm:w-72 px-3 py-2 text-sm border border-zinc-300 dark:border-zinc-600 rounded-lg bg-white dark:bg-zinc-700 text-zinc-800 dark:text-zinc-100 placeholder-zinc-400 dark:placeholder-zinc-500"
            >
            @if (auth()->user()?->isAdmin())
                <select
                    wire:model.live="teamFilter"
                    class="w-full sm:w-48 px-3 py-2 text-sm border border-zinc-300 dark:border-zinc-600 rounded-lg bg-white dark:bg-zinc-700 text-zinc-800 dark:text-zinc-100"
                >
                    <option value="">Todos los equipos</option>
                    @foreach ($filterTeams as $team)
                        <option value="{{ $team->id }}">{{ $team->name }}</option>
                    @endforeach
                </select>
            @endif
        </div>

        <table class="w-full text-sm">
            <thead class="border-b border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800/50">
                <tr>
                    <th class="text-left px-4 py-3 text-zinc-500 dark:text-zinc-400 font-medium">Nombre</th>
                    <th class="text-left px-4 py-3 text-zinc-500 dark:text-zinc-400 font-medium">Email</th>
                    <th class="text-left px-4 py-3 text-zinc-500 dark:text-zinc-400 font-medium">Equipo</th>
                    <th class="text-left px-4 py-3 text-zinc-500 dark:text-zinc-400 font-medium">Rol</th>
                    <th class="text-right px-4 py-3 text-zinc-500 dark:text-zinc-400 font-medium"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($users as $user)
                    <tr class="border-b border-zinc-100 dark:border-zinc-700/50 last:border-0">
                        @if ($editingId === $user->id)
                            <td class="px-4 py-2">
                                <input type="text" wire:model="editName"
                                    class="w-full px-2 py-1 text-sm border border-zinc-300 dark:border-zinc-600 rounded bg-white dark:bg-zinc-700 text-zinc-800 dark:text-zinc-100">
                            </td>
                            <td class="px-4 py-2">
                                <input type="email" wire:model="editEmail"
                                    class="w-full px-2 py-1 text-sm border border-zinc-300 dark:border-zinc-600 rounded bg-white dark:bg-zinc-700 text-zinc-800 dark:text-zinc-100">
                            </td>
                            <td class="px-4 py-2">
                                @if (auth()->user()?->isAdmin())
                                    <select wire:model="editTeamId"
                                        class="w-full px-2 py-1 text-sm border border-zinc-300 dark:border-zinc-600 rounded bg-white dark:bg-zinc-700 text-zinc-800 dark:text-zinc-100">
                                        <option value="">—</option>
                                        @foreach ($teams as $team)
                                            <option value="{{ $team->id }}">{{ $team->name }}</option>
                                        @endforeach
                                    </select>
                                @else
                                    <span class="text-zinc-500 dark:text-zinc-400 text-sm">
                                        {{ $user->currentTeam?->name ?? '—' }}
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-2">
                                <select wire:model="editRole"
                                    class="px-2 py-1 text-sm border border-zinc-300 dark:border-zinc-600 rounded bg-white dark:bg-zinc-700 text-zinc-800 dark:text-zinc-100">
                                    @foreach ($assignableRoles as $role)
                                        <option value="{{ $role->value }}">{{ $role->label() }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td class="px-4 py-2 text-right space-x-2">
                                <button wire:click="save" class="text-sm bg-indigo-600 text-white px-3 py-1 rounded hover:bg-indigo-700">Guardar</button>
                                <button wire:click="cancel" class="text-sm text-zinc-500 dark:text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200">Cancelar</button>
                            </td>
                        @else
                            <td class="px-4 py-2 text-zinc-800 dark:text-zinc-200">{{ $user->name }}</td>
                            <td class="px-4 py-2 text-zinc-500 dark:text-zinc-400">{{ $user->email }}</td>
                            <td class="px-4 py-2 text-zinc-500 dark:text-zinc-400 text-sm">
                                {{ $user->currentTeam?->name ?? '—' }}
                            </td>
                            <td class="px-4 py-2">
                                <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium
                                    {{ match ($user->role->value) {
                                        'admin' => 'bg-purple-100 dark:bg-purple-900/40 text-purple-700 dark:text-purple-400',
                                        'supervisor' => 'bg-blue-100 dark:bg-blue-900/40 text-blue-700 dark:text-blue-400',
                                        default => 'bg-zinc-100 dark:bg-zinc-700 text-zinc-600 dark:text-zinc-400',
                                    } }}">
                                    {{ $user->role->label() }}
                                </span>
                            </td>
                            <td class="px-4 py-2 text-right space-x-2">
                                <button wire:click="edit({{ $user->id }})" class="text-sm text-indigo-600 dark:text-indigo-400 hover:underline">Editar</button>
                                @if (auth()->user()?->isAdmin() && $user->id !== auth()->id())
                                    <button wire:click="confirmDelete({{ $user->id }})" class="text-sm text-red-600 dark:text-red-400 hover:underline">Eliminar</button>
                                @endif
                            </td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="p-4">
            {{ $users->links() }}
        </div>
    </div>

    <!-- Create User Modal -->
    <flux:modal wire:model.self="creating" data-test="create-user-modal">
        <form wire:submit="store" class="space-y-4">
            <flux:heading size="lg">Crear Usuario</flux:heading>

            <flux:input wire:model="createName" :label="__('Name')" type="text" required autocomplete="off" placeholder="Nombre completo" />

            <flux:input wire:model="createEmail" :label="__('Email')" type="email" required autocomplete="off" placeholder="email@example.com" />

            <flux:select wire:model="createRole" label="Rol" required>
                @foreach ($assignableRoles as $role)
                    <flux:select.option value="{{ $role->value }}">{{ $role->label() }}</flux:select.option>
                @endforeach
            </flux:select>

            @if (auth()->user()?->isAdmin())
                <flux:select wire:model="createTeamId" label="Equipo" required>
                    <flux:select.option value="">Selecciona un equipo...</flux:select.option>
                    @foreach ($teams as $team)
                        <flux:select.option value="{{ $team->id }}">{{ $team->name }}{{ $team->is_personal ? ' (personal)' : '' }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif

            <div class="flex justify-end gap-2 pt-2">
                <flux:button type="button" wire:click="cancelCreate">Cancelar</flux:button>
                <flux:button type="submit" variant="primary" data-test="save-create-user">Guardar</flux:button>
            </div>
        </form>
    </flux:modal>

    @if (auth()->user()?->isAdmin())
        <!-- Delete Confirmation Modal -->
        <flux:modal wire:model.self="confirmingDeletion" data-test="delete-user-modal">
            <div class="space-y-4">
                <flux:heading size="lg">Eliminar Usuario</flux:heading>

                <p class="text-zinc-600 dark:text-zinc-400">
                    ¿Estás seguro de que quieres eliminar a <strong>{{ $deleteName }}</strong>?
                </p>

                <div class="flex justify-end gap-2 pt-2">
                    <flux:button type="button" wire:click="cancelDelete">Cancelar</flux:button>
                    <flux:button type="button" variant="danger" wire:click="delete" data-test="confirm-delete-user">Eliminar</flux:button>
                </div>
            </div>
        </flux:modal>
    @endif
</div>
