<?php

namespace App\Http\Controllers;

use App\Models\ApplicantNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApplicantNotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $notifications = ApplicantNotification::query()
            ->where('applicant_account_id', $request->user()->id)
            ->latest()
            ->limit(30)
            ->get(['id', 'application_reference', 'category', 'title_en', 'message_en', 'title_fil', 'message_fil', 'read_at', 'created_at']);

        return response()->json([
            'data' => $notifications,
            'unread' => $notifications->whereNull('read_at')->count(),
        ]);
    }

    public function markRead(Request $request, int $notification): JsonResponse
    {
        $entry = ApplicantNotification::query()
            ->where('applicant_account_id', $request->user()->id)
            ->findOrFail($notification);
        $entry->forceFill(['read_at' => now()])->save();

        return response()->json(['message' => 'Notification marked as read.']);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $count = ApplicantNotification::query()
            ->where('applicant_account_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json(['message' => 'Notifications marked as read.', 'count' => $count]);
    }
}
