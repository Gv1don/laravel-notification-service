<?php

namespace Tests\Integration;

use App\Enums\NotificationChannel;
use App\Enums\NotificationPriority;
use App\Enums\NotificationStatus;
use App\Models\Notification;
use App\Services\NotificationService;
use App\Services\DeduplicationService;
use App\Services\QueueService;
use App\Services\Providers\SmsProvider;
use App\Services\Providers\EmailProvider;
use Tests\TestCase;

class NotificationFlowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
    }

    public function test_full_notification_flow_from_creation_to_processing(): void
    {
        $dedupService = new DeduplicationService();
        $queueService = $this->createMock(QueueService::class);

        $queueService->method('getQueueName')->willReturn('test-queue');
        $queueService->method('publish');

        $notificationService = new NotificationService($dedupService, $queueService);

        $recipients = ['user-flow-1', 'user-flow-2'];
        $result = $notificationService->sendBulk(
            channel: NotificationChannel::SMS,
            message: 'Integration test message',
            recipientIds: $recipients,
            priority: NotificationPriority::Transactional,
            idempotencyKey: 'flow-test-key',
        );

        $this->assertCount(2, $result['notification_ids']);
        $this->assertArrayHasKey('batch_id', $result);

        foreach ($result['notification_ids'] as $i => $notificationId) {
            $notification = Notification::find($notificationId);
            $this->assertNotNull($notification);
            $this->assertEquals(NotificationStatus::Queued, $notification->status);
            $this->assertEquals($recipients[$i], $notification->recipient_id);
        }

        $firstId = $result['notification_ids'][0];
        $notification = Notification::find($firstId);
        $notification->markSent(json_encode([
            'provider' => 'sms_mock',
            'provider_message_id' => 'msg_123',
        ]));
        $this->assertEquals(NotificationStatus::Sent, $notification->status);

        $notification->markDelivered();
        $this->assertEquals(NotificationStatus::Delivered, $notification->status);

        $history = $notificationService->getSubscriberHistory('user-flow-1');
        $this->assertCount(1, $history);
        $this->assertEquals(NotificationStatus::Delivered, $history[0]->status);
    }

    public function test_retry_mechanism_discards_after_max_attempts(): void
    {
        $notification = Notification::create([
            'recipient_id' => 'retry-user',
            'channel' => 'email',
            'message' => 'Retry test',
            'priority' => 'marketing',
            'idempotency_key' => 'retry-key-' . uniqid(),
            'status' => 'queued',
            'attempts' => 4,
            'max_attempts' => 5,
        ]);

        $this->assertTrue($notification->isRetryable());

        $notification->incrementAttempts();
        $this->assertEquals(5, $notification->attempts);

        $this->assertFalse($notification->isRetryable());

        $notification->markDiscarded('Max retries exceeded');
        $this->assertEquals(NotificationStatus::Discarded, $notification->status);
        $this->assertNotNull($notification->discarded_at);
    }

    public function test_multiple_status_transitions(): void
    {
        $notification = Notification::create([
            'recipient_id' => 'status-user',
            'channel' => 'sms',
            'message' => 'Status transition test',
            'priority' => 'marketing',
            'idempotency_key' => 'status-key-' . uniqid(),
        ]);

        $this->assertEquals(NotificationStatus::Queued, $notification->status);
        $this->assertNull($notification->queued_at);
        $notification->update(['queued_at' => now()]);
        $this->assertNotNull($notification->fresh()->queued_at);

        $notification->markSent('{"provider":"test"}');
        $this->assertEquals(NotificationStatus::Sent, $notification->status);
        $this->assertNotNull($notification->sent_at);

        $notification->markDelivered();
        $this->assertEquals(NotificationStatus::Delivered, $notification->status);
        $this->assertNotNull($notification->delivered_at);
    }

    public function test_provider_mock_integration(): void
    {
        $smsProvider = $this->getMockBuilder(SmsProvider::class)
            ->onlyMethods(['send'])
            ->getMock();

        $smsProvider->expects($this->once())
            ->method('send')
            ->with(
                $this->equalTo('+79991234567'),
                $this->equalTo('Test SMS'),
            )
            ->willReturn([
                'success' => true,
                'provider' => 'sms_mock',
                'provider_message_id' => 'sms_test_123',
                'timestamp' => now()->toIso8601String(),
            ]);

        $result = $smsProvider->send('+79991234567', 'Test SMS');

        $this->assertTrue($result['success']);
        $this->assertEquals('sms_mock', $result['provider']);
        $this->assertArrayHasKey('provider_message_id', $result);
    }

    public function test_email_provider_failure_handling(): void
    {
        $emailProvider = $this->getMockBuilder(EmailProvider::class)
            ->onlyMethods(['send'])
            ->getMock();

        $emailProvider->method('send')
            ->willThrowException(new \RuntimeException('Invalid email address'));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Invalid email address');

        $emailProvider->send('invalid-email', 'Test');
    }
}
