<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Thin page controller: semua method hanya return view().
 * Data berat diambil via AJAX dari API controller.
 * Tidak ada query database di sini — cukup user data dari session.
 */
class PageController extends Controller
{
    /**
     * Data user minimal untuk view — diambil dari session, bukan DB.
     * Ini menghilangkan query DB di setiap page load.
     */
    private function userData(): array
    {
        $u = Auth::user();
        if (!$u) return [];
        
        // Caching user data for 1 minute to avoid session overhead on fast clicks
        return cache()->remember('user_data_' . $u->id, 60, function() use ($u) {
            return [
                'id'      => $u->id,
                'nama'    => $u->nama,
                'username'=> $u->username,
                'role'    => $u->role,
                'level'   => $u->level,
                'wilayah' => $u->wilayah,
                'region_code' => $u->region_code,
            ];
        });
    }

    public function dashboard()
    {
        return view('dashboard.index', ['user' => $this->userData()]);
    }

    public function chat()
    {
        return view('chat.index', ['user' => $this->userData()]);
    }

    public function chatShow(string $id)
    {
        return view('chat.show', array_merge(
            ['user' => $this->userData()],
            ['chatId' => $id]
        ));
    }



    public function faq()
    {
        return view('faq.index', ['user' => $this->userData()]);
    }



    public function analisis()
    {
        return view('analisis.index', ['user' => $this->userData()]);
    }

    public function laporan()
    {
        return view('laporan.index', ['user' => $this->userData()]);
    }

    public function monitoring()
    {
        return view('monitoring.index', ['user' => $this->userData()]);
    }

    public function pengawasan()
    {
        return view('monitoring.pengawasan', ['user' => $this->userData()]);
    }

    public function whatsapp()
    {
        return view('whatsapp.index', ['user' => $this->userData()]);
    }

    public function botChat()
    {
        return view('bot-chat.index', ['user' => $this->userData()]);
    }

    public function tts()
    {
        return view('tts.index', ['user' => $this->userData(),]);
    }

    public function users()
    {
        return view('users.index', ['user' => $this->userData()]);
    }

    public function roles()
    {
        return view('roles.index', ['user' => $this->userData()]);
    }

    public function aiSettings()
    {
        return view('settings.ai', ['user' => $this->userData()]);
    }

    public function templates()
    {
        return view('settings.templates', ['user' => $this->userData()]);
    }
}
