<?php

namespace Tests\Feature;

use App\Enums\NotificationPriority;
use App\Models\Notification;
use App\Services\QueueService;
use App\Services\NotificationService;
use App\Services\DeduplicationService;
use Tests\TestCase;

class NotificationPriorityTest extends TestCase
{
    public function test_transactional_notifications_use_priority_queue(): void
    {
        $dedupMock = $this->createMock(DeduplicationService::class);
        $dedupMock->method('isProcessed')->willReturn(false);

        $queueMock = $this->createMock(QueueService::class);

        $transactionalQueue = config('services.rabbitmq.queues.transactional');
        $queueMock->expects($this->exactly(2))
            ->method('getQueueName')
            ->with(NotificationPriority::Transactional)
            ->willReturn($transactionalQueue);

        $queueMock->expects($this->exactly(2))
            ->method('publish')
            ->with(
                $transactionalQueue,
                $this->anything(),
                NotificationPriority::Transactional,
            );

        $service = new NotificationService($dedupMock, $queueMock);

        $result = $service->sendBulk(
            channel: \App\Enums\NotificationChannel::SMS,
            message: 'Priority test',
            recipientIds: ['user-1', 'user-2'],
            priority: NotificationPriority::Transactional,
        );

        $this->assertCount(2, $result['notification_ids']);
    }

    public function test_marketing_notifications_use_marketing_queue(): void
    {
        $dedupMock = $this->createMock(DeduplicationService::class);
        $dedupMock->method('isProcessed')->willReturn(false);

        $queueMock = $this->createMock(QueueService::class);

        $marketingQueue = config('services.rabbitmq.queues.marketing');
        $queueMock->expects($this->exactly(1))
            ->method('getQueueName')
            ->with(NotificationPriority::Marketing)
            ->willReturn($marketingQueue);

        $queueMock->expects($this->exactly(1))
            ->method('publish')
            ->with(
                $marketingQueue,
                $this->anything(),
                NotificationPriority::Marketing,
            );

        $service = new NotificationService($dedupMock, $queueMock);

        $result = $service->sendBulk(
            channel: \App\Enums\NotificationChannel::Email,
            message: 'Marketing promo',
            recipientIds: ['user-1'],
            priority: NotificationPriority::Marketing,
        );

        $this->assertCount(1, $result['notification_ids']);
    }
}
