<h3>AI Chats</h3>
<table class="table table-striped">
    <thead>
        <tr>
            <th>ID</th>
            <th>user ID</th>
            <th>Session ID</th>
            <th>Session UUID</th>
            <th>Message</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($chats as $c)
            <tr>
                <td>{{ $c->id }}</td>
                <td>{{ $c->user_id }}</td>
                <td>{{ $c->session_id }}</td>
                <td>{{ $c->session_uuid }}</td>
                <td>{{ $c->message }}</td>
            </tr>
        @endforeach
    </tbody>