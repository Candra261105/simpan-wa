@extends('layouts.app')
@section('title', 'Message Tags')
@section('content')
<div class="container-fluid">
    <h1 class="h3 mb-4">Message Tags</h1>
    <div class="card">
        <div class="card-body">
            <table class="table table-striped">
                <thead>
                    <tr>
                        <th>Type</th>
                        <th>Tag</th>
                        <th>Count</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($tags as $tag)
                    <tr>
                        <td>{{ $tag->tag_type }}</td>
                        <td>{{ $tag->tag }}</td>
                        <td>{{ $tag->count }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $tags->links() }}
        </div>
    </div>
</div>
@endsection
