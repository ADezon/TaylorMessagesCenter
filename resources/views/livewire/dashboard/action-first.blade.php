<header class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div>
        <h1 class="text-2xl font-semibold tracking-tight text-zinc-950 sm:text-3xl dark:text-white">Hola, {{ $name }}</h1>
        @if ($unansweredCount > 0)
            <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">
                Tienes <strong class="font-semibold text-amber-700 dark:text-amber-300">{{ $unansweredCount }} {{ $unansweredCount === 1 ? 'chat pendiente' : 'chats pendientes' }}</strong> de respuesta.
            </p>
        @else
            <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">Tus chats asignados están al día.</p>
        @endif
    </div>
    <a class="inline-flex w-fit items-center gap-2 rounded-xl bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800 dark:bg-emerald-600 dark:hover:bg-emerald-700"
        href="{{ route('conversations.index') }}" wire:navigate>
        Ir a Bandeja Completa <span aria-hidden="true">→</span>
    </a>
</header>

<x-dashboard.queue :$queue />

<div class="mt-4 grid items-start gap-4 xl:grid-cols-12">
    <div class="order-2 grid min-w-0 gap-4 xl:order-1 xl:col-span-8">
        <x-dashboard.panel>
            <h2 class="text-base font-semibold text-zinc-900 dark:text-white">Tu actividad vs. media del equipo</h2>
            <p class="mt-1 text-xs text-zinc-600 dark:text-zinc-400">Mensajes enviados en los últimos 7 días</p>
            <x-dashboard.chart :rows="$activity" first="Tú" second="Media del equipo" />
        </x-dashboard.panel>

        <x-dashboard.panel>
            <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-base font-semibold text-zinc-900 dark:text-white">Actividad reciente de WhatsApp</h2>
                <select wire:model.live="language" aria-label="Filtrar por idioma"
                    class="rounded-lg border border-zinc-300 bg-white px-2 py-1.5 text-xs text-zinc-800 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200">
                    <option value="all">Todos los idiomas</option>
                    @foreach ($languageOptions as $option)
                        <option value="{{ $option->value }}">{{ $option->label() }}</option>
                    @endforeach
                    <option value="unclassified">Sin clasificar</option>
                </select>
            </div>
            <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @forelse ($recent as $message)
                    <li class="flex items-start gap-3 py-3" wire:key="recent-message-{{ $message->id }}">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <p class="text-sm font-semibold text-zinc-950 dark:text-zinc-100">{{ $message->conversation->contact?->display_name ?: $message->conversation->contact?->phone_number }}</p>
                                @if ($language = $message->conversation->language())
                                    <span class="rounded-md bg-blue-500/10 px-1.5 py-0.5 text-[11px] text-blue-700 dark:text-blue-300">
                                        {{ $language->label() }}
                                    </span>
                                @endif
                                @foreach ($message->conversation->tags->take(2) as $tag)
                                    <x-tag-badge :name="$tag->name" :color="$tag->color" wire:key="recent-message-{{ $message->id }}-tag-{{ $tag->id }}" />
                                @endforeach
                            </div>
                            <p class="mt-1 truncate text-sm text-zinc-700 dark:text-zinc-300">{{ $message->body ?: ($message->type->value === 'text' ? 'Mensaje' : 'Mensaje multimedia') }}</p>
                            <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">{{ ($message->received_at ?? $message->created_at)->locale('es')->diffForHumans() }}</p>
                        </div>
                        <a class="shrink-0 rounded-lg bg-blue-500/10 px-2.5 py-1.5 text-xs font-semibold text-blue-700 hover:bg-blue-500/20 dark:text-blue-300"
                            href="{{ route('conversations.show', $message->conversation) }}" wire:navigate>Abrir</a>
                    </li>
                @empty
                    <li class="py-3 text-sm text-zinc-600 dark:text-zinc-400">Sin mensajes recientes para este filtro.</li>
                @endforelse
            </ul>
        </x-dashboard.panel>
    </div>

    <aside class="order-1 grid min-w-0 gap-4 xl:order-2 xl:col-span-4">
        <x-dashboard.panel>
            <h2 class="text-sm font-semibold text-zinc-900 dark:text-white">Tu estado manual</h2>
            <div class="mt-3 grid grid-cols-3 gap-1.5" role="group" aria-label="Cambiar estado manual">
                @foreach ($manualLabels as $key => $label)
                    @php
                        $color = match ($key) {
                            'available' => 'border-emerald-500/40 bg-emerald-500/15 text-emerald-700 dark:text-emerald-300',
                            'busy' => 'border-amber-500/40 bg-amber-500/15 text-amber-700 dark:text-amber-300',
                            'away' => 'border-zinc-500/40 bg-zinc-500/15 text-zinc-800 dark:text-zinc-200',
                        };
                    @endphp
                    <button type="button" wire:click="setManualStatus('{{ $key }}')" wire:loading.attr="disabled" wire:target="setManualStatus"
                        aria-pressed="{{ $manual === $key ? 'true' : 'false' }}"
                        class="rounded-lg border px-1 py-2 text-xs font-medium focus-visible:outline-2 focus-visible:outline-blue-400 {{ $manual === $key
                            ? $color
                            : 'border-zinc-200 text-zinc-600 hover:bg-zinc-100 dark:border-zinc-700 dark:text-zinc-400 dark:hover:bg-zinc-800' }}">
                        {{ $label }}
                    </button>
                @endforeach
            </div>
        </x-dashboard.panel>

        <x-dashboard.panel>
            <h2 class="text-sm font-semibold text-zinc-900 dark:text-white">Mis chats pendientes ({{ $unansweredCount }})</h2>
            <ul class="mt-2 divide-y divide-zinc-100 dark:divide-zinc-800">
                @forelse ($unanswered as $conversation)
                    @php
                        $message = $conversation->latestIncomingMessage;
                    @endphp
                    <li class="py-2.5" wire:key="unanswered-{{ $conversation->id }}">
                        <a class="block rounded-sm outline-offset-2 hover:text-blue-700 dark:hover:text-blue-300"
                            href="{{ route('conversations.show', $conversation) }}" wire:navigate>
                            <span class="flex items-baseline justify-between gap-2">
                                <span class="min-w-0 truncate text-sm font-semibold text-zinc-900 dark:text-zinc-200">{{ $conversation->contact?->display_name ?: $conversation->contact?->phone_number }}</span>
                                <span class="shrink-0 text-xs text-zinc-600 dark:text-zinc-400">{{ $message?->created_at?->locale('es')->diffForHumans() }}</span>
                            </span>
                            <span class="block truncate text-xs text-zinc-600 dark:text-zinc-400">{{ $message?->body ?: 'Mensaje entrante' }}</span>
                        </a>
                    </li>
                @empty
                    <li class="py-2 text-sm text-zinc-600 dark:text-zinc-400">No tienes chats pendientes de respuesta.</li>
                @endforelse
            </ul>
        </x-dashboard.panel>

        <x-dashboard.team :$team :$manualLabels />
        <x-dashboard.whatsapp-health :$health />
    </aside>
</div>
