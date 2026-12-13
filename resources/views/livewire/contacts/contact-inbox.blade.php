<div class="p-6 max-w-6xl mx-auto">
    @php
        $canManageTags = auth()->user()?->isAdmin() || auth()->user()?->isSupervisor() || auth()->user()?->isOperator();
    @endphp

    <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-bold text-zinc-800 dark:text-zinc-100">Contactos</h1>
        <div class="flex items-center gap-3 text-sm">
            @can('create', App\Models\Contact::class)
                <flux:button variant="primary" size="sm" wire:click="create" data-test="create-client-button">
                    Añadir contacto
                </flux:button>
            @endcan
            <span class="px-3 py-1.5 rounded-lg bg-white dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 text-zinc-600 dark:text-zinc-400">
                <strong class="text-zinc-800 dark:text-zinc-100">{{ $totalContacts }}</strong> total
            </span>
            <span class="px-3 py-1.5 rounded-lg bg-white dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 text-zinc-600 dark:text-zinc-400">
                <strong class="text-emerald-600 dark:text-emerald-400">{{ $newThisWeek }}</strong> nuevos esta semana
            </span>
        </div>
    </div>

    @if (session('status'))
        <div class="bg-emerald-50 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-400 px-4 py-2 rounded-lg mb-4 text-sm">{{ session('status') }}</div>
    @endif

    <div class="bg-white dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 rounded-xl overflow-hidden">
        <div class="p-4 border-b border-zinc-200 dark:border-zinc-700 flex flex-col sm:flex-row gap-3">
            <input
                type="text"
                wire:model.live.debounce.300ms="search"
                placeholder="Buscar por nombre o teléfono..."
                class="w-full sm:w-72 px-3 py-2 text-sm border border-zinc-300 dark:border-zinc-600 rounded-lg bg-white dark:bg-zinc-700 text-zinc-800 dark:text-zinc-100 placeholder-zinc-400 dark:placeholder-zinc-500"
            >
            @php($selectedTag = $availableTags->find($tagFilter))
            <flux:dropdown position="bottom" align="start" class="w-full sm:w-52">
                <flux:button class="w-full justify-between" icon:trailing="chevron-down" aria-label="Filtrar por etiqueta">
                    @if ($selectedTag)
                        <x-tag-badge :name="$selectedTag->name" :color="$selectedTag->color" />
                    @else
                        Todas las etiquetas
                    @endif
                </flux:button>

                <flux:menu class="min-w-52">
                    <flux:menu.radio.group wire:model.live.number="tagFilter">
                        <flux:menu.radio value=""><span>Todas las etiquetas</span></flux:menu.radio>
                        @foreach ($availableTags as $tag)
                            <flux:menu.radio :value="$tag->id" wire:key="contact-tag-filter-{{ $tag->id }}">
                                <x-tag-badge :name="$tag->name" :color="$tag->color" />
                            </flux:menu.radio>
                        @endforeach
                    </flux:menu.radio.group>
                </flux:menu>
            </flux:dropdown>
        </div>

        @if ($canManageTags && (count($selectedContacts) > 0 || $selectPage || $selectAllFiltered))
            <div class="p-4 border-b border-zinc-200 dark:border-zinc-700 bg-indigo-50/50 dark:bg-indigo-900/20">
                <div class="flex flex-wrap items-center gap-3">
                    <span class="text-sm text-zinc-600 dark:text-zinc-400">
                        <strong class="text-zinc-800 dark:text-zinc-100">{{ count($selectedContacts) }}</strong> contacto(s) seleccionado(s)
                        @if ($selectAllFiltered)
                            · todos los resultados del filtro
                        @elseif ($selectPage)
                            · todos los de la página
                        @endif
                    </span>

                    <label class="inline-flex items-center gap-1.5 text-sm text-zinc-600 dark:text-zinc-400">
                        <input type="checkbox" wire:model.live="selectAllFiltered" class="rounded border-zinc-300 dark:border-zinc-600">
                        Todos los resultados del filtro
                    </label>

                    <div class="flex flex-wrap items-center gap-2">
                        @foreach ($availableTags as $tag)
                            <label class="inline-flex items-center gap-1.5 text-sm">
                                <input type="checkbox" wire:model="selectedTags" value="{{ $tag->id }}" class="rounded border-zinc-300 dark:border-zinc-600">
                                <x-tag-badge :name="$tag->name" :color="$tag->color" />
                            </label>
                        @endforeach
                    </div>

                    <flux:button variant="primary" size="sm" wire:click="assignTags" data-test="assign-tags-button">
                        Asignar etiquetas
                    </flux:button>
                    <flux:button variant="ghost" size="sm" wire:click="resetSelection">Cancelar</flux:button>
                </div>
            </div>
        @endif

        <table class="w-full text-sm">
            <thead class="border-b border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800/50">
                <tr>
                    @if ($canManageTags)
                        <th class="px-4 py-3 w-10">
                            <input type="checkbox" wire:model.live="selectPage" class="rounded border-zinc-300 dark:border-zinc-600" data-test="select-all-page">
                        </th>
                    @endif
                    <th class="text-left px-4 py-3 text-zinc-500 dark:text-zinc-400 font-medium">Nombre</th>
                    <th class="text-left px-4 py-3 text-zinc-500 dark:text-zinc-400 font-medium">Teléfono</th>
                    <th class="text-left px-4 py-3 text-zinc-500 dark:text-zinc-400 font-medium">Idioma</th>
                    <th class="text-left px-4 py-3 text-zinc-500 dark:text-zinc-400 font-medium">Etiquetas</th>
                    <th class="text-left px-4 py-3 text-zinc-500 dark:text-zinc-400 font-medium">Último mensaje</th>
                    <th class="text-left px-4 py-3 text-zinc-500 dark:text-zinc-400 font-medium">Visto por primera vez</th>
                    <th class="text-right px-4 py-3 text-zinc-500 dark:text-zinc-400 font-medium"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($contacts as $contact)
                    <tr class="border-b border-zinc-100 dark:border-zinc-700/50 last:border-0 hover:bg-zinc-50 dark:hover:bg-zinc-700/30" wire:key="contact-{{ $contact->id }}">
                        @if ($canManageTags)
                            <td class="px-4 py-2">
                                <input type="checkbox" wire:model="selectedContacts" value="{{ $contact->id }}" class="rounded border-zinc-300 dark:border-zinc-600" data-test="select-contact-{{ $contact->id }}">
                            </td>
                        @endif
                        <td class="px-4 py-2">
                            <button wire:click="view({{ $contact->id }})" class="text-zinc-800 dark:text-zinc-200 hover:text-indigo-600 dark:hover:text-indigo-400 text-left">
                                {{ $contact->display_name ?? $contact->profile_name ?? $contact->phone_number }}
                            </button>
                        </td>
                        <td class="px-4 py-2 text-zinc-500 dark:text-zinc-400">{{ $contact->phone_number }}</td>
                        <td class="px-4 py-2 text-zinc-500 dark:text-zinc-400">{{ $contact->language?->label() ?? '—' }}</td>
                        <td class="px-4 py-2">
                            <div class="flex flex-wrap gap-1">
                                @forelse ($contact->tags as $tag)
                                    <x-tag-badge :name="$tag->name" :color="$tag->color" wire:key="contact-{{ $contact->id }}-tag-{{ $tag->id }}">
                                        @if ($canManageTags)
                                            <button type="button" wire:click="removeTag({{ $contact->id }}, {{ $tag->id }})"
                                                class="hover:opacity-70" aria-label="Quitar etiqueta {{ $tag->name }}" data-test="remove-tag-{{ $contact->id }}-{{ $tag->id }}">&times;</button>
                                        @endif
                                    </x-tag-badge>
                                @empty
                                    <span class="text-zinc-400 dark:text-zinc-500">—</span>
                                @endforelse
                            </div>
                        </td>
                        <td class="px-4 py-2 text-zinc-500 dark:text-zinc-400">
                            {{ $contact->conversations_max_last_message_at ? \Carbon\Carbon::parse($contact->conversations_max_last_message_at)->diffForHumans() : '—' }}
                        </td>
                        <td class="px-4 py-2 text-zinc-500 dark:text-zinc-400">{{ $contact->first_seen_at?->format('d/m/Y') ?? '—' }}</td>
                        <td class="px-4 py-2 text-right space-x-2">
                            @can('update', $contact)
                                <a href="{{ route('contacts.chat', $contact) }}" wire:navigate
                                    class="text-sm text-indigo-600 dark:text-indigo-400 hover:underline">Iniciar chat</a>
                                <button wire:click="edit({{ $contact->id }})" class="text-sm text-indigo-600 dark:text-indigo-400 hover:underline" data-test="edit-contact-{{ $contact->id }}">Editar</button>
                            @endcan
                            @can('delete', $contact)
                                <button wire:click="confirmDelete({{ $contact->id }})" class="text-sm text-red-600 dark:text-red-400 hover:underline">Eliminar</button>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $canManageTags ? 8 : 7 }}" class="px-4 py-8 text-center text-zinc-500 dark:text-zinc-400">No se encontraron contactos.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        <div class="p-4">
            {{ $contacts->links() }}
        </div>
    </div>

    <!-- Contact Detail Modal -->
    <flux:modal wire:model.self="viewingId" data-test="contact-detail-modal">
        @if ($viewingContact)
            <div class="space-y-4">
                <flux:heading size="lg">{{ $viewingContact->display_name ?? $viewingContact->profile_name ?? $viewingContact->phone_number }}</flux:heading>

                <div class="grid grid-cols-2 gap-3 text-sm">
                    <div>
                        <p class="text-zinc-500 dark:text-zinc-400">Teléfono</p>
                        <p class="text-zinc-800 dark:text-zinc-200">{{ $viewingContact->phone_number }}</p>
                    </div>
                    <div>
                        <p class="text-zinc-500 dark:text-zinc-400">Perfil de Meta</p>
                        <p class="text-zinc-800 dark:text-zinc-200">{{ $viewingContact->profile_name ?? '—' }}</p>
                    </div>
                    <div>
                        <p class="text-zinc-500 dark:text-zinc-400">Idioma</p>
                        <p class="text-zinc-800 dark:text-zinc-200">{{ $viewingContact->language?->label() ?? '—' }}</p>
                    </div>
                    <div>
                        <p class="text-zinc-500 dark:text-zinc-400">Primera vez visto</p>
                        <p class="text-zinc-800 dark:text-zinc-200">{{ $viewingContact->first_seen_at?->format('d/m/Y H:i') ?? '—' }}</p>
                    </div>
                    <div>
                        <p class="text-zinc-500 dark:text-zinc-400">Último mensaje</p>
                        <p class="text-zinc-800 dark:text-zinc-200">{{ $viewingContact->last_seen_at?->format('d/m/Y H:i') ?? '—' }}</p>
                    </div>
                </div>

                @if ($viewingContact->conversations->isNotEmpty())
                    <div>
                        <p class="text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-2">Conversaciones recientes</p>
                        <div class="space-y-2">
                            @foreach ($viewingContact->conversations->sortByDesc('last_message_at')->take(5) as $conversation)
                                <div class="flex items-center justify-between text-sm border border-zinc-200 dark:border-zinc-700 rounded-lg px-3 py-2">
                                    <span class="text-zinc-800 dark:text-zinc-200">{{ $conversation->status->label() }}</span>
                                    <span class="text-zinc-500 dark:text-zinc-400">
                                        {{ $conversation->assignedOperator?->name ?? 'Sin asignar' }} · {{ $conversation->last_message_at?->diffForHumans() ?? '—' }}
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="flex justify-end pt-2">
                    <flux:button type="button" wire:click="closeView">Cerrar</flux:button>
                </div>
            </div>
        @endif
    </flux:modal>

    <!-- Create Contact Modal -->
    <flux:modal wire:model.self="creating" data-test="create-contact-modal">
        <form wire:submit="store" class="space-y-4">
            <flux:heading size="lg">Añadir Cliente</flux:heading>

            <flux:input wire:model="createPhoneNumber" :label="__('Teléfono')" type="tel" required autocomplete="off" placeholder="+34600000000" />

            <flux:input wire:model="createDisplayName" label="Nombre (alias)" type="text" autocomplete="off" placeholder="Nombre para mostrar" />

            <flux:input wire:model="createProfileName" label="Perfil de Meta" type="text" autocomplete="off" placeholder="Nombre del perfil de WhatsApp" />

            @if ($availableTags->isNotEmpty())
                <fieldset>
                    <legend class="text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-2">Tags</legend>
                    <div class="flex flex-wrap gap-3">
                        @foreach ($availableTags as $tag)
                            <label class="inline-flex items-center gap-1.5 text-sm">
                                <input type="checkbox" wire:model="createTags" value="{{ $tag->id }}" class="rounded border-zinc-300 dark:border-zinc-600">
                                <x-tag-badge :name="$tag->name" :color="$tag->color" />
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @endif

            <div class="flex justify-end gap-2 pt-2">
                <flux:button type="button" wire:click="cancelCreate">Cancelar</flux:button>
                <flux:button type="submit" variant="primary" data-test="save-create-contact">Guardar</flux:button>
            </div>
        </form>
    </flux:modal>

    <!-- Edit Contact Modal -->
    <flux:modal wire:model.self="editing" data-test="edit-contact-modal">
        <form wire:submit="save" class="space-y-4">
            <flux:heading size="lg">Editar Cliente</flux:heading>

            <flux:input wire:model="editPhoneNumber" :label="__('Teléfono')" type="tel" required autocomplete="off" />

            <flux:input wire:model="editDisplayName" label="Nombre (alias)" type="text" autocomplete="off" />

            <flux:input wire:model="editProfileName" label="Perfil de Meta" type="text" autocomplete="off" />

            @if ($availableTags->isNotEmpty())
                <fieldset>
                    <legend class="text-sm font-medium text-zinc-700 dark:text-zinc-300 mb-2">Tags</legend>
                    <div class="flex flex-wrap gap-3">
                        @foreach ($availableTags as $tag)
                            <label class="inline-flex items-center gap-1.5 text-sm">
                                <input type="checkbox" wire:model="editTags" value="{{ $tag->id }}" class="rounded border-zinc-300 dark:border-zinc-600">
                                <x-tag-badge :name="$tag->name" :color="$tag->color" />
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @endif

            <div class="flex justify-end gap-2 pt-2">
                <flux:button type="button" wire:click="cancel">Cancelar</flux:button>
                <flux:button type="submit" variant="primary" data-test="save-edit-contact">Guardar</flux:button>
            </div>
        </form>
    </flux:modal>

    <!-- Delete Confirmation Modal -->
    <flux:modal wire:model.self="deletingId" data-test="delete-contact-modal">
        <div class="space-y-4">
            <flux:heading size="lg">Eliminar Contacto</flux:heading>

            <p class="text-zinc-600 dark:text-zinc-400">
                ¿Estás seguro de que quieres eliminar a <strong>{{ $deleteName }}</strong>?
            </p>

            <p class="text-sm text-red-600 dark:text-red-400">
                Se eliminarán también {{ $deleteConversationsCount }} conversaciones y {{ $deleteMessagesCount }} mensajes asociados. Esta acción no se puede deshacer.
            </p>

            <div class="flex justify-end gap-2 pt-2">
                <flux:button type="button" wire:click="cancelDelete">Cancelar</flux:button>
                <flux:button type="button" variant="danger" wire:click="delete" data-test="confirm-delete-contact">Eliminar</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
