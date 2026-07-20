<div class="overflow-x-auto">
    <table class="w-full text-sm">
        <thead>
            <tr>
                <th>ID</th>
                <th>Session</th>
                <th>User</th>
                <th>Role</th>
                <th>Message</th>
                <th>Aksi</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($chats ?? $aiChats ?? [] as $chat)
            <tr>
                <td>{{ $chat->id }}</td>
                <td>{{ $chat->session_id ?? $chat->session_uuid ?? '-' }}</td>
                <td>{{ $chat->user_id ?? '-' }}</td>
                <td>{{ $chat->role ?? '-' }}</td>
                <td>{{ Str::limit($chat->message ?? '', 50) }}</td>
                <td>
                    <a href="/ai-chats/edit/{{ $chat->id }}">Edit</a>
                    <form action="/ai-chats/hapus/{{ $chat->id }}" method="POST" style="display:inline">
                        @csrf
                        <button type="submit" onclick="return confirm('Hapus?')">Hapus</button>
                    </form>
                </td>
            </tr>
            @empty
            <tr><td colspan="6" class="text-center">Tidak ada data</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
