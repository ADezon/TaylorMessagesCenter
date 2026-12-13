@props(['health', 'analytic' => false])

<x-dashboard.panel>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-sm font-semibold text-zinc-900 dark:text-white">Salud WABA</h2>
        @if ($health['failed'] > 0)
            <span class="rounded-full bg-rose-500/10 px-2 py-1 text-xs font-medium text-rose-700 dark:text-rose-300">
                {{ $health['failed'] }} {{ $health['failed'] === 1 ? 'fallo' : 'fallos' }} en 24 h
            </span>
        @endif
    </div>
    <p class="mt-2 text-xs text-zinc-600 dark:text-zinc-400">
        @if ($health['lastReceived'])
            Último webhook {{ $health['lastReceived']->locale('es')->diffForHumans() }}.
        @else
            Sin webhooks recibidos en las últimas 24 h.
        @endif
        @if ($health['pending'] > 0)
            {{ $health['pending'] }} {{ $health['pending'] === 1 ? 'pendiente' : 'pendientes' }} de procesar.
        @endif
    </p>
    <h3 class="mt-4 text-xs font-semibold text-zinc-700 dark:text-zinc-300">Ventana de 24 h · {{ $health['expiringCount'] }} por caducar</h3>
    <ul class="mt-1 divide-y divide-zinc-100 dark:divide-zinc-800">
        @forelse ($health['windows'] as $window)
            <li class="py-2" wire:key="waba-window-{{ $window['conversation']->id }}">
                <a class="flex items-center justify-between gap-2 text-sm text-blue-700 hover:underline dark:text-blue-300"
                    href="{{ route('conversations.show', $window['conversation']) }}" wire:navigate>
                    <span class="truncate">{{ $window['conversation']->contact?->display_name ?: $window['conversation']->contact?->phone_number }}</span>
                    <span class="shrink-0 text-xs tabular-nums text-amber-700 dark:text-amber-300">
                        {{ $window['estimated'] ? '≈ ' : '' }}{{ $window['expires']->locale('es')->diffForHumans(now(), ['parts' => 2, 'short' => true, 'syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE]) }}
                    </span>
                </a>
            </li>
        @empty
            <li class="py-2 text-xs text-zinc-600 dark:text-zinc-400">Ninguna ventana caduca en las próximas 4 h.</li>
        @endforelse
    </ul>
    @if ($analytic)
        @php
            $checkedAt = $health['meta']['checked_at'] ?? null;
        @endphp
        <dl class="mt-3 grid grid-cols-2 gap-2 border-t border-zinc-200 pt-3 text-xs dark:border-zinc-800">
            @foreach (['quality' => 'Calidad del número', 'limit' => 'Límite de mensajería'] as $field => $label)
                @php
                    $status = $health['meta'][$field.'_status'] ?? null;
                    $value = match (true) {
                        ! $health['metaConfigured'] => 'Configuración incompleta',
                        isset($health['meta'][$field]) => $health['meta'][$field],
                        $checkedAt === null => 'Pendiente de consulta',
                        $status === null => 'Error de conexión',
                        $status < 200 || $status >= 300 => "Error HTTP {$status}",
                        default => 'Sin dato de Meta',
                    };
                @endphp
                <div>
                    <dt class="text-zinc-600 dark:text-zinc-400">{{ $label }}</dt>
                    <dd class="mt-0.5 font-medium text-zinc-900 dark:text-zinc-100">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
        @if ($checkedAt !== null && $health['metaConfigured'])
            <p class="mt-2 text-xs text-zinc-600 dark:text-zinc-400">
                Última consulta <time datetime="{{ $checkedAt }}">{{ \Illuminate\Support\Facades\Date::parse($checkedAt)->format('d/m/Y H:i') }}</time>
            </p>
        @endif
        @if (auth()->user()?->isAdmin())
            <div class="mt-3 flex flex-wrap items-center gap-2">
                @if ($health['metaConfigured'])
                    <form method="POST" action="{{ route('dashboard.whatsapp-health.refresh') }}">
                        @csrf
                        <flux:button type="submit" size="sm" icon="arrow-path">Consultar Meta</flux:button>
                    </form>
                @endif
                <flux:button :href="route('logs.index', ['source' => 'meta'])" variant="ghost" size="sm" wire:navigate>Ver logs</flux:button>
            </div>
            @if (session()->has('whatsapp_health_retry_after'))
                <p class="mt-2 text-xs text-amber-700 dark:text-amber-300" role="status">
                    Espera {{ session('whatsapp_health_retry_after') }} s antes de volver a consultar Meta.
                </p>
            @endif
        @endif
    @endif
</x-dashboard.panel>
