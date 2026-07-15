<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class LoginController extends Controller
{
    public function showLogin()
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }
        return response()
            ->view('auth.login')
            ->header('Cache-Control', 'no-cache, no-store, must-revalidate')
            ->header('Pragma', 'no-cache')
            ->header('Expires', '0');
    }

    public function login(LoginRequest $request)
    {
        $user = User::where('username', $request->username)
                    ->where('status', 'aktif')
                    ->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            return back()->withErrors([
                'username' => 'Username atau password salah.',
            ])->withInput(['username' => $request->username]);
        }

        $request->session()->regenerate();

        Auth::login($user, $request->boolean('remember'));

        // Auto-assign region_code jika belum ada
        if (empty($user->region_code)) {
            $code = \App\Services\RegionCodeService::getCode($user->wilayah ?? '');
            if ($code) {
                User::where('id', $user->id)->update([
                    'last_login'  => now(),
                    'region_code' => $code,
                ]);
            } else {
                User::where('id', $user->id)->update(['last_login' => now()]);
            }
        } else {
            // Update last login tanpa memicu event/observer berat
            User::where('id', $user->id)->update(['last_login' => now()]);
        }

        // Simpan ke user_login_logs
        $loginLog = \App\Models\UserLoginLog::create([
            'user_id'    => $user->id,
            'login_at'   => now(),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
        $request->session()->put('login_log_id', $loginLog->id);

        // Log aktivitas
        ActivityLog::create([
            'user_id'    => $user->id,
            'action'     => 'login',
            'detail'     => 'Login dari ' . $request->ip(),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request)
    {
        $userId     = Auth::id();
        $loginLogId = $request->session()->get('login_log_id');

        if ($loginLogId) {
            \App\Models\UserLoginLog::where('id', $loginLogId)->update([
                'logout_at' => now(),
            ]);
        }

        Auth::logout();

        $request->session()->invalidate(true);
        $request->session()->regenerateToken();

        $response = redirect()->route('login');
        $response->headers->set('Cache-Control', 'no-cache, no-store, must-revalidate');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Expires', '0');

        ActivityLog::create([
            'user_id'    => $userId,
            'action'     => 'logout',
            'detail'     => 'Logout',
            'ip_address' => $request->ip(),
        ]);

        return $response;
    }
}
