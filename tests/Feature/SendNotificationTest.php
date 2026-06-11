<?php

namespace Tests\Feature;

use App\Enums\NotificationChannel;
use App\Enums\NotificationPriority;
use App\Models\Notification;
use App\Services\DeduplicationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SendNotificationTest extends TestCase
{
    public function test_can_send_notifications_via_api(): void
    {
        $payload = [
            'channel' => 'email',
            'message' => 'Test notification message',
            'recipient_ids' => ['user-1', 'user-2', 'user-3'],
            'priority' => 'marketing',
        ];

        $response = $this->postJson('/api/notifications/send', $payload);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'batch_id',
                'total',
                'notification_ids',
            ]);

        $this->assertEquals(3, $response->json('total'));
        $this->assertCount(3, $response->json('notification_ids'));

        $this->assertDatabaseHas('notifications', [
            'recipient_id' => 'user-1',
            'channel' => 'email',
            'priority' => 'marketing',
            'status' => 'queued',
        ]);
    }

    public function test_can_send_transactional_sms(): void
    {
        $payload = [
            'channel' => 'sms',
            'message' => 'Your verification code is 123456',
            'recipient_ids' => ['+79161234567'],
            'priority' => 'transactional',
        ];

        $response = $this->postJson('/api/notifications/send', $payload);

        $response->assertStatus(201);
        $this->assertEquals(1, $response->json('total'));

        $this->assertDatabaseHas('notifications', [
            'recipient_id' => '+79161234567',
            'channel' => 'sms',
            'priority' => 'transactional',
        ]);
    }

    public function test_rejects_invalid_channel(): void
    {
        $payload = [
            'channel' => 'telegram',
            'message' => 'Test',
            'recipient_ids' => ['user-1'],
        ];

        $response = $this->postJson('/api/notifications/send', $payload);

        $response->assertStatus(422);
    }

    public function test_rejects_empty_recipients(): void
    {
        $payload = [
            'channel' => 'email',
            'message' => 'Test',
            'recipient_ids' => [],
        ];

        $response = $this->postJson('/api/notifications/send', $payload);

        $response->assertStatus(422);
    }

    public function test_rejects_missing_message(): void
    {
        $payload = [
            'channel' => 'email',
            'recipient_ids' => ['user-1'],
        ];

        $response = $this->postJson('/api/notifications/send', $payload);

        $response->assertStatus(422);
    }

    public function test_idempotency_prevents_duplicate_sends(): void
    {
        $idempotencyKey = 'unique-key-' . uniqid();

        $payload = [
            'channel' => 'email',
            'message' => 'Idempotent message',
            'recipient_ids' => ['user-1'],
            'idempotency_key' => $idempotencyKey,
        ];

        $firstResponse = $this->postJson('/api/notifications/send', $payload);
        $firstResponse->assertStatus(201);

        $secondResponse = $this->postJson('/api/notifications/send', $payload);
        $secondResponse->assertStatus(201);

        $this->assertEquals(
            $firstResponse->json('batch_id'),
            $secondResponse->json('batch_id')
        );

        $this->assertEquals(
            $firstResponse->json('notification_ids'),
            $secondResponse->json('notification_ids')
        );
    }

    public function test_can_query_subscriber_history(): void
    {
        Notification::create([
            'recipient_id' => 'user-history',
            'channel' => 'email',
            'message' => 'History test',
            'priority' => 'marketing',
            'idempotency_key' => 'hist-key-1',
            'status' => 'delivered',
            'delivered_at' => now(),
        ]);

        Notification::create([
            'recipient_id' => 'user-history',
            'channel' => 'sms',
            'message' => 'History test 2',
            'priority' => 'transactional',
            'idempotency_key' => 'hist-key-2',
            'status' => 'sent',
            'sent_at' => now(),
        ]);

        $response = $this->getJson('/api/notifications/subscriber/user-history');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'recipient_id',
                'total',
                'notifications',
            ]);

        $this->assertEquals(2, $response->json('total'));
        $this->assertEquals('user-history', $response->json('recipient_id'));
    }

    public function test_can_query_single_notification_status(): void
    {
        $notification = Notification::create([
            'recipient_id' => 'user-single',
            'channel' => 'email',
            'message' => 'Single query test',
            'priority' => 'marketing',
            'idempotency_key' => 'single-key',
            'status' => 'queued',
        ]);

        $response = $this->getJson("/api/notifications/{$notification->id}");

        $response->assertStatus(200)
            ->assertJsonPath('data.id', $notification->id)
            ->assertJsonPath('data.status', 'queued');
    }

    public function test_returns_404_for_nonexistent_notification(): void
    {
        $response = $this->getJson('/api/notifications/nonexistent-id');

        $response->assertStatus(404);
    }
}
