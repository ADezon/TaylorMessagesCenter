@props(['name', 'color' => null])

@php
    $borderColor = trim($color ?? '');
    if (! preg_match('/\A#(?:[0-9a-f]{3,4}|[0-9a-f]{6}(?:[0-9a-f]{2})?)\z/i', $borderColor)) {
        $borderColor = '#a1a1aa';
    }
@endphp

<span {{ $attributes
    ->class('inline-flex max-w-full min-w-0 items-center gap-1 rounded-md border px-1.5 py-0.5 text-xs font-medium text-zinc-950 dark:text-white')
    ->style(["border-color: {$borderColor}", 'background-color: transparent']) }}>
    <span class="truncate">{{ $name }}</span>
    {{ $slot }}
</span>
