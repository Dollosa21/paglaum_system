<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(): JsonResponse
    {
        $notifications = AuditLog::query()
            ->with('user:id,name')
            ->latest('created_at')
            ->limit(25)
            ->get()
            ->map(function (AuditLog $log): array {
                $message = match ($log->action) {
                    'application.created' => 'A new application was submitted for review.',
                    'application.updated' => 'An application was updated and needs review.',
                    'application.status_changed' => 'A record status changed in the shared system.',
                    'attendance.created' => 'A new attendance entry was recorded.',
                    'attendance.updated' => 'Attendance was updated.',
                    'training.created' => 'A new training schedule was created.',
                    'record.updated' => 'A program record was reviewed by staff.',
                    default => 'A system event was logged.',
                };

                return [
                    'id' => $log->id,
                    'title' => ucfirst(str_replace('.', ' ', $log->action)),
                    'message' => $message,
                    'reference' => $log->reference,
                    'type' => $log->record_type,
                    'user' => $log->user?->name ?? $log->actor_name ?? 'System',
                    'at' => $log->created_at?->toIso8601String(),
                    'read' => false,
                ];
            });

        return response()->json(['data' => $notifications]);
    }

    public function markRead(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids' => 'nullable|array',
            'ids.*' => 'integer|min:1',
        ]);

        return response()->json([
            'message' => 'Notifications marked as read.',
            'count' => count($validated['ids'] ?? []),
        ]);
    }
}
