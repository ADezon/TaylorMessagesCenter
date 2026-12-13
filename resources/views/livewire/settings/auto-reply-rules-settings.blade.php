<div>
    <flux:heading size="lg" class="mb-4">{{ __('Reglas de auto-respuesta') }}</flux:heading>

    @if (session('status'))
        <flux:badge color="emerald" class="mb-4">{{ session('status') }}</flux:badge>
    @endif

    <form wire:submit="save" class="max-w-xl space-y-5">
        @foreach ($rules as $index => $rule)
            <div class="p-4 rounded-lg bg-zinc-50 dark:bg-zinc-800/50 space-y-3">
                <div class="flex items-center justify-between">
                    <span class="text-sm font-medium text-zinc-700 dark:text-zinc-300">
                        {{ $rule['key'] === 'out_of_hours' ? __('Fuera de horario') : __('Operadores ocupados') }}
                    </span>
                    <flux:checkbox wire:model="rules.{{ $index }}.enabled" label="{{ __('Activado') }}" />
                </div>
                <textarea
                    wire:model="rules.{{ $index }}.message_body"
                    rows="3"
                    class="w-full px-3 py-2 text-sm border border-zinc-300 dark:border-zinc-600 rounded-md bg-white dark:bg-zinc-700 text-zinc-800 dark:text-zinc-100 placeholder-zinc-400"
                ></textarea>
                @if ($rule['key'] === 'operators_busy')
                    <div class="flex items-center gap-2">
                        <label class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Delay (segundos):') }}</label>
                        <input
                            type="number"
                            wire:model="rules.{{ $index }}.delay_seconds"
                            class="w-24 px-2 py-1.5 text-sm border border-zinc-300 dark:border-zinc-600 rounded-md bg-white dark:bg-zinc-700 text-zinc-800 dark:text-zinc-100"
                        >
                    </div>
                @endif
            </div>
        @endforeach

        <flux:button type="submit" variant="primary">{{ __('Guardar cambios') }}</flux:button>
    </form>
</div>
