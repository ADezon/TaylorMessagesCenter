@props(['team', 'manualLabels', 'analytic' => false])

<x-dashboard.panel>
    <div class="mb-3 flex items-center justify-between gap-2">
        <h2 class="text-sm font-semibold text-zinc-900 dark:text-white">{{ $analytic ? 'Presencia del equipo' : 'Equipo conectado' }}</h2>
        @if ($analytic)
            <span class="rounded-full bg-emerald-500/10 px-2 py-1 text-xs font-medium text-emerald-700 dark:text-emerald-300">
                {{ $team->where('presence.active', true)->count() }} con foco
            </span>
        @endif
    </div>
    <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
        @forelse ($team as $member)
            <li class="flex items-center gap-3 py-2.5" wire:key="team-{{ $member['id'] }}">
                <span class="grid size-8 shrink-0 place-items-center rounded-full bg-blue-500/10 text-xs font-semibold text-blue-700 dark:text-blue-300">{{ $member['initials'] }}</span>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $member['name'] }}</p>
                    <p class="text-xs text-zinc-600 dark:text-zinc-400">
                        @if ($member['presence']['connected'])
                            Conectado · {{ $member['presence']['active'] ? 'Activo' : 'Ausente' }}
                        @else
                            Desconectado
                        @endif
                        · {{ $member['chats'] }} {{ $member['chats'] === 1 ? 'chat' : 'chats' }}
                    </p>
                    <p class="text-xs text-zinc-600 dark:text-zinc-400">Manual · {{ $manualLabels[$member['manual']?->value ?? ''] ?? 'Sin definir' }}</p>
                </div>
                @if ($member['response'] !== null)
                    <span title="Tiempo medio de primera respuesta en sus chats" class="shrink-0 rounded-md bg-zinc-100 px-2 py-1 text-xs text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">
                        {{ \Carbon\CarbonInterval::seconds($member['response'])->cascade()->locale('es')->forHumans(['short' => true, 'parts' => 2]) }}
                    </span>
                @endif
            </li>
        @empty
            <li class="py-2 text-sm text-zinc-600 dark:text-zinc-400">No hay otros agentes conectados.</li>
        @endforelse
    </ul>
</x-dashboard.panel>
