@props(['templates'])

@if ($templates->isEmpty())
    <flux:text>No hay plantillas de inicio de conversación disponibles.</flux:text>
@else
    <form wire:submit="sendTemplate" class="flex flex-col gap-3 sm:flex-row sm:items-start">
        <div class="min-w-0 flex-1">
            <flux:select wire:model="templateId" label="Plantilla de WhatsApp" placeholder="Selecciona una plantilla" required>
                @foreach ($templates as $template)
                    <flux:select.option :value="$template->id" wire:key="starter-template-{{ $template->id }}">
                        {{ $template->name }} ({{ $template->language }}) · {{ $template->description }}
                    </flux:select.option>
                @endforeach
            </flux:select>
        </div>
        <flux:button type="submit" variant="primary" class="sm:mt-6">Enviar plantilla</flux:button>
    </form>
@endif
