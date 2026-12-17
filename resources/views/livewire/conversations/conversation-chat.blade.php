<div class="relative flex min-h-0 min-w-0 flex-1" x-data="{ contactOpen: false }" wire:poll.20s>
    <section class="relative flex min-w-0 flex-1 flex-col" aria-label="Conversación"
        x-data="chatAttachmentDropZone"
        x-on:dragenter="enterFileDropZone($event)"
        x-on:dragleave="leaveFileDropZone()"
        x-on:dragover="allowFileDrop($event)"
        x-on:drop="dropAttachment($event)">
        <div x-show="fileDragDepth > 0 && attachmentButton" x-cloak aria-hidden="true"
            class="pointer-events-none absolute inset-2 z-30 grid place-items-center rounded-xl border-2 border-dashed border-emerald-500 bg-emerald-50/90 p-3 text-center text-sm font-medium text-emerald-800 dark:bg-emerald-950/90 dark:text-emerald-100">
            Suelta el archivo para adjuntarlo
        </div>
        <header class="flex shrink-0 flex-wrap items-center justify-between gap-2 border-b border-zinc-200 bg-white px-3 py-3 dark:border-zinc-800 dark:bg-zinc-900 sm:px-4">
            <div class="flex min-w-0 flex-1 items-center gap-2.5">
                <button type="button" wire:click="$dispatch('chat-back')" aria-label="Volver a la bandeja"
                    class="rounded-md p-1.5 text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800 md:hidden">
                    <flux:icon.arrow-left class="size-4" />
                </button>
                <span aria-hidden="true" class="grid size-9 shrink-0 place-items-center rounded-full border border-blue-500/25 bg-blue-500/10 text-xs font-semibold text-blue-700 dark:text-blue-300">
                    <flux:icon.user class="size-4" />
                </span>
                <div class="min-w-0">
                    <div class="flex items-center gap-1">
                        <h2 title="{{ $conversation->displayTitle() }}" class="truncate text-sm font-semibold text-zinc-900 dark:text-zinc-100">{{ $conversation->displayTitle() }}</h2>
                        @can('editTitle', $conversation)
                            <flux:button size="xs" variant="ghost" icon="pencil-square" wire:click="editTitle" aria-label="Editar título de la conversación" />
                        @endcan
                    </div>
                    <p class="truncate text-xs text-zinc-500 dark:text-zinc-400">
                        {{ $conversation->contact?->phone_number }} · {{ $conversation->status->label() }}
                        @if ($language = $conversation->language())
                            · <span>{{ $language->label() }}</span>
                        @endif
                    </p>
                </div>
            </div>

            <div class="flex shrink-0 items-center gap-1">
                <button type="button" x-on:click="contactOpen = true" aria-label="Ver ficha del contacto"
                    x-bind:aria-expanded="contactOpen" class="rounded-md p-1.5 text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800 xl:hidden">
                    <flux:icon.identification class="size-5" />
                </button>
                @can('take', $conversation)
                    <flux:button size="sm" variant="filled" color="emerald" wire:click="takeConversation">Tomar</flux:button>
                @endcan
                @can('release', $conversation)
                    <flux:button size="sm" variant="ghost" wire:click="releaseConversation">Liberar</flux:button>
                @endcan
                @can('close', $conversation)
                    <flux:button size="sm" variant="filled" color="emerald" wire:click="closeConversation">Cerrar</flux:button>
                @endcan
                @can('reopenClosed', $conversation)
                    <flux:button size="sm" variant="filled" color="emerald" wire:click="reopenClosedConversation"
                        wire:loading.attr="disabled" wire:target="reopenClosedConversation">Reabrir conversación</flux:button>
                @endcan
            </div>
        </header>

        @can('editTitle', $conversation)
            @if ($titleDraft !== null)
                <form wire:submit="saveTitle" wire:key="edit-title-{{ $conversation->id }}"
                    x-on:keydown.escape.prevent="$wire.set('titleDraft', null)"
                    class="space-y-2 border-b border-zinc-200 bg-white px-4 py-3 dark:border-zinc-800 dark:bg-zinc-900">
                    <flux:input wire:model="titleDraft" label="Título interno" maxlength="100" placeholder="Interesado en el piso de Sitges"
                        x-init="$nextTick(() => $el.focus())" />
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="me-auto text-xs text-zinc-500 dark:text-zinc-400">Déjalo en blanco para quitar el título.</span>
                        <flux:button size="sm" wire:click="$set('titleDraft', null)">Cancelar</flux:button>
                        <flux:button type="submit" size="sm" variant="primary">Guardar</flux:button>
                    </div>
                </form>
            @endif
        @endcan

        <div
            class="min-h-0 flex-1 space-y-3 overflow-y-auto overscroll-contain px-3 py-4 sm:px-5"
            x-data="conversationTimeline"
            x-on:scroll.passive="onScroll()"
            x-on:visibilitychange.document="scheduleRead()"
            x-on:resize.window="scheduleRead()"
            x-on:message-sent.window="scrollToBottom()"
        >
            @if ($hasOlderMessages)
                <div class="text-center">
                    <flux:button size="sm" variant="ghost" icon="arrow-up" wire:click="loadOlderMessages" x-on:click="followLatest = false">
                        Cargar mensajes anteriores
                    </flux:button>
                </div>
            @endif

            @php
                $now = now($chatTimezone)->toImmutable();
                $today = $now->toDateString();
                $yesterday = $now->subDay()->toDateString();
                $previousDay = null;
            @endphp

            @forelse ($timeline as $message)
                @if (is_array($message))
                    <p wire:key="period-{{ $message['key'] }}" class="text-center text-xs text-zinc-500 dark:text-zinc-400">
                        {{ $message['label'] }} · {{ $message['at']->setTimezone($chatTimezone)->format('d/m/Y H:i') }}
                    </p>
                    @continue
                @endif
                @php
                    $messageTime = $message->created_at->setTimezone($chatTimezone);
                    $messageDay = $messageTime->toDateString();
                    $outbound = $message->isOutbound();
                    $automatic = $message->origin === \App\Enums\MessageOrigin::System;
                    $unread = $message->isInbound() && $message->read_at === null;
                @endphp
                @if ($previousDay !== $messageDay)
                    <div wire:key="timeline-day-{{ $messageDay }}" class="flex items-center gap-3">
                        <span class="flex-1 border-t border-zinc-200 dark:border-zinc-800" aria-hidden="true"></span>
                        <time datetime="{{ $messageDay }}" title="{{ $messageTime->format('d/m/Y') }}"
                            class="shrink-0 rounded-full bg-zinc-100 px-2.5 py-0.5 text-xs font-medium text-zinc-600 dark:bg-zinc-800 dark:text-zinc-400">
                            {{ match ($messageDay) {
                                $today => 'Hoy',
                                $yesterday => 'Ayer',
                                default => $messageTime->format('d/m/Y'),
                            } }}
                        </time>
                        <span class="flex-1 border-t border-zinc-200 dark:border-zinc-800" aria-hidden="true"></span>
                    </div>
                    @php
                        $previousDay = $messageDay;
                    @endphp
                @endif
                <div wire:key="timeline-message-{{ $message->id }}" data-message
                    @class(['flex', 'justify-center' => $automatic, 'justify-end' => $outbound && ! $automatic])>
                    <div @if ($unread) data-unread-message="{{ $message->id }}" @endif
                        @class([
                            'max-w-[85%] rounded-2xl border px-3.5 py-2 text-sm sm:max-w-[80%]',
                            'rounded-ee-sm border-emerald-700 bg-emerald-700 text-white dark:border-emerald-800 dark:bg-emerald-800' => $outbound && ! $automatic,
                            'rounded-es-sm border-zinc-200 bg-white text-zinc-900 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-100' => ! $outbound && ! $automatic,
                            'border-zinc-200 bg-zinc-100 text-zinc-700 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-300' => $automatic,
                            'ring-1 ring-emerald-500/70' => $unread,
                        ])>
                        @if ($message->body)
                            <p class="whitespace-pre-wrap wrap-break-word">{{ $message->body }}</p>
                        @endif
                        @if ($attachment = $message->attachment)
                            @can('view', $attachment)
                                @php
                                    $preview = $attachment->canPreview();
                                    $filename = $attachment->original_filename ?: __('Adjunto');
                                    $format = $attachment->formatLabel();
                                    $downloadUrl = route('attachments.show', $attachment);
                                @endphp
                                <div wire:key="chat-attachment-{{ $attachment->id }}"
                                    @class([
                                        'flex min-w-0 items-center gap-1 rounded-lg p-1',
                                        'mt-2' => filled($message->body),
                                        'bg-black/15' => $outbound,
                                        'bg-zinc-100 dark:bg-zinc-800' => ! $outbound,
                                    ])>
                                    <a href="{{ $preview ? route('attachments.show', ['attachment' => $attachment, 'preview' => 1]) : $downloadUrl }}"
                                        @if ($preview) target="_blank" rel="noopener noreferrer" @endif
                                        title="{{ $filename }}"
                                        class="flex min-w-0 flex-1 items-center gap-2 rounded-md p-1 hover:underline focus-visible:outline-2">
                                        <span @class([
                                            'flex shrink-0 flex-col items-center rounded-md px-1.5 py-1 text-[10px] leading-tight font-bold',
                                            'bg-red-50 text-red-700' => $format === 'PDF',
                                            'bg-violet-50 text-violet-700' => $format === 'IMG',
                                            'bg-blue-50 text-blue-800' => ! in_array($format, ['PDF', 'IMG'], true),
                                        ])>
                                            @if ($format === 'IMG')
                                                <flux:icon.photo class="size-4" />
                                            @elseif ($format === 'AUDIO' || $format === 'VIDEO')
                                                <flux:icon.play-circle class="size-4" />
                                            @else
                                                <flux:icon.document-text class="size-4" />
                                            @endif
                                            {{ $format }}
                                        </span>
                                        <span class="min-w-0">
                                            <span class="block truncate text-sm font-medium">{{ $filename }}</span>
                                            <span class="block text-xs opacity-90">{{ $preview ? 'Ver archivo' : 'Descargar' }}</span>
                                        </span>
                                    </a>
                                    @if ($preview)
                                        <a href="{{ $downloadUrl }}" title="Descargar" aria-label="Descargar {{ $filename }}"
                                            class="shrink-0 rounded-md p-2 hover:bg-black/10 focus-visible:outline-2">
                                            <flux:icon.arrow-down-tray class="size-4" />
                                        </a>
                                    @endif
                                </div>
                            @endcan
                        @elseif ($message->whatsapp_media_id !== null && $outbound)
                            <p class="text-xs opacity-75">Adjunto no disponible</p>
                        @elseif ($message->whatsapp_media_id !== null)
                            <p class="text-xs opacity-75">
                                {{ $message->error_code === \App\Models\Message::MEDIA_DOWNLOAD_FAILED
                                    ? __('No se pudo descargar el adjunto')
                                    : __('Adjunto pendiente de descarga') }}
                            </p>
                        @elseif (! $message->body)
                            <p class="text-xs opacity-75">{{ __('Mensaje sin texto') }}</p>
                        @endif
                        <div class="mt-1 flex flex-wrap items-center justify-end gap-1.5 text-[11px]">
                            @if ($unread)
                                <span class="me-auto font-medium text-emerald-700 dark:text-emerald-400">Sin leer</span>
                            @endif
                            <time datetime="{{ $messageTime->toAtomString() }}" class="opacity-75">{{ $messageTime->format('H:i') }}</time>
                            @if ($outbound)
                                @switch($message->status)
                                    @case(\App\Enums\MessageStatus::Sent)
                                        <span aria-label="Enviado">✓</span>
                                        @break
                                    @case(\App\Enums\MessageStatus::Delivered)
                                        <span aria-label="Entregado">✓✓</span>
                                        @break
                                    @case(\App\Enums\MessageStatus::Read)
                                        <span aria-label="Leído" class="text-cyan-200">✓✓</span>
                                        @break
                                    @case(\App\Enums\MessageStatus::Failed)
                                        <span aria-label="Error de entrega" class="text-rose-200">⚠</span>
                                        @break
                                @endswitch
                            @endif
                        </div>
                    </div>
                </div>
            @empty
                <p class="py-8 text-center text-sm text-zinc-500 dark:text-zinc-400">Aún no hay mensajes.</p>
            @endforelse
        </div>

        @can('reply', $conversation)
            <livewire:conversations.message-composer :conversation="$conversation"
                :key="'composer-'.$conversation->id.'-'.($windowEndsAt?->isFuture() ? 'text' : 'template').'-'.($conversation->manual_language?->value ?? 'unmarked')" />
        @endcan
    </section>

    <aside aria-label="Ficha del contacto"
        x-bind:class="{ 'flex': contactOpen, 'hidden': !contactOpen }"
        class="absolute inset-y-0 end-0 z-10 hidden w-full shrink-0 flex-col gap-5 overflow-y-auto overscroll-contain border-s border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900 sm:w-68 xl:static xl:z-auto xl:flex xl:w-60 2xl:w-68">
        <div class="flex items-center justify-between gap-2">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">Ficha del contacto</h3>
            <button type="button" x-on:click="contactOpen = false" aria-label="Ocultar ficha del contacto"
                class="rounded-md p-1.5 text-zinc-500 hover:bg-zinc-100 dark:hover:bg-zinc-800 xl:hidden">
                <flux:icon.x-mark class="size-4" />
            </button>
        </div>

        <dl class="space-y-2.5 rounded-xl border border-zinc-200 bg-zinc-50 p-3 text-xs dark:border-zinc-800 dark:bg-zinc-950">
            <div class="flex flex-wrap justify-between gap-1">
                <dt class="text-zinc-500 dark:text-zinc-400">Teléfono</dt>
                <dd class="font-medium text-zinc-900 dark:text-zinc-100">{{ $conversation->contact?->phone_number ?? '—' }}</dd>
            </div>
            <div class="flex flex-wrap justify-between gap-1">
                <dt class="text-zinc-500 dark:text-zinc-400">Idioma del contacto</dt>
                <dd class="font-medium text-zinc-900 dark:text-zinc-100">{{ $conversation->contact?->language?->label() ?? 'Sin marcar' }}</dd>
            </div>
            @if ($windowEndsAt)
                <div class="flex flex-wrap justify-between gap-1">
                    <dt class="text-zinc-500 dark:text-zinc-400">Ventana de WhatsApp</dt>
                    <dd @class([
                        'font-medium',
                        'text-emerald-700 dark:text-emerald-400' => $windowEndsAt->isFuture(),
                        'text-zinc-700 dark:text-zinc-300' => $windowEndsAt->isPast(),
                    ])>{{ $windowEndsAt->isFuture() ? $windowEndsAt->shortAbsoluteDiffForHumans(null, 2) : 'Vencida' }}</dd>
                </div>
            @endif
        </dl>

        <div class="space-y-3">
            <h3 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">Gestión del chat</h3>

            <p class="flex flex-wrap justify-between gap-1 text-xs">
                <span class="text-zinc-500 dark:text-zinc-400">Operador</span>
                <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ $conversation->assignedOperator?->name ?? 'Sin asignar' }}</span>
            </p>

            <div class="space-y-1">
                <label class="block text-xs text-zinc-600 dark:text-zinc-400">
                    Idioma del chat
                    <select
                        @disabled(auth()->user()->cannot('markLanguage', $conversation))
                        wire:change="markLanguage($event.target.value)"
                        wire:loading.attr="disabled"
                        wire:target="markLanguage"
                        class="mt-1 block w-full rounded-md border border-zinc-200 bg-zinc-50 px-2 py-1.5 text-xs text-zinc-900 disabled:opacity-70 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-100">
                        <option value="" @selected($conversation->manual_language === null)>Automático · {{ $conversation->automaticLanguage()?->label() ?? 'Sin marcar' }}</option>
                        @foreach (\App\Enums\ConversationLanguage::cases() as $language)
                            <option value="{{ $language->value }}" @selected($conversation->manual_language === $language)>{{ $language->label() }}</option>
                        @endforeach
                    </select>
                </label>
                @can('take', $conversation)
                    <p class="text-xs text-zinc-500 dark:text-zinc-400">Toma el chat para editar el idioma.</p>
                @endcan
                @error('language')
                    <p role="alert" class="text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
            </div>

            <div class="space-y-1.5">
                <div class="flex items-center justify-between gap-1">
                    <p class="text-xs text-zinc-600 dark:text-zinc-400">Tags</p>
                    @can('editTags', $conversation)
                        <flux:modal.trigger name="conversation-tags-{{ $conversation->id }}">
                            <flux:button size="xs" variant="ghost" icon="plus" aria-label="Editar tags">Editar</flux:button>
                        </flux:modal.trigger>
                    @endcan
                </div>

                <div class="flex flex-wrap gap-1" role="group" aria-label="Tags asignados">
                    @forelse ($conversation->tags as $tag)
                        <x-tag-badge :name="$tag->name" :color="$tag->color" wire:key="chat-tag-{{ $tag->id }}" />
                    @empty
                        <span class="text-xs text-zinc-500 dark:text-zinc-400">Sin tags</span>
                    @endforelse
                </div>

                @can('editTags', $conversation)
                    <flux:modal name="conversation-tags-{{ $conversation->id }}" scroll="body" aria-label="Tags de la conversación">
                        <div class="space-y-4">
                            <flux:heading size="lg">Tags de la conversación</flux:heading>
                            <fieldset class="space-y-2" wire:loading.attr="disabled" wire:target="setTag">
                                <legend class="sr-only">Etiquetas disponibles</legend>
                                @forelse ($availableTags as $tag)
                                    <label class="flex items-center gap-2 text-sm" wire:key="conversation-tag-option-{{ $tag->id }}">
                                        <input type="checkbox" @checked($conversation->tags->contains($tag->id))
                                            wire:change="setTag({{ $tag->id }}, $event.target.checked)">
                                        <x-tag-badge :name="$tag->name" :color="$tag->color" />
                                    </label>
                                @empty
                                    <flux:text>No hay etiquetas disponibles.</flux:text>
                                @endforelse
                            </fieldset>

                            @error('tag')
                                <p role="alert" class="text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                            @enderror
                        </div>
                    </flux:modal>
                @endcan
            </div>
        </div>
    </aside>
</div>
