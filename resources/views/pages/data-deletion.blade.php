<x-layouts::app title="Data deletion GDPR">
    <div class="mx-auto max-w-3xl space-y-5">
        <header class="space-y-2">
            <flux:heading size="xl" level="1">Data deletion GDPR</flux:heading>
            <flux:text>
                Gestiona una solicitud de borrado de un contacto de WhatsApp.
                <flux:link :href="route('legal.data-deletion')" target="_blank">Consultar la guía</flux:link>
            </flux:text>
        </header>

        @session('deletion_report')
            <x-dashboard.panel class="space-y-4" role="status">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <flux:heading size="lg" level="2">Informe de la operación</flux:heading>
                    @if ($value['failed'])
                        <flux:badge color="red">Borrado incompleto</flux:badge>
                    @elseif ($value['review'] || $value['files']['shared'])
                        <flux:badge color="amber">Revisión pendiente</flux:badge>
                    @else
                        <flux:badge color="green">Operación completada</flux:badge>
                    @endif
                </div>
                <flux:text>{{ $value['time'] }} · {{ auth()->user()->name }}</flux:text>
                @if ($value['failed'])
                    <p class="text-sm text-red-600 dark:text-red-400">
                        No se pudo completar la operación. Se han revertido los cambios en la base de datos.
                        Los archivos ya eliminados o vaciados no se pueden recuperar.
                        Revisa los errores y vuelve a validar el teléfono para reintentar el borrado.
                    </p>
                @endif
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm dark:text-zinc-200">
                        <thead class="text-zinc-500 dark:text-zinc-400">
                            <tr>
                                <th scope="col" class="py-2">Datos</th>
                                <th scope="col" class="px-2 py-2 text-right">Borrados</th>
                                <th scope="col" class="py-2 text-right">Anonimizados</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                            @foreach ($value['rows'] + ['Archivos' => $value['files']] as $label => $counts)
                                <tr>
                                    <th scope="row" class="py-2 font-medium">{{ $label }}</th>
                                    <td class="px-2 py-2 text-right tabular-nums">{{ $counts['deleted'] }}</td>
                                    <td class="py-2 text-right tabular-nums">{{ $counts['anonymized'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <flux:text>
                    Archivos ya ausentes ({{ $value['files']['missing'] }}),
                    compartidos que se conservan ({{ $value['files']['shared'] }})
                    y con errores ({{ $value['files']['failed'] }}).
                </flux:text>
                @if ($value['review'])
                    <flux:text>
                        Webhooks con posibles menciones sin atribución ({{ count($value['review']) }}).
                        Un administrador debe revisar en Logs los registros #{{ implode(', #', $value['review']) }}.
                    </flux:text>
                @endif
                <flux:text>
                    El informe cubre los registros y archivos de esta aplicación. Quedan fuera las copias de seguridad,
                    los registros externos y los datos que conserve Meta.
                </flux:text>
            </x-dashboard.panel>
        @endsession

        @isset($contact)
            <x-dashboard.panel class="space-y-5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <flux:heading size="lg" level="2">Contacto encontrado</flux:heading>
                    <flux:button :href="route('data-deletion.index')" variant="ghost" size="sm">Cambiar teléfono</flux:button>
                </div>
                <dl class="grid gap-4 text-sm sm:grid-cols-2 dark:text-zinc-100">
                    @foreach ([
                        'Teléfono validado' => $phone,
                        'Contacto' => $contact->display_name ?: 'Sin nombre',
                        'Teléfono de la ficha' => $contact->phone_number,
                        'Perfil de WhatsApp' => $contact->profile_name ?: 'Sin perfil',
                        'ID de WhatsApp' => $contact->whatsapp_id,
                        'Historial' => $contact->conversations_count.' conversaciones · '.$contact->messages_count.' mensajes',
                    ] as $label => $detail)
                        <div>
                            <dt class="text-zinc-500 dark:text-zinc-400">{{ $label }}</dt>
                            <dd class="mt-1 break-words font-medium">{{ $detail }}</dd>
                        </div>
                    @endforeach
                </dl>
                <flux:separator />
                <form method="POST" action="{{ route('data-deletion.destroy') }}" class="space-y-4">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="token" value="{{ $token }}">
                    <flux:heading level="2">Esta acción es irreversible</flux:heading>
                    <flux:text>
                        Se borrarán el contacto, sus conversaciones, mensajes, adjuntos, asignaciones, vínculos con etiquetas y datos de webhooks.
                        Los datos que no puedan eliminarse se anonimizarán cuando sea posible.
                    </flux:text>
                    <label class="flex items-start gap-2 text-sm dark:text-zinc-200">
                        <input type="checkbox" name="verified" value="1" required class="mt-1 shrink-0">
                        He verificado la identidad y la solicitud. No hay motivos legales, de seguridad, fraude, litigios o cumplimiento que exijan conservar estos datos.
                    </label>
                    <div class="flex flex-wrap justify-end gap-2">
                        <flux:button :href="route('data-deletion.index')" variant="ghost">Cancelar</flux:button>
                        <flux:button type="submit" variant="danger" icon="trash">Borrar datos</flux:button>
                    </div>
                </form>
            </x-dashboard.panel>
        @else
            <x-dashboard.panel>
                <form method="POST" action="{{ route('data-deletion.preview') }}" class="space-y-4" autocomplete="off">
                    @csrf
                    <flux:input name="phone" type="tel" label="Teléfono de WhatsApp" required maxlength="40"
                        placeholder="+34 600 000 000" description="Incluye el prefijo internacional. Se buscará el número completo." />
                    <flux:button type="submit" variant="primary">Validar teléfono</flux:button>
                </form>
            </x-dashboard.panel>
        @endisset
    </div>
</x-layouts::app>
