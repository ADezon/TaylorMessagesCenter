@props(['queue', 'history' => [], 'analytic' => false, 'pendingWait' => null])

@php
    $cards = [
        'pending' => ['Pendientes', 'text-amber-700 dark:text-amber-300', 'border-amber-200 dark:border-amber-700/40 dark:from-amber-400/10', 'bg-amber-500'],
        'mine' => ['Mis chats', 'text-blue-700 dark:text-blue-300', 'border-blue-200 dark:border-blue-700/40 dark:from-blue-400/10', 'bg-blue-500'],
        'active' => [$analytic ? 'Activas' : 'Activas hoy', 'text-emerald-700 dark:text-emerald-300', 'border-emerald-200 dark:border-emerald-700/40 dark:from-emerald-400/10', 'bg-emerald-500'],
        'out_of_hours' => ['Fuera de horario', 'text-violet-700 dark:text-violet-300', 'border-violet-200 dark:border-violet-700/40 dark:from-violet-400/10', 'bg-violet-500'],
    ];

    $subtitles = [
        'pending' => $pendingWait === null ? 'En cola sin asignar' : 'Espera media desde apertura: '.\Carbon\CarbonInterval::seconds($pendingWait)->cascade()->locale('es')->forHumans(['short' => true, 'parts' => 2]),
        'mine' => 'Conversaciones que tienes asignadas',
        'active' => 'Conversaciones abiertas y asignadas',
        'out_of_hours' => 'En cola fuera del horario de atención',
    ];

    $comparisonDate = now(\App\Models\Setting::businessTimezone())->subWeek()->toDateString();
    $previous = collect($history)->firstWhere('date', $comparisonDate);
@endphp

<div class="grid grid-cols-2 gap-3 {{ $analytic ? 'xl:grid-cols-4' : '2xl:grid-cols-4' }}">
    @foreach ($cards as $key => [$label, $textColor, $borderColor, $barColor])
        <div class="min-w-0 rounded-2xl border bg-white bg-linear-to-br from-white to-transparent p-3 sm:p-4 dark:bg-[#17181e] {{ $borderColor }}">
            <div class="flex flex-wrap items-start justify-between gap-1">
                <p class="text-xs font-semibold {{ $textColor }}">{{ $label }}</p>
                @if ($previous !== null)
                    @php
                        $difference = $queue[$key] - $previous[$key];
                    @endphp
                    <span class="rounded-md bg-zinc-200/70 px-1.5 py-0.5 text-[11px] text-zinc-700 dark:bg-black/20 dark:text-zinc-300" title="Cambio en número de chats respecto a hace 7 días">
                        {{ sprintf('%+d', $difference) }} / 7 d
                    </span>
                @endif
            </div>
            <p class="mt-1 text-2xl font-semibold tabular-nums text-zinc-950 sm:text-3xl dark:text-white">{{ $queue[$key] }}</p>
            @if ($analytic)
                <p class="mt-1 text-xs text-zinc-600 dark:text-zinc-400">{{ $subtitles[$key] }}</p>
                @if (count($history) > 0)
                    @php
                        $samples = [...array_column($history, $key), $queue[$key]];
                        $max = max(1, max($samples));
                    @endphp
                    <div class="mt-3 flex h-7 items-end gap-0.5" aria-label="Capturas de cola" role="img">
                        @foreach ($samples as $index => $sample)
                            <span class="flex-1 rounded-t-sm {{ $barColor }} {{ $index === count($history) ? '' : 'opacity-45' }}"
                                style="height: {{ max(2, 100 * $sample / $max) }}%"
                                title="{{ $history[$index]['date'] ?? 'Ahora' }} · {{ $sample }}"></span>
                        @endforeach
                    </div>
                @else
                    <p class="mt-3 text-[11px] text-zinc-500 dark:text-zinc-400">Histórico aún sin capturas</p>
                @endif
            @endif
        </div>
    @endforeach
</div>
