<div class="shrink-0 border-t border-zinc-200 bg-white px-3 py-3 dark:border-zinc-800 dark:bg-zinc-900 sm:px-4"
    @if ($windowIsOpen) x-data="chatMessageComposer" x-on:message-sent="clearAttachment()" @else x-data @endif
    @if ($showReopening) wire:poll.10s @endif>
    @if ($windowIsOpen)
        <div class="mb-2 flex items-center justify-between gap-2">
            <span class="text-xs font-medium text-emerald-700 dark:text-emerald-400">WhatsApp</span>
            <button type="button"
                x-bind:disabled="sending"
                x-on:click="$wire.body = '¡Hola! Gracias por contactar con Taylor Wimpey España. ¿En qué promoción estás interesado?'; $refs.message.focus()"
                class="inline-flex items-center gap-1 rounded-md border border-zinc-200 px-2 py-1 text-xs font-medium text-zinc-700 hover:bg-zinc-100 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800">
                <flux:icon.bolt class="size-3.5 text-amber-500" />
                Saludo
            </button>
        </div>

    @endif

    @if ($windowIsOpen)
        <div x-show="attachment" x-cloak
            class="mb-2 flex w-fit max-w-full items-center gap-2 rounded-lg border border-zinc-200 bg-zinc-50 py-1 ps-2 pe-1 text-xs text-zinc-700 dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-200">
            <flux:icon.paper-clip class="size-4 shrink-0" />
            <span x-text="attachment?.name" x-bind:title="attachment?.name" class="truncate" role="status"></span>
            <button type="button" aria-label="Quitar adjunto" title="Quitar adjunto"
                x-on:click="clearAttachment(); $refs.attachButton.focus()"
                x-bind:disabled="sending"
                class="grid size-7 shrink-0 place-items-center rounded-md text-zinc-500 hover:bg-zinc-200 focus-visible:outline-2 focus-visible:outline-emerald-600 disabled:opacity-50 dark:text-zinc-400 dark:hover:bg-zinc-800">
                <flux:icon.x-mark class="size-4" />
            </button>
        </div>
    @endif

    @if ($windowIsOpen || $showReopening)
        <form x-on:submit.prevent="{{ $windowIsOpen ? 'submitChatMessage()' : '' }}" class="flex items-end gap-2">
            <div class="relative min-w-0 flex-1" @if ($windowIsOpen) x-id="['emoji-picker']" x-on:click.outside="emojiPickerOpen = false" @endif>
                <textarea
                    x-ref="message"
                    wire:model="body"
                    rows="1"
                    maxlength="4096"
                    aria-label="Mensaje de WhatsApp"
                    placeholder="{{ $windowIsOpen ? 'Escribe un mensaje…' : 'Ventana de WhatsApp vencida' }}"
                    @disabled(! $windowIsOpen)
                    @if ($windowIsOpen) x-on:input="emojiLimitReached = false" x-bind:readonly="sending" @endif
                    @class([
                        'block field-sizing-content max-h-32 min-h-10 w-full resize-none rounded-lg border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm text-zinc-900 placeholder:text-zinc-500 focus:border-emerald-500 focus:outline-none dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100',
                        'pe-20' => $windowIsOpen,
                    ])
                    x-on:keydown.enter="if (!$event.shiftKey && !$event.isComposing) { $event.preventDefault(); $refs.send.click() }"
                ></textarea>

                @if ($windowIsOpen)
                    <input type="file" x-ref="attachmentInput" hidden accept="{{ $attachmentMimeTypes }}"
                        data-max-bytes="{{ $attachmentLimit }}"
                        x-on:change="selectAttachment($event.target.files); $event.target.value = ''">

                    <button
                        type="button"
                        data-chat-attach
                        x-ref="attachButton"
                        title="Adjuntar archivo"
                        aria-label="Adjuntar archivo"
                        x-bind:disabled="sending"
                        x-on:click="$refs.attachmentInput.click()"
                        x-on:chat-file-dropped="selectAttachment($event.detail)"
                        class="absolute end-10 bottom-1 grid size-8 place-items-center rounded-md text-zinc-500 hover:bg-zinc-200 hover:text-zinc-900 focus-visible:outline-2 focus-visible:outline-emerald-600 disabled:opacity-50 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-100"
                    >
                        <flux:icon.paper-clip class="size-5" />
                    </button>

                    <button
                        type="button"
                        title="Insertar emojis"
                        aria-label="Insertar emojis"
                        aria-haspopup="dialog"
                        x-bind:aria-controls="$id('emoji-picker')"
                        x-bind:aria-expanded="emojiPickerOpen"
                        x-bind:disabled="sending"
                        x-on:click="toggleEmojiPicker()"
                        class="absolute end-1 bottom-1 grid size-8 place-items-center rounded-md text-zinc-500 hover:bg-zinc-200 hover:text-zinc-900 focus-visible:outline-2 focus-visible:outline-emerald-600 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-100"
                    >
                        <flux:icon.face-smile class="size-5" />
                    </button>

                    <template x-if="emojiPickerOpen">
                        <div
                            x-bind:id="$id('emoji-picker')"
                            role="dialog"
                            aria-label="Emojis"
                            x-on:keydown.escape.stop.prevent="closeEmojiPicker()"
                            class="absolute end-0 bottom-full z-20 mb-2 w-full max-w-xs rounded-xl border border-zinc-200 bg-white p-2 shadow-lg dark:border-zinc-700 dark:bg-zinc-900"
                        >
                            <div class="flex items-center gap-1">
                                <label class="relative min-w-0 flex-1">
                                    <flux:icon.magnifying-glass class="pointer-events-none absolute start-2.5 top-2.5 size-4 text-zinc-500" />
                                    <input
                                        x-ref="emojiSearch"
                                        x-model="emojiQuery"
                                        x-on:keydown.enter.prevent
                                        type="search"
                                        aria-label="Buscar emojis"
                                        placeholder="Buscar emojis…"
                                        class="w-full rounded-lg border border-zinc-200 bg-zinc-50 py-2 pe-2 ps-8 text-sm text-zinc-900 placeholder:text-zinc-500 focus:border-emerald-500 focus:outline-none dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100"
                                    >
                                </label>
                                <button
                                    type="button"
                                    aria-label="Cerrar selector de emojis"
                                    title="Cerrar selector de emojis"
                                    x-on:click="closeEmojiPicker()"
                                    class="grid size-8 shrink-0 place-items-center rounded-md text-zinc-500 hover:bg-zinc-100 hover:text-zinc-900 focus-visible:outline-2 focus-visible:outline-emerald-600 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-100"
                                >
                                    <flux:icon.x-mark class="size-5" />
                                </button>
                            </div>

                            <div class="mt-2 max-h-[min(16rem,35dvh)] space-y-2 overflow-y-auto overscroll-contain">
                                <template x-for="group in matchingEmojiGroups" x-bind:key="group.label">
                                    <div>
                                        <p x-text="group.label" class="px-1 text-xs font-medium text-zinc-500 dark:text-zinc-400"></p>
                                        <div class="mt-1 grid grid-cols-[repeat(auto-fill,minmax(2.25rem,1fr))]">
                                            <template x-for="emoji in group.emojis" x-bind:key="emoji.symbol">
                                                <button
                                                    type="button"
                                                    x-text="emoji.symbol"
                                                    x-bind:aria-label="emoji.name"
                                                    x-bind:title="emoji.name"
                                                    x-on:click="insertEmoji(emoji.symbol)"
                                                    class="grid h-9 place-items-center rounded-md text-xl hover:bg-zinc-100 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-emerald-600 dark:hover:bg-zinc-800"
                                                ></button>
                                            </template>
                                        </div>
                                    </div>
                                </template>
                                <p x-bind:hidden="matchingEmojiGroups.length > 0" role="status" class="px-2 py-3 text-center text-sm text-zinc-500 dark:text-zinc-400">
                                    No se encontraron emojis.
                                </p>
                            </div>
                            <p x-bind:hidden="!emojiLimitReached" role="status" class="px-2 pt-2 text-xs text-zinc-600 dark:text-zinc-400">
                                Has alcanzado el límite de caracteres del mensaje.
                            </p>
                        </div>
                    </template>
                @endif
            </div>
            <button
                x-ref="send"
                type="submit"
                @disabled(! $windowIsOpen)
                @if ($windowIsOpen) x-bind:disabled="sending" @endif
                class="min-h-10 rounded-lg bg-emerald-700 px-3 py-2 text-sm font-medium text-white transition hover:bg-emerald-800 disabled:opacity-50 sm:px-4"
            >
                @if ($windowIsOpen)
                    <span x-show="!sending">Enviar</span>
                    <span x-show="sending" x-cloak role="status">Enviando…</span>
                @else
                    Enviar
                @endif
            </button>
        </form>
        @if ($windowIsOpen)
            <p x-text="attachmentError" x-show="attachmentError" x-cloak
                class="mt-1 text-xs text-red-600 dark:text-red-400" role="alert"></p>
            @error('attachment')
                <p x-show="attachmentUploaded" x-cloak class="mt-1 text-xs text-red-600 dark:text-red-400" role="alert">{{ $message }}</p>
            @enderror
        @endif
        @error('body')
            <p class="mt-1 text-xs text-red-600 dark:text-red-400" role="alert">{{ $message }}</p>
        @enderror
    @endif

    @if ($showReopening)
        <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
            <div class="min-w-0 flex-1">
                @if ($reopening['failed'] ?? false)
                    <flux:text>Falló el último envío de la plantilla.</flux:text>
                @endif
                <div role="status">
                    <flux:text>{{ $reopening === null ? 'Toma el chat para reabrir la conversación.' : ($reopening['blockedReason'] ?? 'Envía una plantilla aprobada para retomar la consulta.') }}</flux:text>
                </div>
                @error('reopen')
                    <p class="mt-1 text-xs text-red-600 dark:text-red-400" role="alert">{{ $message }}</p>
                @enderror
            </div>
            <flux:button type="button" variant="primary" size="sm" wire:click="reopenConversation"
                wire:loading.attr="disabled" wire:target="reopenConversation"
                :disabled="$reopening === null || $reopening['blockedReason'] !== null">
                {{ ($reopening['failed'] ?? false) ? 'Reintentar reapertura' : 'Reabrir conversación' }}
            </flux:button>
        </div>
    @elseif (! $windowIsOpen)
        <div class="space-y-3">
            <flux:text>Envía una plantilla si el contacto todavía no ha respondido o han pasado 24 horas desde su último mensaje.</flux:text>
            <x-conversation-template-form :templates="$templates" />
        </div>
    @endif
</div>
