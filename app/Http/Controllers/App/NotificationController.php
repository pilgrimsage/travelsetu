<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Services\Notifications\NotificationCenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request, NotificationCenter $center): JsonResponse
    {
        return response()->json(['items' => $center->for($request->user())]);
    }

    public function read(Request $request, NotificationCenter $center): JsonResponse
    {
        $data = $request->validate(['keys' => ['required', 'array', 'max:200'], 'keys.*' => ['string', 'max:120']]);
        $center->markRead($request->user(), $data['keys']);

        return response()->json(['unread' => $center->unreadCount($request->user())]);
    }
}
