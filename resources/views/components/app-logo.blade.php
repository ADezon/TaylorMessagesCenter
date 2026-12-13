@props([
    'sidebar' => false,
])

@if($sidebar)
    <flux:sidebar.brand {{ $attributes->class('h-auto') }}>
        <x-slot name="logo" class="flex h-auto w-24 items-center justify-center rounded-md">
            <x-app-logo-icon class="w-full" />
        </x-slot>
    </flux:sidebar.brand>
@else
    <flux:brand {{ $attributes->class('h-auto') }}>
        <x-slot name="logo" class="flex h-auto w-24 items-center justify-center rounded-md">
            <x-app-logo-icon class="w-full" />
        </x-slot>
    </flux:brand>
@endif
