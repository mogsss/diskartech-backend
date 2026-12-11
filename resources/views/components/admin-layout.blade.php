<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <script id="admin-realtime-config" type="application/json">{!! json_encode([
        'enabled' => (bool) config('broadcasting.application_updates'),
        'adminId' => auth('admin')->id(),
        'versionsUrl' => route('admin.realtime.versions'),
        'pageVersions' => request()->attributes->get('admin_update_versions', []),
        'notificationsUrl' => route('admin.notifications.poll'),
        'reportsUrl' => route('admin.reports'),
        'pageTopics' => match (true) {
            request()->routeIs('admin.dashboard') => ['jobs', 'users', 'verification', 'applications', 'reviews', 'reports'],
            request()->routeIs('admin.users', 'admin.verification') => ['users', 'verification'],
            request()->routeIs('admin.job-moderation*') => ['jobs', 'users', 'applications'],
            request()->routeIs('admin.reviews') => ['reviews', 'users'],
            request()->routeIs('admin.reports') => ['reports'],
            default => [],
        },
        'key' => config('broadcasting.connections.reverb.key'),
        'host' => request()->getHost(), 'port' => request()->isSecure() ? 443 : request()->getPort(),
        'tls' => request()->isSecure(), 'auth' => route('admin.broadcasting.auth'), 'login' => route('admin.login'),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
    <title>DiskarTech</title>
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
    <link rel="shortcut icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="apple-touch-icon" href="{{ asset('logo.png') }}">
    <style>[x-cloak] { display: none !important; }</style>
    <!-- Tailwind CSS Play CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script defer src="{{ asset('js/vendor/pusher.min.js') }}"></script>
    <script defer src="{{ asset('js/admin-realtime.js') }}"></script>
    <script defer src="{{ asset('js/admin-live-page.js').'?v=2' }}"></script>
    <script defer src="{{ asset('js/admin-notification-center.js') }}"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>
<body class="bg-[#FDFBF7] min-h-screen text-slate-800 flex font-sans antialiased overflow-x-hidden" x-data="adminNotificationCenter()">

    <div id="admin-live-update" hidden class="fixed bottom-5 right-5 z-[110] bg-slate-900 text-white rounded-xl px-5 py-3 shadow-lg" role="status">
        New updates are available. <button type="button" id="admin-live-refresh" class="ml-3 font-bold underline">Refresh</button>
    </div>
    <!-- Real-time admin notification -->
    <div
        x-show="toast.visible"
        x-cloak
        role="status"
        aria-live="polite"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0 -translate-y-2"
        x-transition:enter-end="opacity-100 translate-y-0"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100 translate-y-0"
        x-transition:leave-end="opacity-0 -translate-y-2"
        class="fixed right-4 top-4 z-[100] w-[calc(100%-2rem)] max-w-md overflow-hidden rounded-xl border border-stone-200 bg-white text-slate-900 shadow-[0_16px_48px_rgba(15,23,42,0.16)] sm:right-6 sm:top-6"
    >
        <div class="flex gap-3.5 p-4">
            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-red-50 text-red-700">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 9v4m0 4h.01M10.3 3.9 2.8 17a2 2 0 0 0 1.7 3h15a2 2 0 0 0 1.7-3l-7.5-13.1a2 2 0 0 0-3.4 0Z" />
                </svg>
            </div>
            <div class="min-w-0 flex-1">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-[11px] font-semibold uppercase tracking-[0.12em] text-red-700" x-text="toast.kind === 'verification' ? 'Account verification' : 'Incident report'"></p>
                        <h4 class="mt-1 break-words text-sm font-semibold leading-5 text-slate-900" x-text="toast.subject"></h4>
                    </div>
                    <button type="button" @click="toast.visible = false" aria-label="Dismiss notification" class="-mr-1 -mt-1 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-400 transition hover:bg-stone-100 hover:text-slate-700">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m6 6 12 12M18 6 6 18" /></svg>
                    </button>
                </div>
                <p class="mt-1 text-xs leading-5 text-slate-500" x-text="(toast.kind === 'verification' ? 'Submitted by ' : 'Reported by ') + toast.reporter + (toast.job ? ' · ' + toast.job : '')"></p>
                <div class="mt-3 flex items-center gap-2 border-t border-stone-100 pt-3">
                    <a :href="toast.url" class="inline-flex min-h-9 items-center rounded-lg bg-red-700 px-3.5 text-xs font-semibold text-white transition hover:bg-red-800">
                        <span x-text="toast.kind === 'verification' ? 'Review account' : 'Review report'"></span>
                    </a>
                    <button type="button" @click="toast.visible = false" class="inline-flex min-h-9 items-center rounded-lg px-3 text-xs font-semibold text-slate-600 transition hover:bg-stone-100 hover:text-slate-900">Dismiss</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Mobile Off-Canvas Sidebar Drawer (Phone & Small Tablet) -->
    <div 
        x-show="sidebarOpen" 
        x-cloak 
        class="fixed inset-0 z-50 md:hidden flex"
        role="dialog" 
        aria-modal="true"
    >
        <!-- Backdrop -->
        <div 
            x-show="sidebarOpen"
            x-transition:enter="transition-opacity ease-linear duration-300"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition-opacity ease-linear duration-300"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            @click="sidebarOpen = false" 
            class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs"
        ></div>

        <!-- Drawer Content -->
        <div 
            x-show="sidebarOpen"
            x-transition:enter="transition ease-in-out duration-300 transform"
            x-transition:enter-start="-translate-x-full"
            x-transition:enter-end="translate-x-0"
            x-transition:leave="transition ease-in-out duration-300 transform"
            x-transition:leave-start="translate-x-0"
            x-transition:leave-end="-translate-x-full"
            class="relative flex-1 flex flex-col max-w-xs w-full bg-[#FDFBF7] h-full p-5 shadow-2xl justify-between z-10"
        >
            <div class="overflow-y-auto">
                <!-- Header with Close Button -->
                <div class="flex items-center justify-between mb-6 pb-4 border-b border-stone-200">
                    <div class="flex items-center space-x-3">
                        <img src="{{ asset('logo.png') }}" alt="DiskarTech Logo" class="w-10 h-10 rounded-2xl shadow-sm object-cover">
                        <div>
                            <h1 class="font-bold text-slate-900 leading-tight">DiskarTech</h1>
                            <p class="text-xs text-slate-500 font-medium">Super Admin</p>
                        </div>
                    </div>
                    <button 
                        @click="sidebarOpen = false" 
                        class="w-9 h-9 rounded-xl bg-stone-100 text-slate-600 flex items-center justify-center hover:bg-stone-200 transition"
                        aria-label="Close Sidebar"
                    >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                    </button>
                </div>

                <!-- Navigation Links -->
                <nav class="space-y-1.5">
                    <a href="{{ route('admin.dashboard') }}" @click="sidebarOpen = false" class="flex items-center space-x-3 px-3.5 py-2.5 rounded-xl font-medium text-sm transition {{ request()->routeIs('admin.dashboard') ? 'bg-red-700 text-white shadow-sm' : 'text-slate-600 hover:bg-stone-100' }}">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"></path></svg>
                        <span>Overview</span>
                    </a>
                    <a href="{{ route('admin.messages') }}" @click="sidebarOpen = false" class="flex items-center space-x-3 px-3.5 py-2.5 rounded-xl font-medium text-sm transition {{ request()->routeIs('admin.messages*') ? 'bg-red-700 text-white shadow-sm' : 'text-slate-600 hover:bg-stone-100' }}">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"></path></svg>
                        <span>Messages</span>
                    </a>
                    <a href="{{ route('admin.verification') }}" @click="sidebarOpen = false" class="flex items-center space-x-3 px-3.5 py-2.5 rounded-xl font-medium text-sm transition {{ request()->routeIs('admin.verification') ? 'bg-red-700 text-white shadow-sm' : 'text-slate-600 hover:bg-stone-100' }}">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path></svg>
                        <span>Verifications</span>
                    </a>
                    <a href="{{ route('admin.job-moderation') }}" @click="sidebarOpen = false" class="flex items-center space-x-3 px-3.5 py-2.5 rounded-xl font-medium text-sm transition {{ request()->routeIs('admin.job-moderation*') ? 'bg-red-700 text-white shadow-sm' : 'text-slate-600 hover:bg-stone-100' }}" @if(request()->routeIs('admin.job-moderation*')) aria-current="page" @endif>
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path></svg>
                        <span>Job moderation</span>
                    </a>
                    <a href="{{ route('admin.users') }}" @click="sidebarOpen = false" class="flex items-center space-x-3 px-3.5 py-2.5 rounded-xl font-medium text-sm transition {{ request()->routeIs('admin.users') ? 'bg-red-700 text-white shadow-sm' : 'text-slate-600 hover:bg-stone-100' }}" @if(request()->routeIs('admin.users')) aria-current="page" @endif>
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"></path></svg>
                        <span>Users</span>
                    </a>
                    <a href="{{ route('admin.reports') }}" @click="sidebarOpen = false" class="flex items-center justify-between px-3.5 py-2.5 rounded-xl font-medium text-sm transition {{ request()->routeIs('admin.reports*') ? 'bg-red-700 text-white shadow-sm' : 'text-slate-600 hover:bg-stone-100' }}">
                        <div class="flex items-center space-x-3">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M3 14h18m-9-4v8m-7 0h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path></svg>
                            <span>Reports</span>
                        </div>
                        <span 
                            x-show="pendingCount > 0" 
                            x-cloak 
                            x-text="pendingCount" 
                            class="bg-red-600 text-white text-[10px] font-black px-2 py-0.5 rounded-full shadow-xs"
                        ></span>
                    </a>
                    <a href="{{ route('admin.reviews') }}" @click="sidebarOpen = false" class="flex items-center space-x-3 px-3.5 py-2.5 rounded-xl font-medium text-sm transition {{ request()->routeIs('admin.reviews') ? 'bg-red-700 text-white shadow-sm' : 'text-slate-600 hover:bg-stone-100' }}" @if(request()->routeIs('admin.reviews')) aria-current="page" @endif>
                        <svg class="w-5 h-5" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2-5.6-2.9-5.6 2.9 1.1-6.2L3 9.6l6.2-.9L12 3z"/></svg>
                        <span>Ratings & reviews</span>
                    </a>
                    <a href="{{ route('admin.account') }}" @click="sidebarOpen = false" class="flex items-center space-x-3 px-3.5 py-2.5 rounded-xl font-medium text-sm transition {{ request()->routeIs('admin.account*') ? 'bg-red-700 text-white shadow-sm' : 'text-slate-600 hover:bg-stone-100' }}" @if(request()->routeIs('admin.account*')) aria-current="page" @endif>
                        <svg class="w-5 h-5" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM5 21v-2a7 7 0 0114 0v2H5z"/></svg>
                        <span>Account</span>
                    </a>
                    <a href="{{ route('admin.announcements') }}" @click="sidebarOpen = false" class="flex items-center space-x-3 px-3.5 py-2.5 rounded-xl font-medium text-sm transition {{ request()->routeIs('admin.announcements') ? 'bg-red-700 text-white shadow-sm' : 'text-slate-600 hover:bg-stone-100' }}" @if(request()->routeIs('admin.announcements')) aria-current="page" @endif>
                        <svg class="w-5 h-5 flex-shrink-0" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m3 11 18-6v14L3 14v-3zm3 4 2 6h3l-2-5M21 5v14"/></svg>
                        <span>Announcements</span>
                    </a>
                </nav>
            </div>
        </div>
    </div>

    <!-- Desktop & Tablet Sidebar Navigation -->
    <aside class="w-64 lg:w-72 bg-[#FDFBF7] border-r border-stone-200 p-5 lg:p-6 flex flex-col justify-between hidden md:flex flex-shrink-0">
        <div>
            <!-- Logo & Brand -->
            <div class="flex items-center space-x-3 mb-8">
                <img src="{{ asset('logo.png') }}" alt="DiskarTech Logo" class="w-11 h-11 lg:w-12 lg:h-12 rounded-2xl shadow-sm object-cover">
                <div>
                    <h1 class="font-bold text-slate-900 leading-tight text-base lg:text-lg">DiskarTech</h1>
                    <p class="text-xs text-slate-500 font-medium">Super Admin</p>
                </div>
            </div>

            <!-- Navigation Links -->
            <nav class="space-y-1.5">
                <a href="{{ route('admin.dashboard') }}" class="flex items-center space-x-3 px-3.5 lg:px-4 py-2.5 lg:py-3 rounded-xl font-medium text-sm transition {{ request()->routeIs('admin.dashboard') ? 'bg-red-700 text-white shadow-sm' : 'text-slate-600 hover:bg-stone-100' }}">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"></path></svg>
                    <span class="truncate">Overview</span>
                </a>
                <a href="{{ route('admin.messages') }}" class="flex items-center space-x-3 px-3.5 lg:px-4 py-2.5 lg:py-3 rounded-xl font-medium text-sm transition {{ request()->routeIs('admin.messages*') ? 'bg-red-700 text-white shadow-sm' : 'text-slate-600 hover:bg-stone-100' }}">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"></path></svg>
                    <span class="truncate">Messages</span>
                </a>
                <a href="{{ route('admin.verification') }}" class="flex items-center space-x-3 px-3.5 lg:px-4 py-2.5 lg:py-3 rounded-xl font-medium text-sm transition {{ request()->routeIs('admin.verification') ? 'bg-red-700 text-white shadow-sm' : 'text-slate-600 hover:bg-stone-100' }}">
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path></svg>
                    <span class="truncate">Verifications</span>
                </a>
                <a href="{{ route('admin.job-moderation') }}" class="flex items-center space-x-3 px-3.5 lg:px-4 py-2.5 lg:py-3 rounded-xl font-medium text-sm transition {{ request()->routeIs('admin.job-moderation*') ? 'bg-red-700 text-white shadow-sm' : 'text-slate-600 hover:bg-stone-100' }}" @if(request()->routeIs('admin.job-moderation*')) aria-current="page" @endif>
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path></svg>
                    <span class="truncate">Job moderation</span>
                </a>
                <a href="{{ route('admin.users') }}" class="flex items-center space-x-3 px-3.5 lg:px-4 py-2.5 lg:py-3 rounded-xl font-medium text-sm transition {{ request()->routeIs('admin.users') ? 'bg-red-700 text-white shadow-sm' : 'text-slate-600 hover:bg-stone-100' }}" @if(request()->routeIs('admin.users')) aria-current="page" @endif>
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"></path></svg>
                    <span class="truncate">Users</span>
                </a>
                <a href="{{ route('admin.reports') }}" class="flex items-center justify-between px-3.5 lg:px-4 py-2.5 lg:py-3 rounded-xl font-medium text-sm transition {{ request()->routeIs('admin.reports*') ? 'bg-red-700 text-white shadow-sm' : 'text-slate-600 hover:bg-stone-100' }}">
                    <div class="flex items-center space-x-3 min-w-0">
                        <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M3 14h18m-9-4v8m-7 0h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path></svg>
                        <span class="truncate">Reports</span>
                    </div>
                    <span 
                        x-show="pendingCount > 0" 
                        x-cloak 
                        x-text="pendingCount" 
                        class="bg-red-600 text-white text-[10px] font-black px-2 py-0.5 rounded-full shadow-xs"
                    ></span>
                </a>
                <a href="{{ route('admin.reviews') }}" class="flex items-center space-x-3 px-3.5 lg:px-4 py-2.5 lg:py-3 rounded-xl font-medium text-sm transition {{ request()->routeIs('admin.reviews') ? 'bg-red-700 text-white shadow-sm' : 'text-slate-600 hover:bg-stone-100' }}" @if(request()->routeIs('admin.reviews')) aria-current="page" @endif>
                    <svg class="w-5 h-5 flex-shrink-0" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2-5.6-2.9-5.6 2.9 1.1-6.2L3 9.6l6.2-.9L12 3z"/></svg>
                    <span class="truncate">Ratings & reviews</span>
                </a>
                <a href="{{ route('admin.account') }}" class="flex items-center space-x-3 px-3.5 lg:px-4 py-2.5 lg:py-3 rounded-xl font-medium text-sm transition {{ request()->routeIs('admin.account*') ? 'bg-red-700 text-white shadow-sm' : 'text-slate-600 hover:bg-stone-100' }}" @if(request()->routeIs('admin.account*')) aria-current="page" @endif>
                    <svg class="w-5 h-5 flex-shrink-0" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM5 21v-2a7 7 0 0114 0v2H5z"/></svg>
                    <span class="truncate">Account</span>
                </a>
                <a href="{{ route('admin.announcements') }}" class="flex items-center space-x-3 px-3.5 lg:px-4 py-2.5 lg:py-3 rounded-xl font-medium text-sm transition {{ request()->routeIs('admin.announcements') ? 'bg-red-700 text-white shadow-sm' : 'text-slate-600 hover:bg-stone-100' }}" @if(request()->routeIs('admin.announcements')) aria-current="page" @endif>
                    <svg class="w-5 h-5 flex-shrink-0" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m3 11 18-6v14L3 14v-3zm3 4 2 6h3l-2-5M21 5v14"/></svg>
                    <span class="truncate">Announcements</span>
                </a>
            </nav>
        </div>
       
    </aside>

    <!-- Main Wrapper -->
    <div class="flex-1 flex flex-col min-w-0 h-screen overflow-hidden">
        <!-- Top Bar Header -->
        <header class="h-16 md:h-20 px-3.5 sm:px-6 lg:px-8 flex items-center justify-between border-b border-stone-200/60 bg-[#FDFBF7] flex-shrink-0 z-20">
            <div class="flex items-center min-w-0 mr-2 sm:mr-3">
                <!-- Mobile Hamburger Button -->
                <button 
                    @click="sidebarOpen = true" 
                    class="mr-2 sm:mr-3 p-2 rounded-xl bg-[#F2EDE4] text-slate-700 hover:bg-stone-200 md:hidden flex-shrink-0 active:scale-95 transition"
                    aria-label="Open Sidebar Menu"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path></svg>
                </button>

                <!-- Mobile Brand Icon -->
                <img src="{{ asset('logo.png') }}" alt="DiskarTech Logo" class="w-7 h-7 rounded-lg object-cover mr-2 md:hidden flex-shrink-0">

                <div class="min-w-0">
                    <h2 class="text-sm sm:text-lg md:text-xl font-bold text-slate-900 leading-tight truncate">@stack('header-title', 'Overview')</h2>
                    <p class="text-[10px] sm:text-xs text-slate-500 font-medium truncate hidden sm:block">Pinamalayan, Oriental Mindoro · updated just now</p>
                </div>
            </div>
            
            <div class="flex items-center space-x-2 sm:space-x-3 md:space-x-4 flex-shrink-0">
                <!-- Search (Responsive) -->
                <div class="relative hidden sm:block w-36 md:w-56 lg:w-72">
                    <span class="absolute inset-y-0 left-0 flex items-center pl-3 text-slate-400">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                    </span>
                    <input type="text" placeholder="Search..." class="w-full bg-[#F2EDE4] text-xs rounded-xl pl-9 pr-3 py-2 sm:py-2.5 focus:outline-none focus:ring-1 focus:ring-red-600 text-slate-700 placeholder-slate-400 border-0">
                </div>

                <!-- Interactive Notification Bell & Dropdown -->
                <div class="relative" @click.away="openNotifications = false">
                    <button 
                        @click="openNotifications = !openNotifications"
                        class="w-9 h-9 sm:w-10 sm:h-10 bg-[#F2EDE4] rounded-full flex items-center justify-center text-slate-600 hover:bg-stone-200 transition relative"
                        title="Admin notifications" aria-label="Admin notifications" :aria-expanded="openNotifications"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"></path></svg>
                        <span 
                            x-show="notificationCount > 0"
                            x-cloak
                            class="absolute -top-1 -right-1 bg-red-600 text-white text-[10px] font-black w-4 h-4 sm:w-5 sm:h-5 rounded-full flex items-center justify-center border-2 border-[#FDFBF7] shadow-sm animate-pulse"
                            x-text="notificationCount > 99 ? '99+' : notificationCount"
                        ></span>
                    </button>

                    <!-- Dropdown Menu -->
                    <div 
                        x-show="openNotifications" 
                        x-cloak
                        x-transition:enter="transition ease-out duration-150"
                        x-transition:enter-start="opacity-0 scale-95"
                        x-transition:enter-end="opacity-100 scale-100"
                        x-transition:leave="transition ease-in duration-100"
                        x-transition:leave-start="opacity-100 scale-100"
                        x-transition:leave-end="opacity-0 scale-95"
                        class="absolute right-0 mt-2.5 w-72 sm:w-80 md:w-96 bg-white rounded-2xl shadow-2xl border border-stone-200/90 py-3 z-50 overflow-hidden"
                    >
                        <div class="px-4 pb-2.5 border-b border-stone-100 flex items-center justify-between">
                            <div>
                                <h4 class="text-xs font-bold text-slate-900">Notifications</h4>
                                <p class="text-[11px] text-slate-400">Verifications and reports requiring review</p>
                            </div>
                            <div class="flex items-center space-x-1.5">
                                <span 
                                    class="text-[11px] font-bold px-2 py-0.5 rounded-full"
                                    :class="notificationCount > 0 ? 'bg-red-50 text-red-600' : 'bg-emerald-50 text-emerald-600'"
                                    x-text="notificationCount > 0 ? notificationCount + ' Pending' : 'All Clear'"
                                ></span>
                            </div>
                        </div>

                        <!-- Notification Items Container -->
                        <div class="max-h-80 overflow-y-auto divide-y border-stone-100">
                            <template x-if="notificationItems.length === 0">
                                <div class="py-8 text-center text-slate-400 px-4">
                                    <svg class="w-8 h-8 mx-auto text-emerald-500 mb-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                    <p class="text-xs font-bold text-slate-800">Nothing pending</p>
                                    <p class="text-[11px] text-slate-400 mt-0.5">No verification approvals or safety reports need review.</p>
                                </div>
                            </template>

                            <template x-for="item in notificationItems" :key="item.key">
                                <a :href="item.url" class="p-3.5 hover:bg-red-50/50 transition flex items-start space-x-3 block">
                                    <div class="w-8 h-8 rounded-xl bg-red-100 text-red-600 flex items-center justify-center flex-shrink-0">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="item.kind === 'verification' ? 'M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z' : 'M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z'"></path></svg>
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <div class="flex items-center justify-between">
                                            <p class="text-xs font-bold text-slate-900 truncate" x-text="item.title"></p>
                                            <span class="text-[10px] text-slate-400" x-text="item.created_at_human"></span>
                                        </div>
                                        <p class="text-[11px] text-slate-500 truncate mt-0.5">
                                             <span class="font-semibold text-slate-700" x-text="item.name"></span>
                                            <span class="block text-[10px] mt-1" x-text="item.detail"></span>
                                        </p>
                                    </div>
                                </a>
                            </template>
                        </div>
                        <div class="border-t border-stone-100 px-4 pt-3 mt-2 flex items-center justify-between gap-3 text-[11px] font-bold text-red-700">
                            <a href="{{ route('admin.verification', ['status' => 'pending']) }}">Approvals (<span x-text="verificationCount"></span>)</a>
                            <a href="{{ route('admin.reports') }}">Reports (<span x-text="pendingCount"></span>)</a>
                        </div>
                    </div>
                </div>

                <div class="sr-only" aria-live="polite" x-text="verificationCount + ' users awaiting verification approval'"></div>
                <a href="{{ route('admin.account') }}" aria-label="Open your admin account" title="{{ auth('admin')->user()?->name ?: 'Admin account' }}" class="w-9 h-9 sm:w-10 sm:h-10 bg-slate-900 text-white rounded-full flex items-center justify-center font-bold text-xs tracking-wider flex-shrink-0 hover:bg-red-700 transition">
                    {{ mb_strtoupper(mb_substr(auth('admin')->user()?->name ?: 'Admin', 0, 1)) }}
                </a>
            </div>
        </header>

        <!-- Page Content -->
        <main class="flex-1 p-3.5 sm:p-5 md:p-6 lg:p-8 pb-20 md:pb-8 overflow-y-auto min-w-0">
            {{ $slot }}
        </main>

        <!-- Mobile Bottom Navigation Bar (Phone Only) -->
        <nav class="md:hidden fixed bottom-0 left-0 right-0 bg-[#FDFBF7]/95 backdrop-blur-md border-t border-stone-200/80 px-2 py-1.5 flex items-center justify-around z-40 shadow-lg">
            <!-- 1. Overview -->
            <a href="{{ route('admin.dashboard') }}" class="flex flex-col items-center py-1 px-2.5 rounded-xl text-center transition {{ request()->routeIs('admin.dashboard') ? 'text-red-700 font-bold' : 'text-slate-500 hover:text-slate-800' }}">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"></path></svg>
                <span class="text-[10px] mt-0.5">Overview</span>
            </a>

            <!-- 2. Messages -->
            <a href="{{ route('admin.messages') }}" class="flex flex-col items-center py-1 px-2.5 rounded-xl text-center transition {{ request()->routeIs('admin.messages*') ? 'text-red-700 font-bold' : 'text-slate-500 hover:text-slate-800' }}">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"></path></svg>
                <span class="text-[10px] mt-0.5">Messages</span>
            </a>

            <!-- 3. Verifications -->
            <a href="{{ route('admin.verification') }}" class="flex flex-col items-center py-1 px-2.5 rounded-xl text-center transition {{ request()->routeIs('admin.verification') ? 'text-red-700 font-bold' : 'text-slate-500 hover:text-slate-800' }}">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"></path></svg>
                <span class="text-[10px] mt-0.5">Verify</span>
            </a>

            <!-- 4. Reports -->
            <a href="{{ route('admin.reports') }}" class="flex flex-col items-center py-1 px-2.5 rounded-xl text-center relative transition {{ request()->routeIs('admin.reports*') ? 'text-red-700 font-bold' : 'text-slate-500 hover:text-slate-800' }}">
                <div class="relative">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M3 14h18m-9-4v8m-7 0h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path></svg>
                    <span 
                        x-show="pendingCount > 0" 
                        x-cloak 
                        x-text="pendingCount" 
                        class="absolute -top-1 -right-2 bg-red-600 text-white text-[9px] font-black px-1.5 py-0.2 rounded-full"
                    ></span>
                </div>
                <span class="text-[10px] mt-0.5">Reports</span>
            </a>

            <!-- 5. Menu Button (Triggers Drawer) -->
            <button @click="sidebarOpen = true" class="flex flex-col items-center py-1 px-2.5 rounded-xl text-center text-slate-500 hover:text-slate-800 transition">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path></svg>
                <span class="text-[10px] mt-0.5">Menu</span>
            </button>
        </nav>
    </div>


</body>
</html>
