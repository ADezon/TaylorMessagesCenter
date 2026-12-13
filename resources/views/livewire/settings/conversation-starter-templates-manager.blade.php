<section class="flex w-full min-w-0 max-w-5xl flex-col gap-5">
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <flux:heading size="xl">Templates de inicio de conversación</flux:heading>
            <flux:text>Registra plantillas aprobadas en Meta que se puedan enviar sin introducir parámetros.</flux:text>
        </div>
        <flux:button variant="primary" icon="plus" wire:click="edit">Añadir plantilla</flux:button>
    </header>

    @if (session('status'))
        <flux:callout variant="success" icon="check-circle" :heading="session('status')" />
    @endif

    <flux:card>
        <div class="overflow-x-auto">
            <table class="w-full text-start text-sm">
                <thead>
                    <tr class="border-b border-zinc-200 text-zinc-600 dark:border-zinc-700 dark:text-zinc-300">
                        <th scope="col" class="p-3 text-start">Nombre en Meta</th>
                        <th scope="col" class="p-3 text-start">Idioma</th>
                        <th scope="col" class="p-3 text-start">Descripción</th>
                        <th scope="col" class="p-3 text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @forelse ($templates as $template)
                        <tr wire:key="template-{{ $template->id }}">
                            <th scope="row" class="p-3 text-start font-medium">{{ $template->name }}</th>
                            <td class="p-3">{{ $template->language }}</td>
                            <td class="wrap-break-word whitespace-pre-line p-3">{{ $template->description }}</td>
                            <td class="p-3 text-end">
                                <div class="flex justify-end gap-1">
                                    <flux:button size="sm" variant="ghost" wire:click="edit({{ $template->id }})">Editar</flux:button>
                                    <flux:button size="sm" variant="ghost" wire:click="confirmDelete({{ $template->id }})">Eliminar</flux:button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="p-4 text-center text-zinc-500 dark:text-zinc-400">Aún no hay plantillas registradas.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($templates->hasPages())
            <div class="pt-4">{{ $templates->links() }}</div>
        @endif
    </flux:card>

    <flux:modal wire:model.self="showForm" class="w-full max-w-lg">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ $editingId === null ? 'Añadir plantilla' : 'Editar plantilla' }}</flux:heading>
            <flux:input wire:model="name" label="Nombre en Meta" required maxlength="255" />
            <flux:input wire:model="language" label="Código de idioma en Meta" required maxlength="10" />
            <flux:textarea wire:model="description" label="Descripción" required maxlength="1000" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button type="button" variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Guardar</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal wire:model.self="showDelete" class="w-full max-w-lg">
        @if ($deletingTemplate)
            <div class="space-y-4">
                <flux:heading size="lg">Eliminar plantilla</flux:heading>
                <flux:text>¿Quieres quitar {{ $deletingTemplate->name }} ({{ $deletingTemplate->language }}) de las opciones de envío?</flux:text>
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button type="button" variant="ghost">Cancelar</flux:button></flux:modal.close>
                    <flux:button type="button" variant="danger" wire:click="delete">Eliminar</flux:button>
                </div>
            </div>
        @endif
    </flux:modal>
</section>
