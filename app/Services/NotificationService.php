<?php

namespace App\Services;

use App\Enums\NotificationChannel;
use App\Enums\NotificationPriority;
use App\Enums\NotificationStatus;
use App\Models\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class NotificationService
{
    public function __construct(
        private readonly DeduplicationService $deduplicationService,
        private readonly QueueService $queueService,
    ) {}

    public function sendBulk(
        NotificationChannel $channel,
        string $message,
        array $recipientIds,
        NotificationPriority $priority = NotificationPriority::Marketing,
        ?string $idempotencyKey = null,
    ): array {
        $batchId = (string) Str::uuid();

        if ($idempotencyKey !== null && $this->deduplicationService->isProcessed($idempotencyKey)) {
            Log::info('[NotificationService] Duplicate request detected', [
                'idempotency_key' => $idempotencyKey,
            ]);
            return $this->deduplicationService->getResult($idempotencyKey);
        }

        $notifications = [];

        DB::transaction(function () use ($channel, $message, $recipientIds, $priority, $batchId, $idempotencyKey, &$notifications) {
            foreach ($recipientIds as $recipientId) {
                $notification = Notification::create([
                    'recipient_id' => $recipientId,
                    'channel' => $channel,
                    'message' => $message,
                    'priority' => $priority,
                    'batch_id' => $batchId,
                    'idempotency_key' => $idempotencyKey
                        ? "{$idempotencyKey}:{$recipientId}"
                        : (string) Str::uuid(),
                    'queued_at' => now(),
                ]);
                $notifications[] = $notification;
            }
        });

        foreach ($notifications as $notification) {
            $this->queueService->publish(
                $this->queueService->getQueueName($priority),
                [
                    'notification_id' => $notification->id,
                    'recipient_id' => $notification->recipient_id,
                    'channel' => $channel->value,
                    'message' => $message,
                    'priority' => $priority->value,
                    'batch_id' => $batchId,
                ],
                $priority,
            );
        }

        $result = [
            'batch_id' => $batchId,
            'total' => count($notifications),
            'notification_ids' => array_map(fn($n) => $n->id, $notifications),
        ];

        if ($idempotencyKey !== null) {
            $this->deduplicationService->markProcessed($idempotencyKey, $result);
        }

        Log::info('[NotificationService] Bulk send initiated', [
            'batch_id' => $batchId,
            'channel' => $channel->value,
            'priority' => $priority->value,
            'recipients_count' => count($recipientIds),
        ]);

        return $result;
    }

    public function processNotification(array $payload): void
    {
        $notificationId = $payload['notification_id'] ?? null;

        if (!$notificationId) {
            Log::error('[NotificationService] Invalid payload, missing notification_id');
            return;
        }

        $notification = Notification::find($notificationId);

        if (!$notification) {
            Log::warning('[NotificationService] Notification not found, retrying...', [
                'id' => $notificationId,
            ]);
            usleep(200000);
            $notification = Notification::find($notificationId);

            if (!$notification) {
                Log::error('[NotificationService] Notification not found after retry', [
                    'id' => $notificationId,
                ]);
                return;
            }
        }

        if ($this->deduplicationService->isProcessed("send:{$notification->id}")) {
            Log::info('[NotificationService] Already processed, skipping', ['id' => $notificationId]);
            return;
        }

        try {
            $provider = $this->resolveProvider($notification->channel);
            $response = $provider->send($notification->recipient_id, $notification->message);

            $notification->markSent(json_encode($response));

            $this->simulateDeliveryConfirmation($notification);

            $this->deduplicationService->markProcessed("send:{$notification->id}", [
                'status' => NotificationStatus::Delivered->value,
                'notification_id' => $notification->id,
            ]);

        } catch (\Throwable $e) {
            Log::warning('[NotificationService] Send failed, will retry', [
                'id' => $notificationId,
                'error' => $e->getMessage(),
                'attempt' => $notification->attempts + 1,
            ]);

            $notification->incrementAttempts();

            if (!$notification->isRetryable()) {
                $notification->markDiscarded($e->getMessage());
                Log::error('[NotificationService] Max attempts reached, discarding', [
                    'id' => $notificationId,
                ]);
                return;
            }

            throw $e;
        }
    }

    public function getSubscriberHistory(string $recipientId): \Illuminate\Database\Eloquent\Collection
    {
        return Notification::where('recipient_id', $recipientId)
            ->orderBy('created_at', 'desc')
            ->get();
    }

    public function getNotificationStatus(string $id): ?Notification
    {
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $id)) {
            return null;
        }

        return Notification::find($id);
    }

    private function resolveProvider(NotificationChannel $channel): \App\Services\Providers\NotificationProviderInterface
    {
        return match ($channel) {
            NotificationChannel::SMS => app(\App\Services\Providers\SmsProvider::class),
            NotificationChannel::Email => app(\App\Services\Providers\EmailProvider::class),
        };
    }

    private function simulateDeliveryConfirmation(Notification $notification): void
    {
        $delay = random_int(100, 500);

        Log::info('[NotificationService] Simulating delivery confirmation', [
            'id' => $notification->id,
            'delay_ms' => $delay,
        ]);

        usleep($delay * 1000);

        if (random_int(0, 9) > 1) {
            $notification->markDelivered();
        } else {
            Log::warning('[NotificationService] Delivery confirmation failed', [
                'id' => $notification->id,
            ]);
        }
    }
}
