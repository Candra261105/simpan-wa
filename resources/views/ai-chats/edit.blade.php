<!DOCTYPE html>
<html>
<head>
    <title>Edit AI Chat</title>
</head>
<body>

<h3>Edit Chat</h3>

<a href="/ai-chats">Kembali</a>
<br/><br/>

<form action="/ai-chats/update/{{ $chat->id }}" method="POST">
    @csrf
    <table>
        <tr>
            <td>Session ID</td>
            <td><input type="text" name="session_id" value="{{ $chat->session_id }}" required></td>
        </tr>
        <tr>
            <td>Session UUID</td>
            <td><input type="text" name="session_uuid" value="{{ $chat->session_uuid }}"></td>
        </tr>
        <tr>
            <td>User ID</td>
            <td><input type="text" name="user_id" value="{{ $chat->user_id }}"></td>
        </tr>
        <tr>
            <td>Role</td>
            <td>
                <select name="role" required>
                    <option value="user" {{ $chat->role == 'user' ? 'selected' : '' }}>User</option>
                    <option value="assistant" {{ $chat->role == 'assistant' ? 'selected' : '' }}>Assistant</option>
                </select>
            </td>
        </tr>
        <tr>
            <td>Pesan</td>
            <td><textarea name="message" rows="4" cols="40" required>{{ $chat->message }}</textarea></td>
        </tr>
        <tr>
            <td></td>
            <td><input type="submit" value="Update"></td>
        </tr>
    </table>
</form>

</body>
</html>
