<!DOCTYPE html>
<html lang="de" class="h-full bg-fw-grey-bg">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#1B2645">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="apple-touch-icon" href="/images/icon-192.png">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="mobile-web-app-capable" content="yes">
    <title>{{ $title ? $title.' – '.($orgName ?? 'openwehr') : ($orgName ?? 'openwehr') }}</title>
    @include('partials.og-tags', ['preview' => app(\App\Support\LinkPreview::class)->forRequest(request())])
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="h-full">
    <a href="#inhalt" class="sr-only focus:not-sr-only focus:fixed focus:left-2 focus:top-2 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-2 focus:font-semibold focus:text-fw-navy focus:shadow-lg">Zum Inhalt springen</a>
    @php
        $unreadFeedback = auth()->check() ? auth()->user()->feedbackThreads()->where('unread_for_user', true)->exists() : false;
        // "Admin" always leads to /admin: admins see everything there, module managers (Kleiderwarte …) their module's area
        $showAdmin = auth()->check() && auth()->user()->canAccessPanel(\Filament\Facades\Filament::getPanel('admin'));
    @endphp
    <div class="min-h-full flex flex-col">
        {{-- Top Header --}}
        @include('partials.demo-banner')
        @include('partials.impersonation-banner')
        <header class="bg-fw-navy text-white shadow-sm">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="flex items-center justify-between h-11 sm:h-14">
                    <a href="{{ route('home') }}" class="flex items-center gap-2.5">
                        <x-org-logo :alt="$orgName ?? 'openwehr'" class="h-6 sm:h-8 w-auto max-w-32" />
                        <span class="font-semibold text-sm">{{ $orgName ?? 'openwehr' }}</span>
                    </a>
                    @auth
                    <div class="flex items-center gap-4 sm:gap-6">
                    <nav class="hidden sm:flex items-center gap-6 text-sm">
                        {{-- Search across modules and their contents (/suche), left of Profil --}}
                        <form role="search" action="{{ route('search') }}" method="GET" class="relative">
                            <label for="header-search" class="sr-only">Suchen</label>
                            <svg class="pointer-events-none absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-white/60" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="m20 20-3.5-3.5"/></svg>
                            <input id="header-search" type="search" name="q" value="{{ request()->routeIs('search') ? request('q') : '' }}" placeholder="Suchen …" autocomplete="off" maxlength="100"
                                   class="w-40 lg:w-56 rounded-lg border-0 bg-white/10 py-1.5 pl-8 pr-2 text-sm text-white placeholder-white/60 focus:bg-white focus:text-gray-900 focus:placeholder-gray-400 focus:ring-2 focus:ring-white/40">
                        </form>
                        @php($onProfile = str_starts_with(request()->path(), 'personalakte'))
                        <a href="{{ route('profile') }}" class="inline-flex -mx-2 items-center gap-2 rounded-lg px-2 py-1 hover:text-fw-grey-light {{ $onProfile ? 'bg-white/20 font-semibold' : '' }}" @if($onProfile) aria-current="page" @endif><x-avatar :user="auth()->user()" size="h-7 w-7" text="text-[10px]" />Profil @if($unreadFeedback)<span class="ml-1 inline-block w-2 h-2 rounded-full bg-fw-red align-middle" title="Neue Antwort auf dein Feedback"></span>@endif</a>
                        @if($showAdmin)
                        <a href="{{ route('filament.admin.pages.dashboard') }}" class="hover:text-fw-grey-light">Admin</a>
                        @endif
                    </nav>
                    {{-- On the phone the search field is a magnifier --}}
                    <a href="{{ route('search') }}" title="Suchen" aria-label="Suchen"
                       class="sm:hidden inline-flex h-9 w-9 items-center justify-center rounded-lg hover:bg-white/10 {{ request()->routeIs('search') ? 'bg-white/20' : '' }}" @if(request()->routeIs('search')) aria-current="page" @endif>
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="m20 20-3.5-3.5"/></svg>
                    </a>
                    {{-- The digitaler Dienstausweis, for every active Kamerad once the Personalverwaltung switched it on --}}
                    @if(\Modules\Personalverwaltung\src\Services\PersonnelService::digitalIdFor(auth()->user()))
                        <a href="{{ route('personalverwaltung.digital-id') }}" title="Dienstausweis" aria-label="Dienstausweis"
                           class="inline-flex h-9 w-9 items-center justify-center rounded-lg hover:bg-white/10 {{ request()->routeIs('personalverwaltung.digital-id') ? 'bg-white/20' : '' }}" @if(request()->routeIs('personalverwaltung.digital-id')) aria-current="page" @endif>
                            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="8.5" cy="11" r="2"/><path stroke-linecap="round" d="M5.5 16c.5-1.5 1.6-2.2 3-2.2s2.5.7 3 2.2M14 10h4M14 13h4"/></svg>
                        </a>
                    @endif
                    <livewire:notifications.bell />
                    {{-- On the phone the text navigation is hidden: Profil is in the tab bar, Admin in the 3×3 menu (opened from the tab bar) --}}
                    <x-app-launcher :admin-url="$showAdmin ? route('filament.admin.pages.dashboard') : null" :unread-feedback="$unreadFeedback" />
                    </div>
                    @endauth
                </div>
            </div>
        </header>

        {{-- The Modulleiste: name, tabs, main action and Verwaltung of the module (or the Personalakte) --}}
        @auth<x-module-bar />@endauth

{{-- Main content --}}
        <main id="inhalt" tabindex="-1" class="outline-none flex-1 px-4 sm:px-6 lg:px-8 py-4 max-w-7xl mx-auto w-full">
            {{ $slot }}
        </main>
        @auth<footer class="pb-4">@include('partials.legal-links')</footer>@endauth

        {{-- Phones: the tab bar at the bottom --}}
        @auth<x-bottom-nav :unread-feedback="$unreadFeedback" />@endauth
    </div>
    @auth
        @if(app(\App\Services\ModuleRegistry::class)->isActive('kleiderkammer'))
            @include('kleiderkammer::partials.scan-button', ['scanUrl' => \Modules\Kleiderkammer\src\Filament\Pages\ScanPage::getUrl(), 'aboveNav' => true])
        @endif
    @endauth
    @livewireScripts
</body>
</html>
