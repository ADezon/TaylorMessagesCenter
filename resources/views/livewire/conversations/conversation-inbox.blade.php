<div wire:poll.20s class="flex h-[calc(100dvh-3.5rem)] min-w-0 overflow-hidden bg-zinc-50 dark:bg-zinc-950 lg:h-dvh">
    <section
        aria-label="Bandeja de conversaciones"
        @class([
            'min-h-0 flex-col border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900 md:flex md:w-72 md:shrink-0 md:border-e lg:w-[clamp(18rem,calc(100%_-_28rem),27.5rem)] 2xl:w-[29.5rem]',
            'hidden' => $selectedConversation,
            'flex w-full' => ! $selectedConversation,
        ])
    >
        <div class="space-y-3 border-b border-zinc-200 px-3 py-4 dark:border-zinc-800">
            <h1 class="px-1 text-base font-semibold text-zinc-900 dark:text-zinc-100">Bandeja</h1>

            <div class="grid grid-cols-2 gap-0.5 rounded-lg border border-zinc-200 bg-zinc-50 p-0.5 dark:border-zinc-800 dark:bg-zinc-950" role="group" aria-label="Colas de conversaciones">
                @php
                    $tabs = [
                        'pending' => ['Pendientes', $this->pendingCount, 'bg-amber-500/15 text-amber-700 dark:text-amber-300'],
                        'mine' => ['Mis chats', $this->myChatsCount, 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300'],
                    ];
                    if ($this->canViewOutOfHours) {
                        $tabs['out_of_hours'] = ['Fuera de horario', $this->outOfHoursCount, 'bg-violet-500/15 text-violet-700 dark:text-violet-300'];
                    }
                    if ($this->canViewInProgress) {
                        $tabs['in_progress'] = ['En curso', null, null];
                    }
                    $tabs['closed'] = ['Cerradas', null, null];
                @endphp
                @foreach ($tabs as $tab => [$label, $count, $color])
                    <button
                        type="button"
                        wire:key="inbox-tab-{{ $tab }}"
                        wire:click="setFilter('{{ $tab }}')"
                        aria-pressed="{{ $filter === $tab ? 'true' : 'false' }}"
                        @if ($tab === 'out_of_hours') aria-label="Fuera de horario ({{ $count }})" @endif
                        @class([
                            'flex items-center justify-center gap-1 whitespace-nowrap rounded-md px-1 py-1.5 text-xs font-medium transition',
                            'col-span-2' => $tab === 'closed' && $this->canViewInProgress,
                            'bg-white text-zinc-900 shadow-xs dark:bg-zinc-800 dark:text-white' => $filter === $tab,
                            'text-zinc-600 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-zinc-100' => $filter !== $tab,
                        ])
                    >
                        {{ $label }}
                        @if ($count !== null)
                            <span class="rounded-full px-1.5 text-[10px] tabular-nums {{ $color }}">{{ $count }}</span>
                        @endif
                    </button>
                @endforeach
            </div>

            <div class="flex items-center gap-2">
                <label class="relative min-w-0 flex-1">
                    <span class="sr-only">Buscar nombre, título, teléfono o mensaje</span>
                    <flux:icon.magnifying-glass class="pointer-events-none absolute start-2.5 top-2.5 size-4 text-zinc-500" />
                    <input type="search" wire:model.live.debounce.300ms="search" maxlength="150" placeholder="Buscar conversaciones…"
                        class="w-full rounded-lg border border-zinc-200 bg-zinc-50 py-2 pe-2 ps-8 text-xs text-zinc-900 placeholder:text-zinc-500 focus:border-blue-500 focus:outline-none dark:border-zinc-800 dark:bg-zinc-950 dark:text-zinc-100">
                </label>

                <select wire:model.live="languageFilter" aria-label="Filtrar por idioma"
                    class="max-w-24 rounded-lg border border-zinc-200 bg-zinc-50 px-1.5 py-2 text-xs text-zinc-700 dark:border-zinc-800 dark:bg-zinc-950 dark:text-zinc-300">
                    <option value="">Idioma</option>
                    @foreach (\App\Enums\ConversationLanguage::cases() as $language)
                        <option value="{{ $language->value }}">{{ $language->label() }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="flex-1 overflow-y-auto overscroll-contain">
            <div id="conversation-list-start" aria-hidden="true"></div>
            @forelse ($conversations as $conversation)
                @php
                    $name = $conversation->contact?->display_name ?: ($conversation->contact?->profile_name ?: $conversation->contact?->phone_number);
                    $isSelected = $selectedConversation?->id === $conversation->id;
                    $unread = $conversation->unread_messages_count;
                    $language = $conversation->language();
                    $lastMessage = $conversation->latestMessage;
                @endphp
                <div wire:key="inbox-conversation-{{ $conversation->id }}" @class([
                    'border-s-2 border-b border-b-zinc-100 transition dark:border-b-zinc-800',
                    'border-s-blue-500 bg-blue-50 dark:bg-zinc-800' => $isSelected,
                    'border-s-transparent hover:bg-zinc-50 dark:hover:bg-zinc-800/65' => ! $isSelected,
                ])>
                    <a href="{{ route('conversations.show', $conversation) }}" wire:click.prevent="openConversation({{ $conversation->id }})"
                        @if ($isSelected) aria-current="true" @endif
                        class="block px-3 py-3 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-blue-500">
                        <div class="flex items-start gap-2.5">
                            <span aria-hidden="true" class="grid size-8 shrink-0 place-items-center rounded-full border border-zinc-200 bg-zinc-100 text-[11px] font-semibold text-zinc-700 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200">
                                {{ mb_strtoupper(\Illuminate\Support\Str::of($name ?? '?')->trim()->explode(' ')->filter()->take(2)->map(fn ($part) => mb_substr($part, 0, 1))->implode('')) }}
                            </span>
                            <div class="min-w-0 flex-1">
                                <p title="{{ $conversation->displayTitle() }}" class="truncate text-sm font-semibold text-zinc-900 dark:text-zinc-100">{{ $conversation->displayTitle() }}</p>
                                @if ($filter === 'in_progress')
                                    <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $conversation->assignedOperator?->name }}</p>
                                @endif
                                <p @class([
                                    'truncate text-xs',
                                    'font-medium text-zinc-800 dark:text-zinc-200' => $unread,
                                    'text-zinc-500 dark:text-zinc-400' => ! $unread,
                                ])>
                                    @if ($lastMessage)
                                        <span class="font-medium">{{ match ($lastMessage->origin) {
                                            \App\Enums\MessageOrigin::Customer => $conversation->contact?->profile_name ?: __('Usuario'),
                                            \App\Enums\MessageOrigin::Operator => __('Operador'),
                                            \App\Enums\MessageOrigin::System => __('Automático'),
                                        } }}:</span>
                                        {{ \Illuminate\Support\Str::limit($lastMessage->body ?? __('Mensaje sin texto'), 90) }}
                                    @else
                                        {{ __('Sin mensajes') }}
                                    @endif
                                </p>
                            </div>
                            <div class="flex shrink-0 flex-col items-end gap-1">
                                @if ($conversation->last_message_at)
                                    <time datetime="{{ $conversation->last_message_at->toAtomString() }}" class="text-[11px] text-zinc-500 dark:text-zinc-400">{{ $conversation->last_message_at->isToday() ? $conversation->last_message_at->format('H:i') : $conversation->last_message_at->format('d/m') }}</time>
                                @endif
                                @if ($unread)
                                    <span class="min-w-5 rounded-full bg-emerald-500 px-1 text-center text-[11px] leading-5 font-semibold text-zinc-950 tabular-nums"
                                        aria-label="{{ $unread === 1 ? '1 mensaje sin leer' : $unread.' mensajes sin leer' }}">{{ $unread }}</span>
                                @endif
                            </div>
                        </div>
                        <div class="mt-2 flex flex-wrap items-center gap-1">
                            @if ($language)
                                <span class="rounded bg-zinc-100 px-1.5 py-0.5 text-[10px] font-medium text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">{{ $language->label() }}</span>
                            @endif
                            @foreach ($conversation->tags as $tag)
                                <x-tag-badge :name="$tag->name" :color="$tag->color" wire:key="inbox-tag-{{ $conversation->id }}-{{ $tag->id }}" />
                            @endforeach
                            <span class="ms-auto text-[10px] text-zinc-500 dark:text-zinc-400">{{ $conversation->status->label() }}</span>
                        </div>
                    </a>
                </div>
            @empty
                <p class="px-4 py-10 text-center text-sm text-zinc-500 dark:text-zinc-400">No hay conversaciones{{ $search || $languageFilter ? ' con estos filtros' : '' }}.</p>
            @endforelse
        </div>

        @if ($filter === 'closed' && $conversations->hasPages())
            <flux:pagination :paginator="$conversations" scroll-to="#conversation-list-start" class="px-3 py-2" />
        @endif
    </section>

    @if ($selectedConversation)
        <livewire:conversations.conversation-chat :conversation="$selectedConversation" :key="'inbox-chat-'.$selectedConversation->id" />
    @else
        <div class="hidden flex-1 flex-col items-center justify-center gap-3 bg-zinc-50 text-zinc-500 dark:bg-zinc-950 dark:text-zinc-400 md:flex">
            <flux:icon.chat-bubble-left-right class="size-8 text-zinc-400 dark:text-zinc-500" />
            <p class="text-sm">Selecciona una conversación.</p>
        </div>
    @endif
</div>
