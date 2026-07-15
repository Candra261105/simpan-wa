<!DOCTYPE html>
<html>
<head>
    <title>Data AI Chats</title>
</head>
<body>

<h3>Data AI Chats</h3>

<a href="/ai-chats/tambah">+ Tambah Chat Baru</a>
<br/><br/>

<table border="1" cellpadding="5" cellspacing="0">
    <thead>
        <tr>
            <th>ID</th>
            <th>Session ID</th>
            <th>Session UUID</th>
            <th>User ID</th>
            <th>Role</th>
            <th>Pesan</th>
            <th>Aksi</th>
        </tr>
    </thead>
    <tbody>
        @foreach($chats as $c)
            <tr>
                <td>{{ $c->id }}</td>
                <td>{{ $c->session_id }}</td>
                <td>{{ $c->session_uuid ?? '-' }}</td>
                <td>{{ $c->user_id ?? '-' }}</td>
                <td>{{ $c->role }}</td>
                <td>{{ Str::limit($c->message, 80) }}</td>
                <td>
                    <a href="/ai-chats/edit/{{ $c->id }}">Edit</a> |
                    <a href="/ai-chats/hapus/{{ $c->id }}" onclick="return confirm('Yakin hapus?')">Hapus</a>
                </td>
            </tr>
        @endforeach
    </tbody>
</table>

</body>
</html>
