@props(['rows', 'first', 'second', 'line' => false])

@php
    $hasSecond = collect($rows)->contains(fn (array $row) => $row['second'] !== null);
    $firstTotal = array_sum(array_column($rows, 'first'));
    $secondTotal = array_sum(array_column($rows, 'second'));
    $ceiling = max(1, max(array_column($rows, 'first')), max(array_column($rows, 'second')));
@endphp

<div class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-zinc-700 dark:text-zinc-300">
    <span class="flex items-center gap-1.5"><span class="size-2 rounded-full bg-blue-500"></span>{{ $first }} ({{ $firstTotal }})</span>
    @if ($hasSecond)
        <span class="flex items-center gap-1.5">
            <span class="size-2 rounded-full {{ $line ? 'bg-emerald-500' : 'bg-zinc-500' }}"></span>{{ $second }} ({{ number_format($secondTotal, $line ? 0 : 1, ',', '.') }})
        </span>
    @else
        <span class="text-zinc-600 dark:text-zinc-400">Sin otros operadores para comparar</span>
    @endif
</div>

@if ($firstTotal === 0 && $secondTotal == 0)
    <p class="grid h-40 place-items-center text-center text-sm text-zinc-600 dark:text-zinc-400">Sin actividad en este período.</p>
@elseif ($line)
    <canvas class="mt-3 block h-44 w-full text-zinc-500 sm:h-52 dark:text-zinc-400"
        data-dashboard-line="{{ json_encode($rows, JSON_THROW_ON_ERROR) }}" aria-hidden="true"></canvas>
@else
    <div class="mt-4 flex gap-1.5 sm:gap-3" aria-hidden="true">
        @foreach ($rows as $row)
            <div class="min-w-0 flex-1">
                <div class="flex h-36 items-end justify-center gap-1 border-b border-zinc-200 dark:border-zinc-700">
                    <span class="w-2/5 rounded-t bg-blue-500" style="height: {{ 100 * $row['first'] / $ceiling }}%"
                        title="{{ $first }} · {{ $row['first'] }}"></span>
                    @if ($hasSecond)
                        <span class="w-2/5 rounded-t bg-zinc-500" style="height: {{ 100 * $row['second'] / $ceiling }}%"
                            title="{{ $second }} · {{ $row['second'] }}"></span>
                    @endif
                </div>
                <p class="mt-1 text-center text-[10px] tabular-nums text-zinc-600 sm:text-xs dark:text-zinc-400">{{ $row['label'] }}</p>
            </div>
        @endforeach
    </div>
@endif

@if ($firstTotal > 0 || $secondTotal > 0)
    <details class="mt-3 text-xs text-zinc-600 dark:text-zinc-400">
        <summary class="w-fit cursor-pointer hover:text-blue-600 dark:hover:text-blue-300">Ver datos</summary>
        <table class="mt-1 w-full text-start tabular-nums">
            <thead>
                <tr>
                    <th scope="col" class="py-1 text-start">Fecha</th>
                    <th scope="col" class="py-1 text-end">{{ $first }}</th>
                    @if ($hasSecond)
                        <th scope="col" class="py-1 text-end">{{ $second }}</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr class="border-t border-zinc-100 dark:border-zinc-800">
                        <th scope="row" class="py-1 text-start font-normal">{{ $row['label'] }}</th>
                        <td class="py-1 text-end">{{ $row['first'] }}</td>
                        @if ($hasSecond)
                            <td class="py-1 text-end">{{ $row['second'] }}</td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    </details>
@endif
