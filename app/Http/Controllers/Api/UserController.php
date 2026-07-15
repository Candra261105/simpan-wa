<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\StoreUserRequest;
use App\Http\Requests\User\UpdateUserRequest;
use App\Models\Chat;
use App\Models\User;
use App\Services\UserProvisioningService;
use App\Services\RegionCodeService;
use App\Support\UserHierarchy;
use App\Support\WilayahCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    public function __construct(
        private readonly UserProvisioningService $provisioning,
    ) {}

    public function meta(): JsonResponse
    {
        $user = Auth::user();

        return response()->json([
            'role_options'       => UserHierarchy::roleOptionsFor($user),
            'wilayah_provinsi'   => WilayahCatalog::PROVINSI,
            'wilayah_kabkota'    => $user->role === 'admin_provinsi'
                ? WilayahCatalog::kabkota()
                : [$user->wilayah],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $currentUser = Auth::user();

        $users = User::select(['id', 'nama', 'username', 'role', 'wilayah', 'region_code', 'status', 'last_login'])
            ->visibleTo($currentUser)
            ->when($request->role, fn ($q) => $q->where('role', $request->role))
            ->when($request->wilayah, fn ($q) => $q->where('wilayah', $request->wilayah))
            ->when($request->search, fn ($q) =>
                $q->where(fn ($inner) =>
                    $inner->where('nama', 'like', "%{$request->search}%")
                          ->orWhere('username', 'like', "%{$request->search}%")
                )
            )
            ->orderBy('wilayah')
            ->orderBy('nama')
            ->get();

        return response()->json($users);
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $currentUser = Auth::user();

        if (! in_array($request->role, UserHierarchy::assignableRoles($currentUser), true)) {
            return response()->json(['error' => 'Role tidak diizinkan untuk akun Anda.'], 403);
        }

        if (! UserHierarchy::wilayahMatchesRole($request->role, $request->wilayah)) {
            return response()->json(['error' => 'Wilayah tidak sesuai dengan peran.'], 403);
        }

        if (! in_array($request->wilayah, UserHierarchy::wilayahForRole($currentUser, $request->role), true)) {
            return response()->json(['error' => 'Wilayah tidak diizinkan.'], 403);
        }

        $user = User::create([
            'nama'        => $request->nama,
            'username'    => $request->username,
            'password'    => Hash::make($request->password),
            'role'        => $request->role,
            'level'       => UserHierarchy::levelForRole($request->role),
            'wilayah'     => $request->wilayah,
            'region_code' => RegionCodeService::getCode($request->wilayah),
            'status'      => 'aktif',
        ]);

        $this->provisioning->provisionTenantResources($user);

        // LOG AUDIT
        \App\Models\ActivityLog::create([
            'user_id'    => $currentUser->id,
            'action'     => 'tambah_user',
            'detail'     => "Menambahkan user baru: {$user->nama} (@{$user->username}, peran: {$user->role}, wilayah: {$user->wilayah})",
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json(['success' => true, 'data' => $user], 201);
    }

    public function update(UpdateUserRequest $request, string $id): JsonResponse
    {
        $currentUser = Auth::user();
        $user        = User::findOrFail($id);

        if (! $currentUser->canManageUser($user)) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        if (! in_array($request->role, UserHierarchy::assignableRoles($currentUser), true)) {
            return response()->json(['error' => 'Role tidak diizinkan.'], 403);
        }

        if (! UserHierarchy::wilayahMatchesRole($request->role, $request->wilayah)) {
            return response()->json(['error' => 'Wilayah tidak sesuai dengan peran.'], 403);
        }

        if (! in_array($request->wilayah, UserHierarchy::wilayahForRole($currentUser, $request->role), true)) {
            return response()->json(['error' => 'Wilayah tidak diizinkan.'], 403);
        }

        $updateData = [
            'nama'        => $request->nama,
            'username'    => $request->username,
            'role'        => $request->role,
            'level'       => UserHierarchy::levelForRole($request->role),
            'wilayah'     => $request->wilayah,
            'region_code' => RegionCodeService::getCode($request->wilayah),
        ];

        if ($request->filled('password')) {
            $updateData['password'] = Hash::make($request->password);
        }

        $user->update($updateData);

        // LOG AUDIT
        \App\Models\ActivityLog::create([
            'user_id'    => $currentUser->id,
            'action'     => 'edit_user',
            'detail'     => "Mengubah data user: {$user->nama} (@{$user->username}, peran: {$user->role}, wilayah: {$user->wilayah})",
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json(['success' => true, 'data' => $user]);
    }

    public function destroy(string $id): JsonResponse
    {
        $currentUser = Auth::user();
        $user        = User::findOrFail($id);

        if (! $currentUser->canManageUser($user)) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        // LOG AUDIT BEFORE DELETE
        \App\Models\ActivityLog::create([
            'user_id'    => $currentUser->id,
            'action'     => 'hapus_user',
            'detail'     => "Menghapus user: {$user->nama} (@{$user->username}, peran: {$user->role}, wilayah: {$user->wilayah})",
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);

        $user->delete();

        return response()->json(['success' => true]);
    }

    public function toggleStatus(Request $request, string $id): JsonResponse
    {
        $currentUser = Auth::user();
        $user        = User::findOrFail($id);

        if (! $currentUser->canManageUser($user)) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $newStatus = $user->status === 'aktif' ? 'nonaktif' : 'aktif';
        $user->update(['status' => $newStatus]);

        // LOG AUDIT
        \App\Models\ActivityLog::create([
            'user_id'    => $currentUser->id,
            'action'     => 'toggle_status_user',
            'detail'     => "Mengubah status user {$user->nama} (@{$user->username}) menjadi " . ($newStatus === 'aktif' ? 'Aktif' : 'Nonaktif'),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json(['success' => true, 'status' => $newStatus]);
    }

    public function activity(string $id): JsonResponse
    {
        $currentUser = Auth::user();
        $user        = User::findOrFail($id);

        if (! $currentUser->canManageUser($user)) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        $now        = now();
        $today      = $now->toDateString();
        $weekStart  = $now->copy()->startOfWeek()->toDateString();
        $monthStart = $now->copy()->startOfMonth()->toDateString();

        $base = Chat::where('wilayah', $user->wilayah)->where('direction', 'inbound');

        return response()->json([
            'total_chats' => (clone $base)->count(),
            'today_chats' => (clone $base)->whereDate('timestamp', $today)->count(),
            'this_week'   => (clone $base)->whereDate('timestamp', '>=', $weekStart)->count(),
            'this_month'  => (clone $base)->whereDate('timestamp', '>=', $monthStart)->count(),
            'last_login'  => $user->last_login,
        ]);
    }

    public function activityLogs(Request $request): JsonResponse
    {
        $currentUser = Auth::user();

        $logs = \App\Models\ActivityLog::with('user:id,nama,username,role,wilayah')
            ->when(! $currentUser->isProvinsi(), function ($q) use ($currentUser) {
                $q->where(function ($inner) use ($currentUser) {
                    $inner->whereHas('user', function ($uQuery) use ($currentUser) {
                        $uQuery->where('wilayah', $currentUser->wilayah);
                    })->orWhere('user_id', $currentUser->id);
                });
            })
            ->when($request->search, function ($q) use ($request) {
                $q->where(function ($inner) use ($request) {
                    $inner->where('action', 'like', "%{$request->search}%")
                          ->orWhere('detail', 'like', "%{$request->search}%")
                          ->orWhereHas('user', function ($uQuery) use ($request) {
                              $uQuery->where('nama', 'like', "%{$request->search}%")
                                     ->orWhere('username', 'like', "%{$request->search}%");
                          });
                });
            })
            ->orderByDesc('created_at')
            ->paginate(15);

        return response()->json($logs);
    }

    public function loginLogs(Request $request): JsonResponse
    {
        $currentUser = Auth::user();

        $logs = \App\Models\UserLoginLog::with('user:id,nama,username,role,wilayah')
            ->when(! $currentUser->isProvinsi(), function ($q) use ($currentUser) {
                $q->whereHas('user', function ($uQuery) use ($currentUser) {
                    $uQuery->where('wilayah', $currentUser->wilayah);
                });
            })
            ->when($request->search, function ($q) use ($request) {
                $q->where(function ($inner) use ($request) {
                    $inner->where('ip_address', 'like', "%{$request->search}%")
                          ->orWhereHas('user', function ($uQuery) use ($request) {
                              $uQuery->where('nama', 'like', "%{$request->search}%")
                                     ->orWhere('username', 'like', "%{$request->search}%");
                          });
                });
            })
            ->orderByDesc('login_at')
            ->paginate(15);

        return response()->json($logs);
    }
}
