<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        <div hidden data-operator-presence="{{ route('operator-presence', absolute: false) }}" data-csrf="{{ csrf_token() }}"></div>
        <flux:sidebar sticky collapsible class="border-e border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" class="in-data-flux-sidebar-collapsed-desktop:hidden" wire:navigate />
                <flux:sidebar.toggle icon="chevron-double-left" icon:class="in-data-flux-sidebar-collapsed-desktop:rotate-180"
                    :aria-label="__('Abrir o cerrar menú lateral')" :title="__('Abrir o cerrar menú lateral')" />
            </flux:sidebar.header>

            @if (auth()->user()?->isAdmin())
                <livewire:team-switcher />
            @endif

            <flux:sidebar.nav>
                <div class="truncate px-3 py-2 text-sm leading-none font-medium text-zinc-400 in-data-flux-sidebar-collapsed-desktop:hidden">
                    {{ __('Platform') }}
                </div>
                <flux:sidebar.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')" :aria-label="__('Dashboard')" wire:navigate>
                    {{ __('Dashboard') }}
                </flux:sidebar.item>
                <flux:sidebar.item icon="chat-bubble-left-right" :href="route('conversations.index')" :current="request()->routeIs('conversations.*')" :aria-label="__('Bandeja')" wire:navigate>
                    {{ __('Bandeja') }}
                </flux:sidebar.item>

                <hr class="mx-2 border-zinc-200 dark:border-zinc-700" />

                <flux:sidebar.item icon="identification" :href="route('contacts.index')" :current="request()->routeIs('contacts.*')" :aria-label="__('Contactos')" wire:navigate>
                    {{ __('Contactos') }}
                </flux:sidebar.item>
                <flux:sidebar.item icon="tag" :href="route('tags.index')" :current="request()->routeIs('tags.*')" :aria-label="__('Tags')" wire:navigate>
                    {{ __('Tags') }}
                </flux:sidebar.item>

                @if (auth()->user()?->isAdmin() || auth()->user()?->isSupervisor())
                    <hr class="mx-2 border-zinc-200 dark:border-zinc-700" />

                    <flux:sidebar.item icon="cog-6-tooth" :href="route('settings.index')" :current="request()->routeIs('settings.index')" :aria-label="__('Configuración')" wire:navigate>
                        {{ __('Configuración') }}
                    </flux:sidebar.item>

                    <div class="in-data-flux-sidebar-collapsed-desktop:hidden">
                        <flux:sidebar.group
                            :heading="__('Templates META')"
                            icon="document-text"
                            expandable
                            :expanded="request()->routeIs('settings.conversation-starter-templates', 'settings.conversation-reopening-templates')"
                        >
                            <flux:sidebar.item :href="route('settings.conversation-starter-templates')"
                                :current="request()->routeIs('settings.conversation-starter-templates')" wire:navigate class="h-auto min-h-14 py-2">
                                <span class="block whitespace-normal">{{ __('Templates de inicio de conversación') }}</span>
                            </flux:sidebar.item>
                            <flux:sidebar.item :href="route('settings.conversation-reopening-templates')"
                                :current="request()->routeIs('settings.conversation-reopening-templates')" wire:navigate class="h-auto min-h-14 py-2">
                                <span class="block whitespace-normal">{{ __('Templates de reinicio de conversación') }}</span>
                            </flux:sidebar.item>
                        </flux:sidebar.group>
                    </div>

                    <div class="hidden in-data-flux-sidebar-collapsed-desktop:block">
                        <flux:sidebar.item icon="document-plus" :href="route('settings.conversation-starter-templates')"
                            :current="request()->routeIs('settings.conversation-starter-templates')" :aria-label="__('Templates de inicio de conversación')" wire:navigate>
                            {{ __('Templates de inicio de conversación') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="arrow-path" :href="route('settings.conversation-reopening-templates')"
                            :current="request()->routeIs('settings.conversation-reopening-templates')" :aria-label="__('Templates de reinicio de conversación')" wire:navigate>
                            {{ __('Templates de reinicio de conversación') }}
                        </flux:sidebar.item>
                    </div>

                    <flux:sidebar.item icon="user" :href="route('users.index')" :current="request()->routeIs('users.*')" :aria-label="__('Usuarios')" wire:navigate>
                        {{ __('Usuarios') }}
                    </flux:sidebar.item>
                    <flux:sidebar.item icon="shield-check" :href="route('data-deletion.index')" :current="request()->routeIs('data-deletion.*')" aria-label="Data deletion GDPR">
                        Data deletion GDPR
                    </flux:sidebar.item>
                @endif
                @if (auth()->user()?->isAdmin())
                    <flux:sidebar.item icon="clipboard-document-list" :href="route('logs.index')" :current="request()->routeIs('logs.index')" :aria-label="__('Logs')" wire:navigate>
                        {{ __('Logs') }}
                    </flux:sidebar.item>
                @endif
            </flux:sidebar.nav>

            <flux:spacer />

            <div class="px-2 py-2 in-data-flux-sidebar-collapsed-desktop:px-0" data-desktop-notifications="{{ route('conversations.desktop-notifications', absolute: false) }}"
                data-inbox-url="{{ route('conversations.index', absolute: false) }}" data-notification-user="{{ auth()->id() }}">
                <flux:button type="button" size="sm" variant="ghost" icon="bell" aria-pressed="false" disabled
                    title="Notificaciones de escritorio" class="in-data-flux-sidebar-collapsed-desktop:w-10">
                    <span class="in-data-flux-sidebar-collapsed-desktop:sr-only">Notificaciones de escritorio</span>
                </flux:button>
                <div class="flex flex-wrap items-center gap-x-2 px-2 text-xs in-data-flux-sidebar-collapsed-desktop:sr-only">
                    <p class="text-zinc-500 dark:text-zinc-400" role="status"></p>
                    <button type="button" hidden data-test-notification aria-label="Probar notificación de escritorio"
                        class="font-medium text-blue-700 hover:underline dark:text-blue-300">Probar</button>
                </div>
            </div>

            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />
        </flux:sidebar>

        <!-- Mobile User Menu -->
        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                <flux:avatar
                                    :name="auth()->user()->name"
                                    :initials="auth()->user()->initials()"
                                />

                                <div class="grid flex-1 text-start text-sm leading-tight">
                                    <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                                    <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                            {{ __('Settings') }}
                        </flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item
                            as="button"
                            type="submit"
                            icon="arrow-right-start-on-rectangle"
                            class="w-full cursor-pointer"
                            data-test="logout-button"
                        >
                            {{ __('Log out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        @if (auth()->user()?->isAdmin())
            <livewire:create-team-modal />
        @endif

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
