@if ($paginator->hasPages())
    <nav aria-label="Paginación del registro" class="mt-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-zinc-600 dark:text-zinc-400">
            Página {{ $paginator->currentPage() }} de {{ $paginator->lastPage() }} · {{ $paginator->total() }} registros
        </p>

        <div class="flex flex-wrap items-center gap-1">
            <flux:button :href="$paginator->previousPageUrl()" :disabled="$paginator->onFirstPage()"
                icon="chevron-left" size="sm" aria-label="Página anterior" wire:navigate />

            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="px-2 text-sm text-zinc-500" aria-hidden="true">{{ $element }}</span>
                @else
                    @foreach ($element as $page => $url)
                        @if ($page === $paginator->currentPage())
                            <span class="rounded-md bg-zinc-100 px-3 py-1 text-sm font-medium dark:bg-zinc-800"
                                aria-current="page">{{ $page }}</span>
                        @else
                            <flux:button :href="$url" :aria-label="'Ir a la página '.$page"
                                variant="ghost" size="sm" wire:navigate>{{ $page }}</flux:button>
                        @endif
                    @endforeach
                @endif
            @endforeach

            <flux:button :href="$paginator->nextPageUrl()" :disabled="! $paginator->hasMorePages()"
                icon="chevron-right" size="sm" aria-label="Página siguiente" wire:navigate />
        </div>
    </nav>
@endif
