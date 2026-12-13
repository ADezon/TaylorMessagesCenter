<header class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
    <div>
        <div class="flex flex-wrap items-center gap-2">
            <h1 class="text-2xl font-semibold tracking-tight text-zinc-950 sm:text-3xl dark:text-white">Dashboard</h1>
            @if ($health['failed'] > 0)
                <span class="rounded-full bg-rose-500/10 px-2 py-1 text-[11px] font-medium text-rose-700 dark:text-rose-300">Fallos WABA</span>
            @elseif ($health['lastProcessed'])
                <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-500/10 px-2 py-1 text-[11px] font-medium text-emerald-700 dark:text-emerald-300">
                    <span class="size-1.5 rounded-full bg-emerald-500"></span> Actividad WABA reciente
                </span>
            @endif
        </div>
        <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">Resumen del centro de atención WhatsApp</p>
    </div>
    <div role="group" aria-label="Período de análisis" class="inline-flex self-start rounded-xl border border-zinc-200 bg-white p-1 dark:border-zinc-800 dark:bg-[#17181e]">
        @foreach ([7, 30, 90] as $days)
            <button type="button" wire:click="setRange({{ $days }})" aria-pressed="{{ $range === $days ? 'true' : 'false' }}"
                class="rounded-lg px-3 py-1.5 text-xs font-medium focus-visible:outline-2 focus-visible:outline-blue-400 {{ $range === $days
                    ? 'bg-zinc-900 text-white dark:bg-zinc-700'
                    : 'text-zinc-600 hover:bg-zinc-100 dark:text-zinc-400 dark:hover:bg-zinc-800' }}">
                {{ $days }} días
            </button>
        @endforeach
    </div>
</header>

<div class="grid gap-4">
    <x-dashboard.queue :$queue :$history :$pendingWait analytic />

    <div class="grid gap-4 xl:grid-cols-12">
        <x-dashboard.panel class="xl:col-span-8">
            <h2 class="text-base font-semibold text-zinc-900 dark:text-white">Volumen de mensajes</h2>
            <p class="mt-1 text-xs text-zinc-600 dark:text-zinc-400">Entrantes de clientes y salientes de operadores · {{ $range }} días</p>
            <x-dashboard.chart :rows="$volume" first="Entrantes" second="Salientes" line />
        </x-dashboard.panel>

        <x-dashboard.panel class="xl:col-span-4">
            <h2 class="text-base font-semibold text-zinc-900 dark:text-white">Mensajes por idioma</h2>
            <p class="mt-1 text-xs text-zinc-600 dark:text-zinc-400">Según el idioma de la conversación, incluido el detectado automáticamente</p>
            @if ($languages === [])
                <p class="mt-6 text-sm text-zinc-600 dark:text-zinc-400">Sin mensajes en este período.</p>
            @else
                @php
                    $colors = ['#3b82f6', '#10b981', '#f59e0b', '#a855f7', '#fb7185', '#06b6d4', '#818cf8', '#71717a'];
                    $total = array_sum(array_column($languages, 'total'));
                    $offset = 0;
                    $segments = [];
                    foreach ($languages as $index => $languageRow) {
                        $next = $offset + 100 * $languageRow['total'] / $total;
                        $segments[] = "{$colors[$index]} {$offset}% {$next}%";
                        $offset = $next;
                    }
                @endphp
                <div class="mt-4 flex flex-wrap items-center justify-center gap-4">
                    <div class="relative grid size-32 shrink-0 place-items-center rounded-full" aria-hidden="true"
                        style="background: conic-gradient({{ implode(', ', $segments) }})">
                        <div class="grid size-24 place-items-center rounded-full bg-white text-center dark:bg-[#17181e]">
                            <div>
                                <div class="text-lg font-semibold tabular-nums text-zinc-950 dark:text-white">{{ $total }}</div>
                                <div class="text-[11px] text-zinc-600 dark:text-zinc-400">mensajes</div>
                            </div>
                        </div>
                    </div>
                    <ul class="grid min-w-32 grow gap-2 text-xs">
                        @foreach ($languages as $index => $languageRow)
                            <li class="flex items-center justify-between gap-2">
                                <span class="flex items-center gap-1.5 text-zinc-700 dark:text-zinc-300">
                                    <span class="size-2 shrink-0 rounded-full" style="background-color: {{ $colors[$index] }}"></span>
                                    {{ $languageRow['label'] }}
                                </span>
                                <span class="shrink-0 tabular-nums text-zinc-700 dark:text-zinc-200">
                                    {{ number_format(100 * $languageRow['total'] / $total, 0) }}% · {{ $languageRow['total'] }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </x-dashboard.panel>
    </div>

    <div class="grid gap-4 lg:grid-cols-2 2xl:grid-cols-3">
        <x-dashboard.team :$team :$manualLabels analytic />

        <x-dashboard.panel>
            <h2 class="text-sm font-semibold text-zinc-900 dark:text-white">Top categorías</h2>
            <p class="mt-1 text-xs text-zinc-600 dark:text-zinc-400">Etiquetas de conversaciones con actividad en el período</p>
            <ul class="mt-3 grid gap-3">
                @forelse ($categories as $category)
                    @php
                        $percentage = $categoryTotal > 0 ? round(100 * $category['total'] / $categoryTotal) : 0;
                    @endphp
                    <li>
                        <div class="mb-1 flex justify-between gap-3 text-xs">
                            <x-tag-badge :name="$category['label']" :color="$category['color']" />
                            <span class="shrink-0 tabular-nums text-zinc-600 dark:text-zinc-400">{{ $percentage }}% · {{ $category['total'] }}</span>
                        </div>
                        <div class="h-1.5 rounded-full bg-zinc-100 dark:bg-zinc-800" aria-hidden="true">
                            <div class="h-full rounded-full bg-indigo-500" style="width: {{ $percentage }}%"></div>
                        </div>
                    </li>
                @empty
                    <li class="text-sm text-zinc-600 dark:text-zinc-400">Sin conversaciones etiquetadas en este período.</li>
                @endforelse
            </ul>
        </x-dashboard.panel>

        <x-dashboard.whatsapp-health :$health analytic />
    </div>
</div>
