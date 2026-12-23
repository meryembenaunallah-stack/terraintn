<?php

namespace App\Http\Controllers;

use App\Http\Requests\NotificationReadRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    /** Retourne les notifications du joueur et le nombre de notifications non lues. */
    public function index(Request $request): JsonResponse
    {
        $notifications = $request->user()->appNotifications()
            ->latest()
            ->paginate(20)
            ->through(fn ($notification) => [
                'id' => $notification->id,
                'type' => $notification->type,
                'title' => $notification->title,
                'body' => $notification->body,
                'data' => $notification->data,
                'read_at' => $notification->read_at?->toISOString(),
                'created_at' => $notification->created_at->toISOString(),
            ]);

        return response()->json([
            'notifications' => $notifications,
            'unread_count' => $request->user()->appNotifications()->whereNull('read_at')->count(),
        ]);
    }

    /** Marque comme lues les notifications sélectionnées ou toutes les notifications. */
    public function read(NotificationReadRequest $request): JsonResponse
    {
        $query = $request->user()->appNotifications()->whereNull('read_at');

        if (! $request->boolean('all')) {
            $query->whereIn('id', $request->validated('ids'));
        }

        $updated = $query->update(['read_at' => now()]);

        return response()->json([
            'updated' => $updated,
            'unread_count' => $request->user()->appNotifications()->whereNull('read_at')->count(),
        ]);
    }
}
