<div class="p-6 max-w-5xl mx-auto">
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-bold text-zinc-800 dark:text-zinc-100">Tags</h1>
        <flux:button variant="primary" wire:click="create" data-test="create-tag-button">
            Crear Etiqueta
        </flux:button>
    </div>

    @if (session('status'))
        <div class="bg-emerald-50 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-400 px-4 py-2 rounded-lg mb-4 text-sm">{{ session('status') }}</div>
    @endif

    <div class="bg-white dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 rounded-xl overflow-x-auto">
        <div class="p-4 border-b border-zinc-200 dark:border-zinc-700 flex flex-col sm:flex-row gap-3">
            <input
                type="text"
                wire:model.live.debounce.300ms="search"
                placeholder="Buscar por nombre..."
                class="w-full sm:w-72 px-3 py-2 text-sm border border-zinc-300 dark:border-zinc-600 rounded-lg bg-white dark:bg-zinc-700 text-zinc-800 dark:text-zinc-100 placeholder-zinc-400 dark:placeholder-zinc-500"
            >
        </div>

        <table class="w-full text-sm">
            <thead class="border-b border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800/50">
                <tr>
                    <th class="text-left px-4 py-3 text-zinc-500 dark:text-zinc-400 font-medium">Nombre</th>
                    <th class="text-left px-4 py-3 text-zinc-500 dark:text-zinc-400 font-medium">Slug</th>
                    <th class="text-left px-4 py-3 text-zinc-500 dark:text-zinc-400 font-medium">Color</th>
                    <th class="text-left px-4 py-3 text-zinc-500 dark:text-zinc-400 font-medium">Descripción</th>
                    <th class="text-right px-4 py-3 text-zinc-500 dark:text-zinc-400 font-medium"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($tags as $tag)
                    <tr class="border-b border-zinc-100 dark:border-zinc-700/50 last:border-0" wire:key="tag-{{ $tag->id }}">
                        @if ($editingId === $tag->id)
                            <td class="px-4 py-2">
                                <input type="text" wire:model="editName"
                                    class="w-full px-2 py-1 text-sm border border-zinc-300 dark:border-zinc-600 rounded bg-white dark:bg-zinc-700 text-zinc-800 dark:text-zinc-100">
                            </td>
                            <td class="px-4 py-2 text-zinc-500 dark:text-zinc-400">{{ $tag->slug }}</td>
                            <td class="px-4 py-2">
                                <div class="flex items-center gap-2">
                                    <input type="text" wire:model="editColor" aria-label="Color (hexadecimal)" placeholder="#3b82f6"
                                        class="w-24 px-2 py-1 text-sm border border-zinc-300 dark:border-zinc-600 rounded bg-white dark:bg-zinc-700 text-zinc-800 dark:text-zinc-100">
                                    <x-tag-color-picker model="editColor" class="size-8 rounded" />
                                </div>
                            </td>
                            <td class="px-4 py-2">
                                <input type="text" wire:model="editDescription"
                                    class="w-full px-2 py-1 text-sm border border-zinc-300 dark:border-zinc-600 rounded bg-white dark:bg-zinc-700 text-zinc-800 dark:text-zinc-100">
                            </td>
                            <td class="px-4 py-2 text-right space-x-2">
                                <button wire:click="save" class="text-sm bg-indigo-600 text-white px-3 py-1 rounded hover:bg-indigo-700">Guardar</button>
                                <button wire:click="cancel" class="text-sm text-zinc-500 dark:text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200">Cancelar</button>
                            </td>
                        @else
                            <td class="px-4 py-2">
                                <x-tag-badge :name="$tag->name" :color="$tag->color" />
                            </td>
                            <td class="px-4 py-2 text-zinc-500 dark:text-zinc-400">{{ $tag->slug }}</td>
                            <td class="px-4 py-2 text-zinc-500 dark:text-zinc-400">{{ $tag->color ?? '—' }}</td>
                            <td class="px-4 py-2 text-zinc-500 dark:text-zinc-400">{{ $tag->description ?? '—' }}</td>
                            <td class="px-4 py-2 text-right space-x-2">
                                <button wire:click="edit({{ $tag->id }})" class="text-sm text-indigo-600 dark:text-indigo-400 hover:underline">Editar</button>
                                <button wire:click="confirmDelete({{ $tag->id }})" class="text-sm text-red-600 dark:text-red-400 hover:underline">Eliminar</button>
                            </td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="p-4">
            {{ $tags->links() }}
        </div>
    </div>

    <!-- Create Tag Modal -->
    <flux:modal wire:model.self="creating" data-test="create-tag-modal">
        <form wire:submit="store" class="space-y-4">
            <flux:heading size="lg">Crear Etiqueta</flux:heading>

            <flux:input wire:model="createName" :label="__('Name')" type="text" required autocomplete="off" placeholder="Nombre de la etiqueta" />

            <flux:field>
                <flux:label>Color (hexadecimal)</flux:label>
                <div class="flex items-center gap-2">
                    <flux:input wire:model="createColor" type="text" autocomplete="off" placeholder="#3b82f6" class="min-w-0" />
                    <x-tag-color-picker model="createColor" class="size-10 rounded-lg" />
                </div>
                <flux:error name="createColor" />
            </flux:field>

            <flux:textarea wire:model="createDescription" label="Descripción" rows="2" placeholder="Descripción opcional" />

            <div class="flex justify-end gap-2 pt-2">
                <flux:button type="button" wire:click="cancelCreate">Cancelar</flux:button>
                <flux:button type="submit" variant="primary" data-test="save-create-tag">Guardar</flux:button>
            </div>
        </form>
    </flux:modal>

    <!-- Delete Confirmation Modal -->
    <flux:modal wire:model.self="confirmingDeletion" data-test="delete-tag-modal">
        <div class="space-y-4">
            <flux:heading size="lg">Eliminar Etiqueta</flux:heading>

            @if ($deletingId)
                <p class="text-zinc-600 dark:text-zinc-400">
                    ¿Estás seguro de que quieres eliminar la etiqueta <x-tag-badge :name="$deleteName" :color="$deleteColor" />?
                    Se retirará de todos los contactos y mensajes a los que esté asignada.
                </p>
            @endif

            <div class="flex justify-end gap-2 pt-2">
                <flux:button type="button" wire:click="cancelDelete">Cancelar</flux:button>
                <flux:button type="button" variant="danger" wire:click="delete" data-test="confirm-delete-tag">Eliminar</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
