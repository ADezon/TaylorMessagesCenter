<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $title ?? 'Legal' }} - Taylor WhatsApp Dashboard</title>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-white text-zinc-900 antialiased dark:bg-zinc-950 dark:text-zinc-100">
        <main class="mx-auto max-w-3xl px-6 py-12">
            <header class="mb-10 border-b border-zinc-200 pb-6 dark:border-zinc-800">
                <p class="text-sm font-medium text-zinc-500 dark:text-zinc-400">Taylor WhatsApp Dashboard</p>
                <h1 class="mt-2 text-3xl font-semibold tracking-normal">{{ $title ?? 'Legal' }}</h1>
                <p class="mt-3 text-sm text-zinc-500 dark:text-zinc-400">Last updated: August 6, 2026</p>
            </header>

            <article class="space-y-8 text-sm leading-7 text-zinc-700 dark:text-zinc-300">
                {{ $slot }}
            </article>
        </main>
    </body>
</html>
