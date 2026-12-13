<x-layouts::app.sidebar :title="$title ?? null">
    <flux:main :class="request()->routeIs('conversations.index', 'conversations.show') ? 'min-w-0 p-0! lg:p-0!' : ''">
        {{ $slot }}
    </flux:main>
</x-layouts::app.sidebar>
