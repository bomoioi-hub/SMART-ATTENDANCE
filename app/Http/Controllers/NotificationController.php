<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        return view('notifications.index', ['rows' => $request->user()->notifications()->paginate(25)]);
    }

    public function feed(Request $request)
    {
        $u = $request->user();

        return response()->json([
            'unread' => $u->unreadNotifications()->count(),
            'items' => $u->notifications()->limit(6)->get()->map(fn ($n) => ['title' => $n->data['title'], 'body' => $n->data['body'], 'url' => route('notifications.open', $n->id), 'read' => (bool) $n->read_at, 'time' => $n->created_at->diffForHumans()]),
        ]);
    }

    public function open(Request $request, string $id)
    {
        $n = $request->user()->notifications()->findOrFail($id);
        $n->markAsRead();
        $url = (string) ($n->data['url'] ?? '');

        return redirect(parse_url($url, PHP_URL_PATH) ? parse_url($url, PHP_URL_PATH).(($q = parse_url($url, PHP_URL_QUERY)) ? "?$q" : '') : route('notifications.index'));
    }

    public function readAll(Request $request)
    {
        $request->user()->unreadNotifications->markAsRead();

        return $request->expectsJson() ? response()->json(['ok' => true]) : back();
    }
}
