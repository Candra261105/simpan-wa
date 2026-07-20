@extends('layouts.app')

@section('content')
<div x-data="aiLifecycle()" class="p-6 max-w-7xl mx-auto">
    {{-- Header --}}
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-xl font-bold text-gray-900 dark:text-white">AI Lifecycle</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Monitoring sistem AI yang terus belajar dan berkembang</p>
        </div>
        <div class="flex items-center gap-3">
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-medium"
                :class="heartbeatAlive ? 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400' : 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-400'">
                <span class="w-2 h-2 rounded-full"
                    :class="heartbeatAlive ? 'bg-green-500 animate-pulse' : 'bg-gray-400'"></span>
                <span x-text="heartbeatAlive ? 'HIDUP' : 'TIDAK AKTIF'"></span>
            </span>
            <button onclick="location.reload()"
                class="px-3 py-1.5 text-xs font-medium text-gray-600 bg-white border border-gray-200 rounded-lg hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-300 dark:border-gray-700">
                Segarkan
            </button>
        </div>
    </div>

    {{-- Stats Grid --}}
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Knowledge Base</p>
                    <p class="text-2xl font-bold text-gray-900 dark:text-white mt-1">{{ number_format($vital['growth']['knowledge_items_total'] ?? 0) }}</p>
                </div>
                <div class="w-10 h-10 rounded-lg bg-blue-100 dark:bg-blue-900/30 flex items-center justify-center">
                    <svg class="w-5 h-5 text-blue-600 dark:text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>
                </div>
            </div>
        </div>

        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Konteks Ter-cache</p>
                    <p class="text-2xl font-bold text-gray-900 dark:text-white mt-1">{{ number_format($vital['growth']['unique_contexts_cached'] ?? 0) }}</p>
                </div>
                <div class="w-10 h-10 rounded-lg bg-purple-100 dark:bg-purple-900/30 flex items-center justify-center">
                    <svg class="w-5 h-5 text-purple-600 dark:text-purple-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                </div>
            </div>
        </div>

        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Akurasi</p>
                    <p class="text-2xl font-bold text-gray-900 dark:text-white mt-1">{{ $vital['accuracy']['overall_accuracy'] ?? 0 }}%</p>
                </div>
                <div class="w-10 h-10 rounded-lg bg-green-100 dark:bg-green-900/30 flex items-center justify-center">
                    <svg class="w-5 h-5 text-green-600 dark:text-green-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>
            </div>
        </div>

        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Feedback Masuk</p>
                    <p class="text-2xl font-bold text-gray-900 dark:text-white mt-1">{{ number_format($vital['growth']['total_feedback_received'] ?? 0) }}</p>
                </div>
                <div class="w-10 h-10 rounded-lg bg-amber-100 dark:bg-amber-900/30 flex items-center justify-center">
                    <svg class="w-5 h-5 text-amber-600 dark:text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 8h10M7 12h4m1 8l-4-4H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-3l-4 4z"/></svg>
                </div>
            </div>
        </div>
    </div>

    {{-- Tuning Parameters --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4">
            <h3 class="text-sm font-semibold text-gray-900 dark:text-white mb-3">Threshold Matching</h3>
            <div class="space-y-3">
                <div>
                    <div class="flex justify-between text-xs text-gray-500 dark:text-gray-400 mb-1">
                        <span>Level 3 (Tahun+Topik+Lokasi)</span>
                        <span class="font-mono">{{ number_format($params['level3'] ?? 0.85, 2) }}</span>
                    </div>
                    <div class="w-full bg-gray-200 dark:bg-gray-700 rounded-full h-1.5">
                        <div class="bg-blue-500 h-1.5 rounded-full" style="width: {{ ($params['level3'] ?? 0.85) * 100 }}%"></div>
                    </div>
                </div>
                <div>
                    <div class="flex justify-between text-xs text-gray-500 dark:text-gray-400 mb-1">
                        <span>Level 2 (Topik+Tahun/Lokasi)</span>
                        <span class="font-mono">{{ number_format($params['level2'] ?? 0.65, 2) }}</span>
                    </div>
                    <div class="w-full bg-gray-200 dark:bg-gray-700 rounded-full h-1.5">
                        <div class="bg-indigo-500 h-1.5 rounded-full" style="width: {{ ($params['level2'] ?? 0.65) * 100 }}%"></div>
                    </div>
                </div>
                <div>
                    <div class="flex justify-between text-xs text-gray-500 dark:text-gray-400 mb-1">
                        <span>Level 1 (Topik Inti)</span>
                        <span class="font-mono">{{ number_format($params['level1'] ?? 0.40, 2) }}</span>
                    </div>
                    <div class="w-full bg-gray-200 dark:bg-gray-700 rounded-full h-1.5">
                        <div class="bg-teal-500 h-1.5 rounded-full" style="width: {{ ($params['level1'] ?? 0.40) * 100 }}%"></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4 lg:col-span-2">
            <h3 class="text-sm font-semibold text-gray-900 dark:text-white mb-3">Knowledge Base per Kategori</h3>
            @if(!empty($vital['knowledge']['by_category']))
            <div class="space-y-2">
                @foreach($vital['knowledge']['by_category'] as $category => $count)
                <div class="flex items-center justify-between text-xs">
                    <span class="text-gray-600 dark:text-gray-400 truncate">{{ $category ?: 'Tanpa Kategori' }}</span>
                    <div class="flex items-center gap-2">
                        <div class="w-32 bg-gray-200 dark:bg-gray-700 rounded-full h-1.5">
                            <div class="bg-bps h-1.5 rounded-full"
                                style="width: {{ $count / max(max($vital['knowledge']['by_category']), 1) * 100 }}%">
                            </div>
                        </div>
                        <span class="font-mono text-gray-900 dark:text-white w-8 text-right">{{ $count }}</span>
                    </div>
                </div>
                @endforeach
            </div>
            @else
            <p class="text-xs text-gray-400 dark:text-gray-500 italic">Belum ada data kategori</p>
            @endif
        </div>
    </div>

    {{-- Gaps & Accuracy --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4">
            <h3 class="text-sm font-semibold text-gray-900 dark:text-white mb-3">Kesenjangan Pengetahuan</h3>
            @if(!empty($gaps))
            <div class="space-y-2 max-h-64 overflow-y-auto">
                @foreach($gaps as $gap)
                <div class="flex items-start gap-2 p-2 rounded-lg bg-red-50 dark:bg-red-900/10">
                    <span class="text-xs px-1.5 py-0.5 rounded font-medium
                        {{ $gap['type'] === 'low_accuracy' ? 'bg-red-200 text-red-700 dark:bg-red-800 dark:text-red-300' : 'bg-amber-200 text-amber-700 dark:bg-amber-800 dark:text-amber-300' }}">
                        {{ $gap['type'] === 'low_accuracy' ? 'AKURASI RENDAH' : 'TOPIK HILANG' }}
                    </span>
                    <div class="text-xs text-gray-600 dark:text-gray-400">
                        @if($gap['type'] === 'low_accuracy')
                        <span class="font-medium text-gray-900 dark:text-white">{{ $gap['skill'] }}</span> — {{ $gap['accuracy'] }}% ({{ $gap['total_rated'] }} feedback)
                        @else
                        <span class="text-gray-900 dark:text-white">{{ $gap['question'] }}</span>
                        <span class="block text-gray-400">Frekuensi: {{ $gap['frequency'] }}x</span>
                        @endif
                    </div>
                </div>
                @endforeach
            </div>
            @else
            <div class="flex items-center justify-center h-32 text-xs text-gray-400 dark:text-gray-500 italic">
                <span>Belum ada data — sistem masih belajar</span>
            </div>
            @endif
        </div>

        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4">
            <h3 class="text-sm font-semibold text-gray-900 dark:text-white mb-3">Riwayat Pembelajaran</h3>
            @php
                $growth = $vital['learning_curve'] ?? [];
                $knowledgeGrowth = $growth['knowledge_growth'] ?? [];
            @endphp
            @if(!empty($knowledgeGrowth))
            <div class="space-y-2 max-h-64 overflow-y-auto">
                @foreach($knowledgeGrowth as $date => $count)
                <div class="flex items-center justify-between text-xs py-1 border-b border-gray-100 dark:border-gray-700 last:border-0">
                    <span class="text-gray-600 dark:text-gray-400">{{ \Carbon\Carbon::parse($date)->translatedFormat('d M') }}</span>
                    <span class="font-mono text-gray-900 dark:text-white">+{{ $count }} pengetahuan baru</span>
                </div>
                @endforeach
            </div>
            @else
            <div class="flex items-center justify-center h-32 text-xs text-gray-400 dark:text-gray-500 italic">
                <span>Belum ada data pembelajaran</span>
            </div>
            @endif
        </div>
    </div>

    {{-- Activity --}}
    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4">
        <h3 class="text-sm font-semibold text-gray-900 dark:text-white mb-3">Aktivitas 24 Jam Terakhir</h3>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 text-center">
            <div>
                <p class="text-lg font-bold text-gray-900 dark:text-white">{{ number_format($vital['activity']['inbound_today'] ?? 0) }}</p>
                <p class="text-xs text-gray-500 dark:text-gray-400">Pesan Masuk</p>
            </div>
            <div>
                <p class="text-lg font-bold text-gray-900 dark:text-white">{{ number_format($vital['activity']['outbound_today'] ?? 0) }}</p>
                <p class="text-xs text-gray-500 dark:text-gray-400">Pesan Keluar</p>
            </div>
            <div>
                <p class="text-lg font-bold text-gray-900 dark:text-white">{{ number_format($vital['activity']['contexts_cached_last_24h'] ?? 0) }}</p>
                <p class="text-xs text-gray-500 dark:text-gray-400">Konteks Di-cache</p>
            </div>
            <div>
                <p class="text-lg font-bold text-gray-900 dark:text-white">{{ number_format($vital['activity']['feedback_last_24h'] ?? 0) }}</p>
                <p class="text-xs text-gray-500 dark:text-gray-400">Feedback</p>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('aiLifecycle', () => ({
            heartbeatAlive: {{ ($vital['last_heartbeat']['is_alive'] ?? false) ? 'true' : 'false' }},
            init() {
                setInterval(async () => {
                    try {
                        const res = await fetch('{{ route("api.ai.lifecycle.vital") }}');
                        const json = await res.json();
                        this.heartbeatAlive = json?.data?.last_heartbeat?.is_alive ?? false;
                    } catch(e) {}
                }, 30000);
            },
        }));
    });
</script>
@endpush
