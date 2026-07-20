<?php

namespace App\Http\Controllers;

use App\Models\MessageTag;
use Illuminate\Http\Request;

class MessageTagController extends Controller
{
    public function index()
    {
        $tags = MessageTag::selectRaw('tag_type, tag, COUNT(*) as count')
            ->groupBy('tag_type', 'tag')
            ->orderBy('tag_type')
            ->orderByDesc('count')
            ->paginate(50);

        return view('message-tags.index', compact('tags'));
    }
}
