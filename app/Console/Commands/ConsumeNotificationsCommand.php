<?php

namespace App\Console\Commands;

use App\Services\NotificationService;
use App\Services\QueueService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ConsumeNotificationsCommand extends Command
{
    protected $signature = 'notifications:consume
        {--queue=transactional : Queue to consume (transactional, marketing, or all)}
        {--prefetch=1 : Number of messages to prefetch}';

    protected $description = 'Consume notifications from RabbitMQ queues';

    public function handle(NotificationService $notificationService, QueueService $queueService): void
    {
        $this->info('Starting notification consumer...');

        $queueOption = $this->option('queue');
        $prefetch = (int) $this->option('prefetch');

        $queues = match ($queueOption) {
            'transactional' => [config('services.rabbitmq.queues.transactional')],
            'marketing' => [config('services.rabbitmq.queues.marketing')],
            'all' => [
                config('services.rabbitmq.queues.transactional'),
                config('services.rabbitmq.queues.marketing'),
            ],
            default => [config('services.rabbitmq.queues.transactional')],
        };

        $this->info('Consuming queues: ' . implode(', ', $queues));

        $callback = function ($msg) use ($notificationService) {
            $payload = json_decode($msg->body, true);
            Log::info('[Consumer] Processing notification', [
                'notification_id' => $payload['notification_id'] ?? 'unknown',
            ]);
            $notificationService->processNotification($payload);
        };

        foreach ($queues as $queueName) {
            $this->info("Starting consumer for queue: {$queueName}");
            try {
                $queueService->consume($queueName, $callback, $prefetch);
            } catch (\Throwable $e) {
                Log::error('[Consumer] Queue consumer failed, moving to next', [
                    'queue' => $queueName,
                    'error' => $e->getMessage(),
                ]);
                $this->error("Consumer failed for {$queueName}: {$e->getMessage()}");
            }
        }

        $queueService->close();
    }
}
