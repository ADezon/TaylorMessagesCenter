<x-layouts::app title="Logs">
    <div class="mx-auto max-w-6xl space-y-5">
        <header class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <flux:heading size="xl" level="1">Logs</flux:heading>
                <flux:text class="mt-1">Peticiones registradas de WhatsApp.</flux:text>
            </div>

            <flux:modal.trigger name="delete-logs">
                <flux:button type="button" size="sm" variant="ghost">Borrar logs</flux:button>
            </flux:modal.trigger>

            <flux:modal name="delete-logs" focusable class="max-w-lg">
                <form method="POST" action="{{ route('logs.destroy') }}" class="space-y-5">
                    @csrf
                    @method('DELETE')
                    <div>
                        <flux:heading size="lg">¿Borrar los logs de WhatsApp?</flux:heading>
                        <flux:text class="mt-2">
                            Se eliminarán definitivamente todas las peticiones a Meta y todos los webhooks procesados, de cualquier página y filtro.
                            Los webhooks pendientes y fallidos se conservarán para su procesamiento o reintento.
                        </flux:text>
                    </div>
                    <div class="flex flex-wrap justify-end gap-2">
                        <flux:modal.close>
                            <flux:button type="button" variant="ghost">Cancelar</flux:button>
                        </flux:modal.close>
                        <flux:button type="submit" variant="danger">Confirmar borrado</flux:button>
                    </div>
                </form>
            </flux:modal>
        </header>

        @session('logs_deleted')
            <p class="text-sm text-zinc-700 dark:text-zinc-300" role="status">
                {{ $value }} {{ $value === 1 ? 'registro borrado' : 'registros borrados' }}.
            </p>
        @endsession

        <x-dashboard.panel x-data="{
            request: null,
            payload: null,
            failed: false,
            async loadPayload(url) {
                this.request?.abort();
                const request = new AbortController();
                this.request = request;
                this.payload = null;
                this.failed = false;

                try {
                    const response = await fetch(url, { signal: request.signal, redirect: 'error' });
                    if (!response.ok) throw new Error();

                    const payload = await response.text();
                    if (!request.signal.aborted) this.payload = payload;
                } catch {
                    if (!request.signal.aborted) this.failed = true;
                }
            },
        }">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <nav aria-label="Origen de las peticiones" class="flex flex-wrap gap-2">
                    @foreach (['webhooks' => 'Webhooks recibidos', 'meta' => 'Peticiones a Meta'] as $key => $label)
                        <flux:button :href="route('logs.index', ['source' => $key, 'errors' => $errorsOnly ? 1 : null, 'per_page' => $perPage])"
                            :variant="$source === $key ? 'filled' : 'ghost'" :aria-current="$source === $key ? 'page' : null"
                            size="sm" wire:navigate>{{ $label }}</flux:button>
                    @endforeach
                </nav>
                <div class="flex flex-wrap items-center gap-3">
                    <flux:button :href="route('logs.index', ['source' => $source, 'errors' => $errorsOnly ? null : 1, 'per_page' => $perPage])"
                        :variant="$errorsOnly ? 'filled' : 'ghost'" icon="funnel" size="sm" wire:navigate>
                        {{ $errorsOnly ? 'Ver todas' : 'Solo errores' }}
                    </flux:button>
                    <form method="GET" action="{{ route('logs.index') }}" class="flex flex-wrap items-center gap-2">
                        <input type="hidden" name="source" value="{{ $source }}">
                        @if ($errorsOnly)
                            <input type="hidden" name="errors" value="1">
                        @endif
                        <label for="logs-per-page" class="text-sm text-zinc-600 dark:text-zinc-400">Registros por página</label>
                        <flux:select id="logs-per-page" name="per_page" size="sm" class="w-24">
                            @foreach ($pageSizes as $size)
                                <flux:select.option :value="$size" :selected="$size === $perPage">{{ $size }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:button type="submit" size="sm">Aplicar</flux:button>
                    </form>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-zinc-200 text-xs text-zinc-600 dark:border-zinc-700 dark:text-zinc-400">
                        <tr>
                            <th scope="col" class="px-3 py-2">Fecha</th>
                            <th scope="col" class="px-3 py-2">{{ $source === 'meta' ? 'Operación' : 'Evento' }}</th>
                            <th scope="col" class="px-3 py-2">Estado</th>
                            <th scope="col" class="px-3 py-2">{{ $source === 'meta' ? 'Diagnóstico de Meta' : 'Hora de procesamiento' }}</th>
                            @if ($source === 'webhooks')
                                <th scope="col" class="px-3 py-2">Payload</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @forelse ($logs as $log)
                            @php($receivedAt = \Illuminate\Support\Facades\Date::parse($log->created_at))
                            <tr>
                                <td class="whitespace-nowrap px-3 py-3 tabular-nums">
                                    <time datetime="{{ $receivedAt->toIso8601String() }}">{{ $receivedAt->format('d/m/Y H:i:s') }}</time>
                                    <span class="block text-xs text-zinc-500 dark:text-zinc-400">#{{ $log->id }}</span>
                                </td>
                                @if ($source === 'meta')
                                    <td class="px-3 py-3">
                                        {{ match ($log->operation) {
                                            'quality_rating' => 'Calidad del número',
                                            'whatsapp_business_manager_messaging_limit' => 'Límite de mensajería',
                                            'send_message' => 'Envío de mensaje',
                                            'send_template' => 'Envío de plantilla',
                                            'media_metadata' => 'Consulta de adjunto',
                                            'media_download' => 'Descarga de adjunto',
                                            default => $log->operation,
                                        } }}
                                        <span class="block text-xs text-zinc-500 dark:text-zinc-400">{{ $log->method }}</span>
                                    </td>
                                    <td class="px-3 py-3">
                                        @if ($log->http_status === null)
                                            <flux:badge size="sm" color="red">Error de conexión</flux:badge>
                                        @else
                                            <flux:badge size="sm" :color="$log->http_status >= 200 && $log->http_status < 300 ? 'green' : 'red'">
                                                HTTP {{ $log->http_status }}
                                            </flux:badge>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3 text-xs text-zinc-600 dark:text-zinc-400">
                                        @if ($log->meta_code !== null)
                                            Código {{ $log->meta_code }}{{ $log->meta_subcode !== null ? ' · Subcódigo '.$log->meta_subcode : '' }}
                                        @endif
                                        @if ($log->meta_trace_id !== null)
                                            <span class="block">Traza {{ $log->meta_trace_id }}</span>
                                        @endif
                                        @if ($log->meta_code === null && $log->meta_trace_id === null)
                                            —
                                        @endif
                                    </td>
                                @else
                                    <td class="px-3 py-3">
                                        {{ match ($log->event_type) {
                                            'message' => 'Mensaje',
                                            'status' => 'Estado de envío',
                                            default => $log->event_type ?? 'Sin tipo',
                                        } }}
                                    </td>
                                    <td class="px-3 py-3">
                                        @if ($log->isProcessed())
                                            <flux:badge size="sm" color="green">Procesado</flux:badge>
                                        @elseif ($log->isFailed())
                                            <flux:badge size="sm" color="red">Fallido</flux:badge>
                                        @else
                                            <flux:badge size="sm" color="amber">Pendiente</flux:badge>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-3 text-xs tabular-nums text-zinc-600 dark:text-zinc-400">
                                        {{ ($log->processed_at ?? $log->failed_at)?->format('d/m/Y H:i:s') ?? '—' }}
                                    </td>
                                    <td class="whitespace-nowrap px-3 py-3">
                                        <flux:modal.trigger name="webhook-payload">
                                            <flux:button type="button" size="sm" variant="ghost" aria-haspopup="dialog"
                                                data-payload-url="{{ route('logs.webhooks.payload', $log, absolute: false) }}"
                                                x-on:click="loadPayload($el.dataset.payloadUrl)">
                                                Ver payload
                                            </flux:button>
                                        </flux:modal.trigger>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $source === 'webhooks' ? 5 : 4 }}" class="px-3 py-8 text-center text-zinc-600 dark:text-zinc-400">
                                    {{ $errorsOnly ? 'No hay errores registrados.' : 'No hay peticiones registradas.' }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{ $logs->onEachSide(1)->links('pages.logs-pagination') }}

            @if ($source === 'webhooks' && $logs->isNotEmpty())
                <flux:modal name="webhook-payload" scroll="body" focusable class="w-full max-w-3xl"
                    x-on:close="request?.abort(); payload = null">
                    <div class="space-y-4">
                        <flux:heading level="2" size="lg">Payload del webhook</flux:heading>
                        <flux:text x-show="payload === null && !failed" role="status">Cargando payload…</flux:text>
                        <flux:text x-show="failed" role="alert">No se pudo cargar el payload.</flux:text>
                        <pre x-show="payload !== null" x-text="payload || 'El payload está vacío.'" tabindex="0"
                            class="overflow-auto rounded-lg bg-zinc-50 p-4 text-xs text-zinc-900 dark:bg-zinc-950 dark:text-zinc-100"></pre>
                    </div>
                </flux:modal>
            @endif
        </x-dashboard.panel>
    </div>
</x-layouts::app>
