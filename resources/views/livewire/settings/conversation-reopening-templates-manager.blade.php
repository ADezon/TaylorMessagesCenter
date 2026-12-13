<section class="flex w-full min-w-0 max-w-5xl flex-col gap-5">
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <flux:heading size="xl">Templates de reinicio de conversación</flux:heading>
            <flux:text>Configura un par de plantillas aprobadas en Meta por idioma del chat para retomar una consulta fuera de la ventana de WhatsApp.</flux:text>
        </div>

        <flux:button variant="primary" icon="plus" wire:click="create" :disabled="count($templates) === count($languages)">
            Añadir plantilla
        </flux:button>
    </header>

    @if (session('status'))
        <flux:callout variant="success" icon="check-circle" :heading="session('status')" />
    @endif

    <flux:card>
        <div class="overflow-x-auto">
            <table class="w-full text-start text-sm">
                <thead>
                    <tr class="border-b border-zinc-200 text-zinc-600 dark:border-zinc-700 dark:text-zinc-300">
                        <th scope="col" class="p-3 text-start">Idioma del chat</th>
                        <th scope="col" class="p-3 text-start">Idioma en Meta</th>
                        <th scope="col" class="p-3 text-start">Con nombre</th>
                        <th scope="col" class="p-3 text-start">Saludo neutro</th>
                        <th scope="col" class="p-3 text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @forelse ($templates as $code => $template)
                        <tr wire:key="reopening-template-{{ $code }}">
                            <th scope="row" class="p-3 text-start font-medium">{{ $languages[$code]->label() }}</th>
                            <td class="p-3">{{ $template['metaLanguage'] ?? '—' }}</td>
                            <td class="wrap-break-word p-3">{{ $template['personalizedName'] ?? '—' }}</td>
                            <td class="wrap-break-word p-3">{{ $template['neutralName'] ?? '—' }}</td>
                            <td class="p-3 text-end">
                                <flux:button size="sm" variant="ghost" wire:click="edit('{{ $code }}')">Editar</flux:button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="p-4 text-center text-zinc-500 dark:text-zinc-400">Aún no hay plantillas registradas.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </flux:card>

    <flux:modal wire:model.self="showForm" class="w-full max-w-lg">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">{{ $editingLanguage === null ? 'Añadir plantilla' : 'Editar plantilla' }}</flux:heading>

            <flux:select wire:model.live="language" label="Idioma del chat" placeholder="Selecciona un idioma" :disabled="$editingLanguage !== null" required>
                @foreach ($languages as $option)
                    <flux:select.option :value="$option->value" :disabled="$editingLanguage === null && array_key_exists($option->value, $templates)">
                        {{ $option->label() }}
                    </flux:select.option>
                @endforeach
            </flux:select>

            <flux:input wire:model="metaLanguage" label="Código de idioma en Meta" required maxlength="10" />
            <flux:input wire:model="personalizedName" label="Plantilla con nombre" placeholder="response_{{ $language }}"
                description="Debe tener una variable de texto llamada name en el cuerpo." required maxlength="255" />
            <flux:input wire:model="neutralName" label="Plantilla con saludo neutro" placeholder="response_{{ $language }}_neutral"
                description="Se envía cuando WhatsApp no incluye el nombre de perfil. El cuerpo no lleva variables." required maxlength="255" />

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button type="button" variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="language,save">Guardar</flux:button>
            </div>
        </form>
    </flux:modal>
</section>
