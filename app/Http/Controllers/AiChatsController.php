<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;

class AiChatsController extends Controller
{
    public function index()
    {
        $chats = DB::table('ai_chats')->orderByDesc('id')->get();
        return view('ai-chats.index', ['chats' => $chats]);
    }

    public function tambah()
    {
        return view('ai-chats.tambah');
    }

    public function store(Request $request)
    {
        DB::table('ai_chats')->insert([
            'session_id'   => $request->session_id,
            'session_uuid' => $request->session_uuid,
            'user_id'      => $request->user_id,
            'role'         => $request->role,
            'message'      => $request->message,
            'created_at'   => now(),
            'updated_at'   => now(),
        ]);

        return redirect('/ai-chats');
    }

    public function edit($id)
    {
        $chat = DB::table('ai_chats')->where('id', $id)->first();
        return view('ai-chats.edit', ['chat' => $chat]);
    }

    public function update(Request $request, $id)
    {
        DB::table('ai_chats')->where('id', $id)->update([
            'session_id'   => $request->session_id,
            'session_uuid' => $request->session_uuid,
            'user_id'      => $request->user_id,
            'role'         => $request->role,
            'message'      => $request->message,
            'updated_at'   => now(),
        ]);

        return redirect('/ai-chats');
    }

    public function hapus($id)
    {
        DB::table('ai_chats')->where('id', $id)->delete();
        return redirect('/ai-chats');
    }
}
