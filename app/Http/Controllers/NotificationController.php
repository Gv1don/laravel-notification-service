<?php

namespace App\Http\Controllers;

use App\Enums\NotificationChannel;
use App\Enums\NotificationPriority;
use App\Http\Requests\SendNotificationRequest;
use App\Http\Resources\NotificationResource;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class NotificationController extends Controller
{
    public function __construct(
        private readonly NotificationService $notificationService,
    ) {}

    public function send(SendNotificationRequest $request): JsonResponse
    {
        $channel = NotificationChannel::from($request->input('channel'));
        $priority = $request->filled('priority')
            ? NotificationPriority::from($request->input('priority'))
            : NotificationPriority::Marketing;

        $result = $this->notificationService->sendBulk(
            channel: $channel,
            message: $request->input('message'),
            recipientIds: $request->input('recipient_ids'),
            priority: $priority,
            idempotencyKey: $request->input('idempotency_key'),
        );

        return response()->json($result, 201);
    }

    public function subscriberHistory(string $recipientId): JsonResponse
    {
        $notifications = $this->notificationService->getSubscriberHistory($recipientId);

        return response()->json([
            'recipient_id' => $recipientId,
            'total' => $notifications->count(),
            'notifications' => NotificationResource::collection($notifications),
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $notification = $this->notificationService->getNotificationStatus($id);

        if (!$notification) {
            return response()->json([
                'message' => 'Notification not found.',
            ], 404);
        }

        return response()->json([
            'data' => new NotificationResource($notification),
        ]);
    }
}
