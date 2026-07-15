@extends('layouts.app')
@section('title', 'Manajemen User & Audit Logs')

@section('content')
<div x-data="usersPage()" x-init="init()">

    <div class="flex items-center justify-between mb-5">
        <div>
            <p class="text-sm text-slate-500">Kelola akun dan wilayah, serta pantau aktivitas dan riwayat login petugas</p>
        </div>
        <button x-show="activeTab === 'users'" @click="openModal()" class="btn btn-primary">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
            </svg>
            Tambah User
        </button>
    </div>

    {{-- Tabs Navigation --}}
    <div class="flex gap-4 border-b border-slate-200 mb-6">
        <button @click="activeTab = 'users'"
                :class="activeTab === 'users' ? 'border-bps-600 text-bps-600 font-semibold' : 'border-transparent text-slate-500 hover:text-slate-700'"
                class="py-2.5 px-2 text-sm border-b-2 transition flex items-center gap-2">
            👤 Daftar User
        </button>
        <button @click="activeTab = 'activities'"
                :class="activeTab === 'activities' ? 'border-bps-600 text-bps-600 font-semibold' : 'border-transparent text-slate-500 hover:text-slate-700'"
                class="py-2.5 px-2 text-sm border-b-2 transition flex items-center gap-2">
            📋 Aktivitas User
        </button>
        <button @click="activeTab = 'logins'"
                :class="activeTab === 'logins' ? 'border-bps-600 text-bps-600 font-semibold' : 'border-transparent text-slate-500 hover:text-slate-700'"
                class="py-2.5 px-2 text-sm border-b-2 transition flex items-center gap-2">
            🔑 Riwayat Login
        </button>
    </div>

    {{-- TAB 1: Daftar User --}}
    <div x-show="activeTab === 'users'">
        {{-- Filter --}}
        <div class="card p-4 mb-5">
            <div class="flex flex-wrap gap-3">
                <div class="relative flex-1 min-w-48">
                    <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                    <input type="text" x-model.debounce.400ms="search" placeholder="Cari nama atau username..."
                           class="input pl-9 text-sm">
                </div>
                <select x-model="filterRole" @change="load()" class="input text-sm w-auto">
                    <option value="">Semua Role</option>
                    <template x-for="opt in roleOptions" :key="opt.value">
                        <option :value="opt.value" x-text="roleLabel(opt.value, opt.scope)"></option>
                    </template>
                </select>
            </div>
        </div>

        {{-- Table --}}
        <div class="card overflow-hidden">
            <div class="overflow-x-auto -mx-3 sm:mx-0">
                <table class="data-table min-w-[600px] sm:min-w-full">
                    <thead>
                        <tr>
                            <th class="text-[10px] sm:text-xs whitespace-nowrap">Nama / Username</th>
                            <th class="text-[10px] sm:text-xs">Role</th>
                            <th class="text-[10px] sm:text-xs">Wilayah</th>
                            <th class="text-[10px] sm:text-xs hidden sm:table-cell">Kode</th>
                            <th class="text-[10px] sm:text-xs">Status</th>
                            <th class="text-[10px] sm:text-xs hidden sm:table-cell">Login Terakhir</th>
                            <th class="w-20 sm:w-28 text-[10px] sm:text-xs">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-if="loading">
                            <template x-for="i in 6" :key="i">
                                <tr><td colspan="7"><div class="h-5 bg-slate-100 rounded animate-pulse my-1"></div></td></tr>
                            </template>
                        </template>

                        <template x-if="!loading && users.length === 0">
                            <tr>
                                <td colspan="7" class="text-center py-8 sm:py-12">
                                    <div class="text-3xl sm:text-4xl mb-2 sm:mb-3">👤</div>
                                    <p class="text-slate-500 font-medium text-xs sm:text-sm">Tidak ada user ditemukan</p>
                                </td>
                            </tr>
                        </template>

                        <template x-for="u in users" :key="u.id">
                            <tr>
                                <td>
                                    <div class="flex items-center gap-1.5 sm:gap-2.5">
                                        <div class="w-7 h-7 sm:w-9 sm:h-9 rounded-lg sm:rounded-xl flex items-center justify-center flex-shrink-0" style="background: var(--brand-soft);">
                                            <span class="font-bold text-[10px] sm:text-sm" style="color: var(--brand)"
                                                  x-text="(u.nama || '?')[0].toUpperCase()"></span>
                                        </div>
                                        <div class="min-w-0">
                                            <div class="font-semibold text-xs sm:text-sm text-slate-800 truncate" x-text="u.nama"></div>
                                            <div class="text-[10px] sm:text-xs text-slate-400 font-mono truncate" x-text="'@' + u.username"></div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge text-[9px] sm:text-xs"
                                          :class="{
                                              'badge-blue':   u.role === 'admin_provinsi',
                                              'badge-teal':   u.role === 'admin_kabkota',
                                              'badge-gray':   u.role === 'petugas',
                                              'badge-purple': u.role.startsWith('koordinator'),
                                          }"
                                          x-text="roleLabel(u.role)">
                                    </span>
                                </td>
                                <td class="text-xs sm:text-sm text-slate-600 truncate max-w-[80px] sm:max-w-none" x-text="u.wilayah"></td>
                                <td class="hidden sm:table-cell">
                                    <template x-if="u.region_code">
                                        <span class="inline-flex items-center gap-1 px-1.5 sm:px-2 py-0.5 rounded text-[9px] sm:text-[11px] font-bold font-mono"
                                              style="background:rgba(60,80,224,0.09);color:#3c50e0;border:1px solid rgba(60,80,224,0.2)">
                                            <svg class="w-2 sm:w-2.5 h-2 sm:h-2.5 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                                            </svg>
                                            <span x-text="u.region_code"></span>
                                        </span>
                                    </template>
                                    <template x-if="!u.region_code">
                                        <span class="text-[10px] sm:text-xs text-slate-300 italic">—</span>
                                    </template>
                                </td>
                                <td>
                                    <button @click="toggleStatus(u)"
                                            :class="u.status === 'aktif' ? 'badge-green' : 'badge-red'"
                                            class="badge text-[9px] sm:text-xs cursor-pointer hover:opacity-80 transition whitespace-nowrap">
                                        <span x-text="u.status === 'aktif' ? '✓ Aktif' : '✕ Nonaktif'"></span>
                                    </button>
                                </td>
                                <td class="text-[10px] sm:text-xs text-slate-500 hidden sm:table-cell"
                                    x-text="u.last_login ? fmtDate(u.last_login) : 'Belum pernah login'"></td>
                                <td>
                                    <div class="flex gap-0.5 sm:gap-1">
                                        <button @click="openModal(u)" class="btn btn-ghost btn-icon !p-1 sm:!p-1.5" title="Edit">
                                            <svg class="w-3.5 h-3.5 sm:w-4 sm:h-4 text-blue-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                            </svg>
                                        </button>
                                        <button @click="viewActivity(u)" class="btn btn-ghost btn-icon !p-1 sm:!p-1.5" title="Keaktifan">
                                            <svg class="w-3.5 h-3.5 sm:w-4 sm:h-4 text-green-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2 2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                                            </svg>
                                        </button>
                                        <button @click="deleteUser(u)" class="btn btn-ghost btn-icon !p-1 sm:!p-1.5" title="Hapus">
                                            <svg class="w-3.5 h-3.5 sm:w-4 sm:h-4 text-red-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                            </svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- TAB 2: Aktivitas User --}}
    <div x-show="activeTab === 'activities'" style="display:none">
        {{-- Filter --}}
        <div class="card p-4 mb-5">
            <div class="relative">
                <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
                <input type="text" x-model.debounce.400ms="activitiesSearch" placeholder="Cari aktivitas atau nama user..."
                       class="input pl-9 text-sm">
            </div>
        </div>

        <div class="card overflow-hidden">
            <div class="overflow-x-auto -mx-3 sm:mx-0">
                <table class="data-table min-w-[600px] sm:min-w-full">
                    <thead>
                        <tr>
                            <th class="text-[10px] sm:text-xs whitespace-nowrap">Waktu</th>
                            <th class="text-[10px] sm:text-xs">User</th>
                            <th class="text-[10px] sm:text-xs hidden sm:table-cell">Wilayah</th>
                            <th class="text-[10px] sm:text-xs">Aktivitas</th>
                            <th class="text-[10px] sm:text-xs hidden md:table-cell">Detail</th>
                            <th class="text-[10px] sm:text-xs hidden md:table-cell">IP Address</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-if="activitiesLoading">
                            <template x-for="i in 6" :key="i">
                                <tr><td colspan="6"><div class="h-5 bg-slate-100 rounded animate-pulse my-1"></div></td></tr>
                            </template>
                        </template>

                        <template x-if="!activitiesLoading && activities.length === 0">
                            <tr>
                                <td colspan="6" class="text-center py-8 sm:py-12 text-slate-400 text-xs sm:text-sm">
                                    Tidak ada log aktivitas ditemukan
                                </td>
                            </tr>
                        </template>

                        <template x-for="act in activities" :key="act.id">
                            <tr>
                                <td class="text-[10px] sm:text-xs text-slate-500 font-mono whitespace-nowrap" x-text="fmtDate(act.created_at)"></td>
                                <td>
                                    <div class="font-semibold text-xs sm:text-sm text-slate-800 truncate max-w-[80px] sm:max-w-none" x-text="act.user?.nama || 'System'"></div>
                                    <div class="text-[10px] sm:text-xs text-slate-400 font-mono truncate" x-text="act.user ? '@' + act.user.username : ''"></div>
                                </td>
                                <td class="hidden sm:table-cell">
                                    <span class="badge badge-gray text-[9px] sm:text-xs" x-text="act.user?.wilayah || 'Umum'"></span>
                                </td>
                                <td>
                                    <span class="badge text-[9px] sm:text-xs whitespace-nowrap"
                                          :class="{
                                              'badge-blue': act.action === 'login',
                                              'badge-red': act.action === 'logout',
                                              'badge-green': act.action === 'tambah_user',
                                              'badge-teal': act.action === 'edit_user',
                                              'badge-purple': act.action === 'hapus_user',
                                              'badge-orange': act.action === 'toggle_status_user',
                                          }"
                                          x-text="act.action.replace(/_/g, ' ')">
                                    </span>
                                </td>
                                <td class="text-xs sm:text-sm text-slate-600 max-w-[80px] sm:max-w-xs truncate hidden md:table-cell" :title="act.detail" x-text="act.detail"></td>
                                <td class="text-[10px] sm:text-xs text-slate-500 font-mono hidden md:table-cell" x-text="act.ip_address || '-'"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            {{-- Pagination Activities --}}
            <div x-show="activitiesTotalPages > 1" class="flex flex-col sm:flex-row items-center justify-between gap-2 p-3 sm:p-4 border-t border-slate-100 bg-slate-50/50">
                <button @click="if(activitiesPage > 1) { activitiesPage--; loadActivities(); }"
                        :disabled="activitiesPage === 1"
                        class="btn btn-outline btn-sm text-xs">
                    Sebelumnya
                </button>
                <span class="text-[10px] sm:text-xs text-slate-500">
                    Halaman <span class="font-semibold" x-text="activitiesPage"></span> dari <span class="font-semibold" x-text="activitiesTotalPages"></span>
                </span>
                <button @click="if(activitiesPage < activitiesTotalPages) { activitiesPage++; loadActivities(); }"
                        :disabled="activitiesPage === activitiesTotalPages"
                        class="btn btn-outline btn-sm text-xs">
                    Selanjutnya
                </button>
            </div>
        </div>
    </div>

    {{-- TAB 3: Riwayat Login --}}
    <div x-show="activeTab === 'logins'" style="display:none">
        {{-- Filter --}}
        <div class="card p-4 mb-5">
            <div class="relative">
                <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
                <input type="text" x-model.debounce.400ms="loginLogsSearch" placeholder="Cari IP address atau nama user..."
                       class="input pl-9 text-sm">
            </div>
        </div>

        <div class="card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>User</th>
                            <th>Wilayah</th>
                            <th>Login</th>
                            <th>Logout</th>
                            <th>Durasi Sesi</th>
                            <th>IP Address</th>
                            <th>Device / Agent</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-if="loginLogsLoading">
                            <template x-for="i in 6" :key="i">
                                <tr><td colspan="7"><div class="h-5 bg-slate-100 rounded animate-pulse my-1"></div></td></tr>
                            </template>
                        </template>

                        <template x-if="!loginLogsLoading && loginLogs.length === 0">
                            <tr>
                                <td colspan="7" class="text-center py-12 text-slate-400 text-sm">
                                    Tidak ada riwayat login ditemukan
                                </td>
                            </tr>
                        </template>

                        <template x-for="log in loginLogs" :key="log.id">
                            <tr>
                                <td>
                                    <div class="font-semibold text-sm text-slate-800" x-text="log.user?.nama || 'Unknown'"></div>
                                    <div class="text-xs text-slate-400 font-mono" x-text="log.user ? '@' + log.user.username : ''"></div>
                                </td>
                                <td>
                                    <span class="badge badge-teal text-xs" x-text="log.user?.wilayah || '-'"></span>
                                </td>
                                <td class="text-xs text-slate-500 font-mono" x-text="fmtDate(log.login_at)"></td>
                                <td class="text-xs text-slate-500 font-mono" x-text="log.logout_at ? fmtDate(log.logout_at) : 'Masih Aktif'"></td>
                                <td class="text-xs text-slate-600 font-medium">
                                    <span x-text="log.logout_at ? getDuration(log.login_at, log.logout_at) : 'Aktif'"></span>
                                </td>
                                <td class="text-xs text-slate-500 font-mono" x-text="log.ip_address || '-'"></td>
                                <td class="text-xs text-slate-400 max-w-xs truncate" :title="log.user_agent" x-text="log.user_agent || '-'"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            {{-- Pagination Login Logs --}}
            <div x-show="loginLogsTotalPages > 1" class="flex items-center justify-between p-4 border-t border-slate-100 bg-slate-50/50">
                <button @click="if(loginLogsPage > 1) { loginLogsPage--; loadLogins(); }"
                        :disabled="loginLogsPage === 1"
                        class="btn btn-outline btn-sm">
                    Sebelumnya
                </button>
                <span class="text-xs text-slate-500">
                    Halaman <span class="font-semibold" x-text="loginLogsPage"></span> dari <span class="font-semibold" x-text="loginLogsTotalPages"></span>
                </span>
                <button @click="if(loginLogsPage < loginLogsTotalPages) { loginLogsPage++; loadLogins(); }"
                        :disabled="loginLogsPage === loginLogsTotalPages"
                        class="btn btn-outline btn-sm">
                    Selanjutnya
                </button>
            </div>
        </div>
    </div>

    {{-- ── Modal Keaktifan User --}}
    <div x-show="activityUser" class="modal-overlay" @click.self="activityUser = null" style="display:none">
        <div class="modal-box max-w-md">
            <div class="modal-header">
                <h3 class="font-bold text-slate-800 font-display">
                    Keaktifan — <span x-text="activityUser?.nama"></span>
                </h3>
                <button @click="activityUser = null" class="btn btn-ghost btn-icon">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div class="p-6">
                <div x-show="activityLoading" class="flex justify-center py-8">
                    <div class="spinner"></div>
                </div>
                <div x-show="!activityLoading && activityData">
                    <div class="grid grid-cols-2 gap-4 mb-4">
                        <div class="bg-blue-50 rounded-xl p-4 text-center">
                            <p class="text-2xl font-bold text-blue-700" x-text="fmtNum(activityData?.total_chats ?? 0)"></p>
                            <p class="text-xs text-blue-500 mt-1">Total Chat Dibalas</p>
                        </div>
                        <div class="bg-green-50 rounded-xl p-4 text-center">
                            <p class="text-2xl font-bold text-green-700" x-text="fmtNum(activityData?.today_chats ?? 0)"></p>
                            <p class="text-xs text-green-500 mt-1">Hari Ini</p>
                        </div>
                        <div class="bg-purple-50 rounded-xl p-4 text-center">
                            <p class="text-2xl font-bold text-purple-700" x-text="fmtNum(activityData?.this_week ?? 0)"></p>
                            <p class="text-xs text-purple-500 mt-1">Minggu Ini</p>
                        </div>
                        <div class="bg-amber-50 rounded-xl p-4 text-center">
                            <p class="text-2xl font-bold text-amber-700" x-text="fmtNum(activityData?.this_month ?? 0)"></p>
                            <p class="text-xs text-amber-500 mt-1">Bulan Ini</p>
                        </div>
                    </div>
                    <div class="text-sm text-slate-500 text-center">
                        Login terakhir: <span class="font-medium text-slate-700" x-text="activityData?.last_login ? fmtDate(activityData.last_login) : 'Belum pernah'"></span>
                    </div>
                </div>
                <div x-show="!activityLoading && !activityData" class="text-center py-6 text-slate-400 text-sm">
                    Tidak ada data keaktifan
                </div>
            </div>
        </div>
    </div>

    {{-- ── Modal Form --}}
    <div x-show="showModal" class="modal-overlay" @click.self="showModal = false" style="display:none">
        <div class="modal-box">
            <div class="modal-header">
                <h3 class="font-bold text-slate-800 font-display" x-text="editId ? 'Edit User' : 'Tambah User Baru'"></h3>
                <button @click="showModal = false" class="btn btn-ghost btn-icon">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div class="p-6 space-y-4">
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-1.5">Nama Lengkap</label>
                        <input type="text" x-model="form.nama" class="input" placeholder="Nama lengkap">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-1.5">Username</label>
                        <input type="text" x-model="form.username" class="input" placeholder="username_unik">
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1.5">
                        Password <span x-show="editId" class="text-slate-400 font-normal">(kosongkan jika tidak diubah)</span>
                    </label>
                    <input type="password" x-model="form.password" class="input"
                           :placeholder="editId ? 'Kosongkan jika tidak diubah' : 'Min. 6 karakter'">
                </div>
                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1.5">Peran</label>
                    <select x-model="form.role" @change="onRoleChange()" class="input text-sm">
                        <option value="">Pilih peran</option>
                        <template x-for="opt in roleOptions" :key="opt.value">
                            <option :value="opt.value" x-text="opt.label + ' — ' + opt.hint"></option>
                        </template>
                    </select>
                    <p class="text-xs text-slate-400 mt-1">Admin, Koordinator, atau Petugas — wilayah mengikuti peran.</p>
                </div>
                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1.5">Wilayah</label>
                    <select x-model="form.wilayah" class="input text-sm" :disabled="filteredWilayah().length <= 1">
                        <option value="">Pilih Wilayah</option>
                        <template x-for="w in filteredWilayah()" :key="w">
                            <option :value="w" x-text="w"></option>
                        </template>
                    </select>
                    <p class="text-xs text-slate-400 mt-1" x-text="wilayahHint()"></p>
                </div>

                {{-- Region Code (read-only, otomatis dari wilayah) --}}
                <template x-if="form.wilayah">
                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-1.5">Kode Wilayah BPS</label>
                        <div class="flex items-center gap-2">
                            <div class="flex-1 input text-sm bg-slate-50 text-slate-500 cursor-not-allowed flex items-center gap-2"
                                 style="pointer-events:none">
                                <svg class="w-3.5 h-3.5 text-blue-500 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                                </svg>
                                <span class="font-mono font-bold text-blue-600"
                                      x-text="regionCodeFor(form.wilayah)"></span>
                                <span class="text-slate-400 text-xs" x-text="'— ' + form.wilayah"></span>
                            </div>
                        </div>
                        <p class="text-xs text-slate-400 mt-1">Kode wilayah BPS otomatis berdasarkan wilayah yang dipilih.</p>
                    </div>
                </template>
            </div>
            <div class="flex gap-3 px-6 pb-6">
                <button @click="showModal = false" class="btn btn-outline flex-1">Batal</button>
                <button @click="save()"
                        :disabled="saving || !form.nama || !form.username || !form.role || !form.wilayah"
                        class="btn btn-primary flex-1">
                    <span x-show="!saving" x-text="editId ? 'Simpan Perubahan' : 'Buat User'"></span>
                    <span x-show="saving" class="flex items-center gap-2">
                        <span class="spinner spinner-sm"></span> Menyimpan...
                    </span>
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function usersPage() {
    // Mapping kode wilayah BPS Bangka Belitung
    const REGION_CODES = {
        'BPS Provinsi Kepulauan Bangka Belitung': '1900',
        'BPS Kota Pangkalpinang':                 '1971',
        'BPS Kabupaten Bangka':                   '1901',
        'BPS Kabupaten Bangka Barat':             '1903',
        'BPS Kabupaten Bangka Tengah':            '1904',
        'BPS Kabupaten Bangka Selatan':           '1905',
        'BPS Kabupaten Belitung':                 '1902',
        'BPS Kabupaten Belitung Timur':           '1906',
    };

    return {
        activeTab: 'users',
        loading: true, saving: false, showModal: false,
        users: [], search: '', filterRole: '', editId: null,
        form: { nama:'', username:'', password:'', role:'', wilayah:'' },
        roleOptions: [], wilayahProvinsi: '', wilayahKabkota: [],
        activityUser: null, activityData: null, activityLoading: false,

        // Log Aktivitas Tab
        activities: [], activitiesLoading: false, activitiesPage: 1, activitiesTotalPages: 1, activitiesSearch: '',
        
        // Riwayat Login Tab
        loginLogs: [], loginLogsLoading: false, loginLogsPage: 1, loginLogsTotalPages: 1, loginLogsSearch: '',

        async init() {
            await this.loadMeta();
            await this.load();
            this.$watch('search', () => this.load());
            this.$watch('activitiesSearch', () => { this.activitiesPage = 1; this.loadActivities(); });
            this.$watch('loginLogsSearch', () => { this.loginLogsPage = 1; this.loadLogins(); });
            this.$watch('activeTab', (val) => {
                if (val === 'activities' && this.activities.length === 0) this.loadActivities();
                if (val === 'logins' && this.loginLogs.length === 0) this.loadLogins();
            });
        },

        async loadMeta() {
            try {
                const r = await apiFetch('/api/users/meta');
                const d = await r.json();
                this.roleOptions       = d.role_options || [];
                this.wilayahProvinsi   = d.wilayah_provinsi || '';
                this.wilayahKabkota    = d.wilayah_kabkota || [];
            } catch (e) { /* ignore */ }
        },

        filteredWilayah() {
            if (!this.form.role) return [];
            const opt = this.roleOptions.find(o => o.value === this.form.role);
            if (!opt) return [];
            if (opt.scope === 'provinsi') return [this.wilayahProvinsi];
            return this.wilayahKabkota;
        },

        onRoleChange() {
            const list = this.filteredWilayah();
            if (list.length === 1) {
                this.form.wilayah = list[0];
            } else if (!list.includes(this.form.wilayah)) {
                this.form.wilayah = list[0] || '';
            }
        },

        wilayahHint() {
            const opt = this.roleOptions.find(o => o.value === this.form.role);
            if (!opt) return 'Pilih peran terlebih dahulu.';
            if (opt.scope === 'provinsi') return 'Peran provinsi otomatis ke wilayah provinsi.';
            return 'Pilih kabupaten/kota — tiap wilayah punya sesi WA & template terpisah.';
        },

        regionCodeFor(wilayah) {
            return REGION_CODES[wilayah] || '—';
        },

        async load() {
            this.loading = true;
            try {
                const p = new URLSearchParams({ search: this.search });
                if (this.filterRole) p.append('role', this.filterRole);
                const r    = await apiFetch(`/api/users?${p}`);
                this.users = await r.json();
            } catch (e) { toast('Gagal memuat data user', 'error'); }
            finally { this.loading = false; }
        },

        async loadActivities() {
            this.activitiesLoading = true;
            try {
                const p = new URLSearchParams({ page: this.activitiesPage, search: this.activitiesSearch });
                const r = await apiFetch(`/api/users/activity-logs?${p}`);
                const d = await r.json();
                this.activities = d.data || [];
                this.activitiesTotalPages = d.last_page || 1;
            } catch (e) {
                toast('Gagal memuat log aktivitas', 'error');
            } finally {
                this.activitiesLoading = false;
            }
        },

        async loadLogins() {
            this.loginLogsLoading = true;
            try {
                const p = new URLSearchParams({ page: this.loginLogsPage, search: this.loginLogsSearch });
                const r = await apiFetch(`/api/users/login-logs?${p}`);
                const d = await r.json();
                this.loginLogs = d.data || [];
                this.loginLogsTotalPages = d.last_page || 1;
            } catch (e) {
                toast('Gagal memuat riwayat login', 'error');
            } finally {
                this.loginLogsLoading = false;
            }
        },

        openModal(u = null) {
            this.editId = u ? u.id : null;
            const defaultRole = this.roleOptions.length ? this.roleOptions[this.roleOptions.length - 1].value : '';
            this.form   = u
                ? { nama: u.nama, username: u.username, password: '', role: u.role, wilayah: u.wilayah }
                : { nama:'', username:'', password:'', role: defaultRole, wilayah: '' };
            if (!u) this.onRoleChange();
            this.showModal = true;
        },

        async save() {
            this.saving = true;
            try {
                const method = this.editId ? 'PUT' : 'POST';
                const url    = this.editId ? `/api/users/${this.editId}` : '/api/users';
                const body   = { ...this.form };
                if (this.editId && !body.password) delete body.password;

                const r = await apiFetch(url, { method, body: JSON.stringify(body) });
                const d = await r.json();

                if (!r.ok) { toast(d.error || Object.values(d.errors || {})[0]?.[0] || 'Gagal menyimpan', 'error'); return; }

                toast(this.editId ? 'User diperbarui' : 'User dibuat', 'success');
                this.showModal = false;
                await this.load();
                if (this.activeTab === 'activities') await this.loadActivities();
            } catch (e) { toast('Terjadi kesalahan', 'error'); }
            finally { this.saving = false; }
        },

        async toggleStatus(u) {
            try {
                const r = await apiFetch(`/api/users/${u.id}/status`, { method: 'PUT' });
                const d = await r.json();
                u.status = d.status;
                toast(`User ${d.status === 'aktif' ? 'diaktifkan' : 'dinonaktifkan'}`, 'success');
                if (this.activeTab === 'activities') await this.loadActivities();
            } catch (e) { toast('Gagal mengubah status', 'error'); }
        },

        async deleteUser(u) {
            if (!confirm(`Hapus user "${u.nama}"? Tindakan ini tidak dapat dibatalkan.`)) return;
            try {
                const r = await apiFetch(`/api/users/${u.id}`, { method: 'DELETE' });
                if (!r.ok) { const d = await r.json(); toast(d.error || 'Gagal menghapus', 'error'); return; }
                this.users = this.users.filter(usr => usr.id !== u.id);
                toast('User dihapus', 'success');
                if (this.activeTab === 'activities') await this.loadActivities();
            } catch (e) { toast('Gagal menghapus user', 'error'); }
        },

        async viewActivity(u) {
            this.activityUser    = u;
            this.activityData    = null;
            this.activityLoading = true;
            try {
                const r = await apiFetch(`/api/users/${u.id}/activity`);
                this.activityData = await r.json();
            } catch (e) {
                toast('Gagal memuat data keaktifan', 'error');
            } finally {
                this.activityLoading = false;
            }
        },

        getDuration(start, end) {
            if (!start || !end) return '-';
            const s = new Date(start);
            const e = new Date(end);
            const diffMs = e - s;
            if (diffMs < 0) return '0d 0j 0m';
            const mins = Math.floor(diffMs / 60000);
            const hours = Math.floor(mins / 60);
            const days = Math.floor(hours / 24);

            const rMins = mins % 60;
            const rHours = hours % 24;

            let str = '';
            if (days > 0) str += `${days}h `;
            if (hours > 0 || days > 0) str += `${rHours}j `;
            str += `${rMins}m`;
            return str;
        },

        fmtDate: d => window.fmtDate(d),
        fmtNum:  n => window.fmtNum(n),

        roleLabel(roleValue, scope = null) {
            const labels = {
                'admin_provinsi': 'Administrator Provinsi',
                'koordinator_provinsi': 'Koordinator Provinsi',
                'admin_kabkota': 'Administrator Kabupaten/Kota',
                'koordinator_kabkota': 'Koordinator Kabupaten/Kota',
                'petugas': 'Petugas',
            };

            if (scope) {
                // For dropdown: show short label + scope in parentheses
                const shortLabels = {
                    'admin_provinsi': 'Administrator',
                    'koordinator_provinsi': 'Koordinator',
                    'admin_kabkota': 'Administrator',
                    'koordinator_kabkota': 'Koordinator',
                    'petugas': 'Petugas',
                };
                const scopeText = scope === 'provinsi' ? 'Provinsi' : 'Kab/Kota';
                return `${shortLabels[roleValue] || roleValue} (${scopeText})`;
            }

            // For table display: show full descriptive label
            return labels[roleValue] || roleValue.replace(/_/g, ' ');
        },
    };
}
</script>
@endpush
