<flux:main>
    <div class="mx-auto flex max-w-2xl flex-col gap-5">
        <div>
            <flux:button :href="route('contacts.index')" variant="ghost" size="sm" icon="arrow-left" wire:navigate>
                Contactos
            </flux:button>
        </div>

        <flux:card class="space-y-5">
            <div>
                <flux:heading size="xl">Iniciar chat</flux:heading>
                <flux:text>{{ $contact->display_name ?: $contact->profile_name ?: $contact->phone_number }}</flux:text>
                @if ($contact->display_name || $contact->profile_name)
                    <flux:text>{{ $contact->phone_number }}</flux:text>
                @endif
            </div>

            @if ($chatUnavailable)
                <flux:text>Ya hay una conversación abierta con este contacto. No tienes acceso a ella.</flux:text>
            @else
                <flux:text>El primer mensaje debe enviarse con una plantilla aprobada en Meta.</flux:text>
                <x-conversation-template-form :templates="$templates" />
            @endif
        </flux:card>
    </div>
</flux:main>
