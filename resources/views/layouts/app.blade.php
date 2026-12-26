<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0, user-scalable=yes">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="SIMPAN WA adalah sistem pengelolaan percakapan WhatsApp dan asistensi AI untuk Pelayanan Statistik Terpadu BPS Provinsi Kepulauan Bangka Belitung.">
    <meta name="theme-color" content="#075985">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">

    <title>SIMPAN WA | BPS Provinsi Kepulauan Bangka Belitung</title>

    <!-- Favicon -->
    <link rel="icon" type="image/png" href="{{ asset('logo.png') }}">
    <link rel="shortcut icon" type="image/png" href="{{ asset('logo.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('logo.png') }}">

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    @stack('head')
</head>
<body class="service-desk h-full font-sans antialiased text-ink bg-canvas selection:bg-bps/10 selection:text-bps overflow-x-hidden" x-data="sidebarCollapsed()" @keydown.escape.window="mobileOpen = false">
<a href="#page-content" class="skip-link">Lewati navigasi</a>
<button x-show="mobileOpen" x-cloak @click="mobileOpen = false" class="sidebar-backdrop" tabindex="-1" aria-label="Tutup navigasi"></button>

<!-- Sidebar -->
<aside id="sidebar" :inert="mobileViewport && !mobileOpen"
       class="fixed inset-y-0 left-0 z-50 transition-all duration-300 ease-out" 
       :class="{ 
         'collapsed': collapsed && !mobileOpen,
         '-translate-x-full md:translate-x-0': !mobileOpen 
       }">
    @include('partials.sidebar')
</aside>

<!-- Main Content -->
<div id="main-content" 
     class="min-h-screen flex flex-col transition-all duration-300 ease-out"
     :class="{ 
         'collapsed': collapsed,
         'mobile-sidebar-open': mobileOpen 
     }">

    <!-- Header with Hamburger -->
    <header id="top-header" class="sticky top-0 z-40">
        <div class="flex items-center justify-between gap-1 px-3 py-2.5 bg-white border-b border-border sm:px-4 md:hidden">
            <div class="flex items-center gap-1 sm:gap-2 min-w-0">
                <!-- Hamburger Button -->
                <button @click="mobileOpen = !mobileOpen" 
                        class="w-9 h-9 flex items-center justify-center rounded-lg hover:bg-slate-100 transition flex-shrink-0"
                        id="mobile-menu-toggle" aria-label="Buka navigasi" aria-controls="sidebar" :aria-expanded="mobileOpen.toString()">
                    <svg class="w-5 h-5 text-slate-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" 
                              x-show="!mobileOpen"
                              d="M4 6h16M4 12h16M4 18h16"/>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                              x-show="mobileOpen"
                              d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
                
                <!-- Mobile Page Title -->
                <div class="flex items-center gap-1.5 min-w-0">
                    <h1 class="font-bold text-sm sm:text-base text-slate-800 truncate">@yield('title', 'Dashboard')</h1>
                </div>
            </div>

            <!-- Mobile User Info (Right Side) -->
            <div class="flex items-center gap-1 sm:gap-2 flex-shrink-0">
                @include('partials.theme-toggle', ['compact' => true])
                @php
                    $user = auth()->user();
                @endphp
                
                {{-- WA Status Badge --}}
                @if(request()->routeIs('chat', 'chat.show', 'tts', 'whatsapp'))
                <div id="mobile-wa-status"
                     class="flex items-center gap-1 px-2 py-1 rounded-lg bg-slate-100 border border-slate-200 text-[10px] sm:text-xs font-semibold text-slate-600">
                    <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                    <span class="hidden sm:inline">Terputus</span>
                </div>
                @endif

                {{-- User Avatar --}}
                <div class="flex items-center gap-1">
                    <div class="user-avatar w-8 h-8 sm:w-9 sm:h-9 rounded-lg flex items-center justify-center font-bold text-xs sm:text-sm">
                        {{ strtoupper(substr($user->nama, 0, 1)) }}
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Desktop Navbar: Direct flex children of #top-header -->
        @include('partials.navbar')
    </header>

    <!-- Page Content -->
    <main id="page-content" tabindex="-1" class="flex-1 p-3 sm:p-6 md:p-8">
        @yield('content')
    </main>

    <!-- Footer -->
    <footer class="px-3 sm:px-6 md:px-8 py-3 sm:py-4 border-t border-border bg-surface">
        <div class="flex flex-col sm:flex-row justify-between items-center gap-2 sm:gap-3 text-[10px] sm:text-xs text-text-muted">
            <p class="text-center sm:text-left">
                © 2026 <strong class="text-text-title">SIMPAN WA</strong> — BPS Provinsi Kepulauan Bangka Belitung
            </p>
            <div class="flex items-center gap-3 sm:gap-4">
                <a href="https://github.com/Candra261105/simpan-wa#readme" target="_blank" rel="noopener noreferrer" class="text-bps hover:underline font-medium">Panduan aplikasi</a>
                <span class="text-border hidden sm:inline">•</span>
                <a href="https://pst.bps.go.id/" target="_blank" rel="noopener noreferrer" class="text-bps hover:underline font-medium">Layanan PST BPS</a>
            </div>
        </div>
    </footer>
</div>

<!-- Toast Container -->
<div id="toast-container"></div>

<script>
    window.isWaLivePage = function () {
        return /^\/(chat|tts|whatsapp)(\/|$)/.test(window.location.pathname);
    };

    document.addEventListener('DOMContentLoaded', function () {
        const interval = {{ config('services.notif_poll_interval', 10) }};
        if (window.isWaLivePage()) {
            startNotifPolling(interval);
        }
        
        // Status WA hanya dipanggil di halaman Dokumentasi Chat, TTS, dan WhatsApp.
        async function updateMobileWaStatus() {
            if (!window.isWaLivePage()) return;
            try {
                const r = await fetch('/api/whatsapp/status');
                const data = await r.json();
                const mobileDot = document.getElementById('mobile-wa-status');
                if (!mobileDot) return;
                
                if (data.connected) {
                    mobileDot.innerHTML = '<span class="w-1.5 h-1.5 rounded-full bg-green-500"></span><span class="hidden sm:inline">Terhubung</span>';
                    mobileDot.className = 'flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-green-50 border border-green-200 text-xs font-semibold text-green-700';
                } else {
                    mobileDot.innerHTML = '<span class="w-1.5 h-1.5 rounded-full bg-red-400"></span><span class="hidden sm:inline">Terputus</span>';
                    mobileDot.className = 'flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-red-50 border border-red-200 text-xs font-semibold text-red-600';
                }
            } catch (e) {}
        }
        updateMobileWaStatus();
        if (window.isWaLivePage()) {
            setInterval(updateMobileWaStatus, 30000);
        }
    });
</script>

@stack('scripts')

</body>
</html>
