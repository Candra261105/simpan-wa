<!DOCTYPE html>
<html>
<head>
    <title>Tambah AI Chat</title>
</head>
<body>

<h3>Tambah Chat Baru</h3>

<a href="/ai-chats">Kembali</a>
<br/><br/>

<form action="/ai-chats/store" method="POST">
    @csrf
    <table>
        <tr>
            <td>Session ID</td>
            <td><input type="text" name="session_id" required></td>
        </tr>
        <tr>
            <td>Session UUID</td>
            <td><input type="text" name="session_uuid"></td>
        </tr>
        <tr>
            <td>User ID</td>
            <td><input type="text" name="user_id"></td>
        </tr>
        <tr>
            <td>Role</td>
            <td>
                <select name="role" required>
                    <option value="user">User</option>
                    <option value="assistant">Assistant</option>
                </select>
            </td>
        </tr>
        <tr>
            <td>Pesan</td>
            <td><textarea name="message" rows="4" cols="40" required></textarea></td>
        </tr>
        <tr>
            <td></td>
            <td><input type="submit" value="Simpan"></td>
        </tr>
    </table>
</form>

</body>
</html>
