{{-- Topbar / Navbar partial — TailAdmin style --}}
@php
    $user  = auth()->user();
    $title = [
        'dashboard'  => 'Dashboard',
        'chat'       => 'Dokumentasi Chat',
        'chat.show'  => 'Detail Percakapan',
        'auto-reply' => 'Respon Otomatis',
        'whatsapp'   => 'WhatsApp',
        'laporan'    => 'Laporan',
        'analisis'   => 'Analisis Lanjutan',
        'faq'        => 'Analisis Lanjutan',
        'monitoring' => 'Monitoring',
        'bot-chat'   => 'Bot Chat AI',
        'tts'        => 'Text-to-Speech',
        'users'      => 'Manajemen User',
        'roles'      => 'Hak Akses',
        'ai-settings'=> 'Pengaturan AI',
    ][request()->route()->getName()] ?? 'SIMPAN WA';
@endphp

{{-- Navbar content inside #top-header wrapper --}}
{{-- Left side --}}
<div class="hidden md:flex items-center gap-3">
    {{-- Desktop toggle --}}
    <button @click="toggle()"
            class="w-10 h-10 rounded-xl flex items-center justify-center text-[--text-body] hover:bg-[--surface-2] transition-all active:scale-95">
        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
        </svg>
    </button>

    {{-- Page title --}}
    <div>
        <h1 class="text-base font-700 text-[--text-title] tracking-tight font-semibold">{{ $title }}</h1>
    </div>
</div>

{{-- Right side --}}
<div class="hidden md:flex items-center gap-3">

    {{-- WA Status pill --}}
    <button type="button" @click="$store.theme.toggle()" class="btn btn-ghost btn-sm" aria-label="Ganti tema terang atau gelap">◐ Tema</button>
    <div id="wa-status-dot"
         class="hidden sm:flex items-center gap-2 px-3 py-2 rounded-xl bg-[--surface-2] border border-[--border] text-xs font-semibold text-[--text-muted] transition-all">
        <span class="w-2 h-2 rounded-full bg-[--border]"></span>
        <span>WhatsApp</span>
    </div>

    {{-- AI Operations badge --}}
    <div id="ai-ops-badge"
         class="hidden sm:flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl bg-[--surface-2] border border-[--border] text-xs font-semibold text-[--text-muted] transition-all cursor-pointer"
         onclick="window.location.href='{{ route('bot-chat') }}'" title="Klik untuk lihat detail">
        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M9.75 3.104v5.714a2.25 2.25 0 01-.659 1.591L5 14.5M9.75 3.104c-.251.023-.501.05-.75.082m.75-.082a24.301 24.301 0 014.5 0m0 0v5.714c0 .597.237 1.17.659 1.591L19.8 15.3M14.25 3.104c.251.023.501.05.75.082M19.8 15.3l-1.57.393A9.065 9.065 0 0112 15a9.065 9.065 0 00-6.23.693L5 14.5m14.8.8l1.402 1.402c1.232 1.232.65 3.318-1.067 3.611A48.309 48.309 0 0112 21c-2.773 0-5.491-.235-8.135-.687-1.718-.293-2.3-2.379-1.067-3.61L5 14.5"/>
        </svg>
        <span id="ai-ops-count" class="text-[10px]">AI</span>
        <span id="ai-ops-pending" class="hidden w-2 h-2 rounded-full bg-amber-400 animate-pulse"></span>
    </div>

    {{-- Notification bell --}}
    <div id="notif-dot"
         class="hidden w-10 h-10 rounded-xl bg-[--surface-2] border border-[--border] items-center justify-center relative cursor-pointer hover:bg-[--brand-soft] hover:border-[--brand] transition-all"
         onclick="document.location.href='{{ route('chat') }}'">
        <svg class="w-5 h-5 text-[--text-body]" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
        </svg>
        <span id="notif-count"
              class="absolute -top-1.5 -right-1.5 w-5 h-5 bg-[--danger] text-white text-[10px] rounded-full items-center justify-center font-bold shadow-lg border-2 border-white hidden">
            0
        </span>
    </div>

    {{-- User menu --}}
    <div class="flex items-center gap-3 pl-3 border-l border-[--border]">
        <div class="text-right hidden sm:block">
            <div class="text-[13px] font-semibold text-[--text-title] leading-tight">{{ $user->nama }}</div>
            <div class="text-[11px] text-[--text-muted] uppercase tracking-wider font-medium mt-0.5">
                {{ str_replace('_', ' ', $user->role) }}
            </div>
            @if($user->region_code)
            <div style="
                display: inline-flex;
                align-items: center;
                gap: 3px;
                margin-top: 3px;
                background: rgba(60,80,224,0.08);
                color: #3c50e0;
                border: 1px solid rgba(60,80,224,0.18);
                border-radius: 4px;
                padding: 1px 6px;
                font-size: 10px;
                font-weight: 700;
                letter-spacing: 0.05em;
                font-family: monospace;
            ">
                <svg style="width:8px;height:8px" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                </svg>
                {{ $user->region_code }}
            </div>
            @endif
        </div>
        <div class="w-10 h-10 rounded-xl flex items-center justify-center font-bold text-sm text-white shadow-md"
             style="background: linear-gradient(135deg, var(--brand), var(--brand-light))">
            {{ strtoupper(substr($user->nama, 0, 1)) }}
        </div>
    </div>
</div>
{{-- End Right side --}}

@once
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    async function checkWaStatus() {
        if (!window.isWaLivePage?.()) return;
        try {
            const r    = await apiFetch('/api/whatsapp/status');
            const data = await r.json();
            const dot  = document.getElementById('wa-status-dot');
            if (!dot) return;
            if (data.connected) {
                dot.innerHTML = '<span class="w-2 h-2 rounded-full bg-green-500"></span><span>Terhubung</span>';
                dot.className = 'hidden sm:flex items-center gap-2 px-3 py-2 rounded-xl bg-green-50 border border-green-200 text-xs font-semibold text-green-700 transition-all';
            } else {
                dot.innerHTML = '<span class="w-2 h-2 rounded-full bg-red-400"></span><span>Terputus</span>';
                dot.className = 'hidden sm:flex items-center gap-2 px-3 py-2 rounded-xl bg-red-50 border border-red-200 text-xs font-semibold text-red-600 transition-all';
            }
        } catch (e) {}
    }
    if (window.isWaLivePage?.()) {
        checkWaStatus();
        setInterval(checkWaStatus, 30000);
    }

    document.addEventListener('new-chat', function () {
        const dot   = document.getElementById('notif-dot');
        const count = document.getElementById('notif-count');
        if (!dot || !count) return;
        dot.classList.remove('hidden');
        dot.classList.add('flex');
        const n = (parseInt(count.textContent) || 0) + 1;
        count.textContent = n > 9 ? '9+' : n;
        count.classList.remove('hidden');
        count.classList.add('flex');
    });

    // ── AI Operations Status Polling ───────────────────────────────
    async function checkAiOps() {
        const badge = document.getElementById('ai-ops-badge');
        const count = document.getElementById('ai-ops-count');
        const pending = document.getElementById('ai-ops-pending');
        if (!badge || !count || !pending) return;
        try {
            const r = await fetch('/api/ai/operations?type=chatbot');
            if (!r.ok) return;
            const data = await r.json();
            if (!data.success || !data.operations) return;
            const running = data.operations.filter(o => o.status === 'pending' || o.status === 'running');
            const recent = data.operations.filter(o => o.status === 'completed' || o.status === 'failed');
            if (running.length > 0) {
                count.textContent = running.length;
                pending.classList.remove('hidden');
                badge.classList.add('bg-amber-50', 'border-amber-200', 'text-amber-700');
                badge.classList.remove('bg-[--surface-2]', 'border-[--border]', 'text-[--text-muted]');
            } else {
                pending.classList.add('hidden');
                count.textContent = recent.length ? 'AI' : 'AI';
                badge.classList.remove('bg-amber-50', 'border-amber-200', 'text-amber-700');
                badge.classList.add('bg-[--surface-2]', 'border-[--border]', 'text-[--text-muted]');
            }
        } catch (e) {}
    }
    checkAiOps();
    setInterval(checkAiOps, 10000);
});
</script>
@endpush
@endonce
