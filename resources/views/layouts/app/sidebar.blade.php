<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        @php
            $user = auth()->user();
            $role = $user?->role;
            $activeTenant = \App\Support\TenantContext::get() ?? $user?->tenant;
            $publicBookingUrl = $activeTenant?->slug ? route('public.booking', ['slug' => $activeTenant->slug]) : null;
            $homeRoute = $role === 'super_admin' ? route('admin.tenants') : route('business.dashboard');
        @endphp

        <flux:sidebar sticky collapsible="mobile" class="border-e border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.header>
                <a href="{{ $homeRoute }}" class="flex items-center gap-2.5 px-1 py-1 text-start" wire:navigate>
                    <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-slate-900 text-white font-bold text-sm dark:bg-white dark:text-slate-900">
                        LA
                    </div>
                    <div class="leading-tight">
                        <span class="block text-sm font-bold text-zinc-900 dark:text-white">LuminaAgenda</span>
                        @if ($activeTenant)
                            <span class="block text-[11px] text-zinc-500 dark:text-zinc-400 truncate max-w-[140px]">
                                {{ $activeTenant->name }}
                            </span>
                        @elseif ($role === 'super_admin')
                            <span class="block text-[11px] text-zinc-500 dark:text-zinc-400">
                                Administración SaaS
                            </span>
                        @endif
                    </div>
                </a>

                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            @if ($role === 'super_admin')
                <flux:sidebar.nav>
                    <flux:sidebar.group :heading="__('Plataforma')" class="grid">
                        <flux:sidebar.item icon="building-storefront" :href="route('admin.tenants')" :current="request()->routeIs('admin.tenants')" wire:navigate>
                            {{ __('Negocios') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                </flux:sidebar.nav>
            @else
                <flux:sidebar.nav>
                    <flux:sidebar.group :heading="__('Gestión')" class="grid">
                        <flux:sidebar.item icon="home" :href="route('business.dashboard')" :current="request()->routeIs('business.dashboard')" wire:navigate>
                            {{ __('Agenda') }}
                        </flux:sidebar.item>

                        @if ($role === 'owner')
                            <flux:sidebar.item icon="sparkles" :href="route('business.services')" :current="request()->routeIs('business.services')" wire:navigate>
                                {{ __('Servicios') }}
                            </flux:sidebar.item>
                        @endif

                        <flux:sidebar.item icon="users" :href="route('business.clients')" :current="request()->routeIs('business.clients')" wire:navigate>
                            {{ __(\Illuminate\Support\Str::plural($activeTenant?->client_label ?? 'Cliente')) }}
                        </flux:sidebar.item>

                        @if ($role === 'owner')
                            <flux:sidebar.item icon="user-group" :href="route('business.team')" :current="request()->routeIs('business.team')" wire:navigate>
                                {{ __(\Illuminate\Support\Str::plural($activeTenant?->staff_label ?? 'Especialista')) }}
                            </flux:sidebar.item>

                            <flux:sidebar.item icon="cog-6-tooth" :href="route('business.settings')" :current="request()->routeIs('business.settings')" wire:navigate>
                                {{ __('Configuración') }}
                            </flux:sidebar.item>
                        @endif
                    </flux:sidebar.group>
                </flux:sidebar.nav>
            @endif

            <flux:spacer />

            @if ($publicBookingUrl && $role !== 'super_admin')
                <flux:sidebar.nav>
                    <flux:sidebar.item icon="arrow-top-right-on-square" :href="$publicBookingUrl" target="_blank">
                        {{ __('Ver link de reservas') }}
                    </flux:sidebar.item>
                </flux:sidebar.nav>
            @endif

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

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>