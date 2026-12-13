<div wire:poll.20s.visible class="min-h-full bg-zinc-50 dark:bg-[#101115]">
    <div class="mx-auto max-w-[100rem] p-4 sm:p-6 lg:p-8">
        @if ($analytic)
            @include('livewire.dashboard.analytics')
        @else
            @include('livewire.dashboard.action-first')
        @endif
    </div>
</div>
