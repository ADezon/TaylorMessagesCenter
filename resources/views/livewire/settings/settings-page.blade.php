<div class="flex items-start max-md:flex-col h-full">
    <div class="me-10 w-full pb-4 md:w-[220px]">
        <flux:navlist aria-label="{{ __('Settings') }}">
            <flux:navlist.item wire:click="$set('tab', 'hours')" :current="$tab === 'hours'">
                {{ __('Horario comercial') }}
            </flux:navlist.item>
            @if (auth()->user()->isAdmin())
                <flux:navlist.item wire:click="$set('tab', 'replies')" :current="$tab === 'replies'">
                    {{ __('Auto-respuestas') }}
                </flux:navlist.item>
            @endif
        </flux:navlist>
    </div>

    <flux:separator class="md:hidden" />

    <div class="flex-1 self-stretch max-md:pt-6">
        @if ($tab === 'hours')
            <livewire:settings.business-hours-form />
        @elseif ($tab === 'replies' && auth()->user()->isAdmin())
            <livewire:settings.auto-reply-rules-settings />
        @endif
    </div>
</div>
