<div class="max-w-3xl space-y-5">
    <div>
        <flux:heading size="lg">Auto-respuestas</flux:heading>
        <flux:text class="mt-1">Se usa el idioma del contacto o el detectado en su mensaje. Si se desconoce el idioma o falta la traducción, se responde en inglés.</flux:text>
    </div>

    @foreach ($labels as $key => $label)
        @php
            $code = $selected[$key];
            $completed = array_filter(array_intersect_key($saved[$key]['messages'], $languages), fn ($text) => filled($text));
        @endphp
        <form wire:key="reply-{{ $key }}" wire:submit="save('{{ $key }}')"
            class="space-y-4 rounded-xl border border-zinc-200 p-4 sm:p-5 dark:border-zinc-700">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <flux:heading size="lg">{{ $label }}</flux:heading>
                <flux:checkbox wire:model="rules.{{ $key }}.enabled" label="Activada" />
            </div>
            @if ($key === 'operators_busy')
                <flux:input type="number" min="0" step="any" wire:model="rules.operators_busy.minutes"
                    label="Tiempo de espera (minutos)" class="max-w-xs" />
                <flux:text size="sm">Se envía si ningún operador toma el chat durante ese tiempo. La espera es común a todos los idiomas.</flux:text>
            @else
                <flux:text size="sm">Se envía al recibir el primer mensaje fuera de horario. Se vuelve a activar al abrir el siguiente día laborable.</flux:text>
            @endif

            <div class="space-y-2">
                <p class="text-sm text-zinc-600 dark:text-zinc-300">{{ count($completed) }} de {{ count($languages) }} idiomas disponibles</p>
                @if (!isset($completed['en']))
                    <flux:text size="sm">Guarda el mensaje en inglés para añadir traducciones.</flux:text>
                @endif
                <div role="group" aria-label="Idiomas de {{ $label }}" class="flex flex-wrap gap-1.5">
                    @foreach ($languages as $locale => $language)
                        <button type="button" wire:key="{{ $key }}-{{ $locale }}"
                            wire:click="selectLanguage('{{ $key }}', '{{ $locale }}')"
                            @disabled($locale !== 'en' && !isset($completed['en']))
                            title="{{ $language->label() }} · {{ isset($completed[$locale]) ? 'Disponible' : 'Pendiente' }}"
                            aria-label="{{ $language->label() }}, {{ isset($completed[$locale]) ? 'disponible' : 'pendiente' }}"
                            aria-pressed="{{ $locale === $code ? 'true' : 'false' }}"
                            @class([
                                'flex items-center gap-1.5 rounded-lg border px-2.5 py-1.5 text-xs font-semibold',
                                'border-blue-600 bg-blue-50 text-blue-800 dark:border-blue-400 dark:bg-blue-950 dark:text-blue-200' => $code === $locale,
                                'border-zinc-200 text-zinc-600 hover:bg-zinc-100 dark:border-zinc-700 dark:text-zinc-300 dark:hover:bg-zinc-800' => $code !== $locale,
                            ])>
                            {{ strtoupper($locale) }}
                            @if (isset($completed[$locale]))
                                <flux:icon.check class="size-3.5 text-emerald-600 dark:text-emerald-400" />
                            @else
                                <span aria-hidden="true" class="size-2.5 rounded-full border border-zinc-400"></span>
                            @endif
                        </button>
                    @endforeach
                </div>
            </div>

            <div wire:key="editor-{{ $key }}-{{ $code }}" class="space-y-3">
                @if ($code !== 'en')
                    <div class="rounded-lg bg-zinc-50 p-3 dark:bg-zinc-800">
                        <flux:heading size="sm">Inglés · Texto de referencia</flux:heading>
                        <p class="mt-1 text-sm whitespace-pre-wrap text-zinc-600 dark:text-zinc-300">{{ $saved[$key]['messages']['en'] }}</p>
                    </div>
                @endif
                <flux:textarea wire:model="rules.{{ $key }}.messages.{{ $code }}" rows="4" maxlength="4096"
                    :label="$code === 'en' ? 'Inglés · Obligatorio' : $languages[$code]->label()"
                    placeholder="Escribe el mensaje que recibirá el contacto" />
                <div class="flex flex-wrap items-center gap-2">
                    @if ($code !== 'en' && isset($completed[$code]))
                        <flux:button type="button" variant="ghost" size="sm" wire:click="deleteTranslation('{{ $key }}')"
                            wire:confirm="¿Eliminar esta traducción? Se utilizará el mensaje en inglés.">Eliminar traducción</flux:button>
                    @endif
                    @if (session("saved_$key"))
                        <span role="status" class="text-sm text-emerald-700 dark:text-emerald-400">{{ session("saved_$key") }}</span>
                    @endif
                    <flux:button type="submit" variant="primary" class="ms-auto">Guardar cambios</flux:button>
                </div>
            </div>
        </form>
    @endforeach
</div>
