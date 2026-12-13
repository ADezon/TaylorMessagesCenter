<div>
    <flux:heading size="lg" class="mb-4">{{ __('Horario comercial') }}</flux:heading>

    @if (session('status'))
        <flux:badge color="emerald" class="mb-4">{{ session('status') }}</flux:badge>
    @endif

    <form wire:submit="save" class="max-w-lg space-y-3">
        @foreach ($hours as $index => $hour)
            <div class="flex items-center gap-3 p-3 rounded-lg bg-zinc-50 dark:bg-zinc-800/50">
                <span class="w-24 text-sm font-medium text-zinc-700 dark:text-zinc-300">
                    {{ $weekdayNames[$hour['weekday']] }}
                </span>
                <flux:checkbox wire:model="hours.{{ $index }}.is_open" label="{{ __('Abierto') }}" />
                <input
                    type="time"
                    wire:model="hours.{{ $index }}.opens_at"
                    class="w-28 px-2 py-1.5 text-sm border border-zinc-300 dark:border-zinc-600 rounded-md bg-white dark:bg-zinc-700 text-zinc-800 dark:text-zinc-100 disabled:opacity-40"
                    @disabled(!$hour['is_open'])
                >
                <span class="text-xs text-zinc-400">a</span>
                <input
                    type="time"
                    wire:model="hours.{{ $index }}.closes_at"
                    class="w-28 px-2 py-1.5 text-sm border border-zinc-300 dark:border-zinc-600 rounded-md bg-white dark:bg-zinc-700 text-zinc-800 dark:text-zinc-100 disabled:opacity-40"
                    @disabled(!$hour['is_open'])
                >
            </div>
        @endforeach

        <flux:button type="submit" variant="primary">{{ __('Guardar horarios') }}</flux:button>
    </form>
</div>
