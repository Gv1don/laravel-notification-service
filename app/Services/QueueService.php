<?php

namespace App\Services;

use App\Enums\NotificationPriority;
use Illuminate\Support\Facades\Log;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;

class QueueService
{
    private ?AMQPStreamConnection $connection = null;
    private ?AMQPChannel $channel = null;

    private string $host;
    private int $port;
    private string $user;
    private string $password;
    private string $vhost;

    public function __construct()
    {
        $this->host = config('queue.connections.rabbitmq.host', '127.0.0.1');
        $this->port = (int) config('queue.connections.rabbitmq.port', 5672);
        $this->user = config('queue.connections.rabbitmq.user', 'guest');
        $this->password = config('queue.connections.rabbitmq.password', 'guest');
        $this->vhost = config('queue.connections.rabbitmq.vhost', '/');
    }

    public function getQueueName(NotificationPriority $priority): string
    {
        return match ($priority) {
            NotificationPriority::Transactional => config('services.rabbitmq.queues.transactional', 'notifications.transactional'),
            NotificationPriority::Marketing => config('services.rabbitmq.queues.marketing', 'notifications.marketing'),
        };
    }

    public function publish(string $queueName, array $payload, NotificationPriority $priority): void
    {
        $channel = $this->getChannel();

        $channel->queue_declare($queueName, passive: false, durable: true, exclusive: false, auto_delete: false);

        $message = new AMQPMessage(
            json_encode($payload),
            [
                'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
                'content_type' => 'application/json',
                'priority' => $priority === NotificationPriority::Transactional ? 10 : 1,
            ]
        );

        $channel->basic_publish($message, '', $queueName);

        Log::info('[QueueService] Message published', [
            'queue' => $queueName,
            'priority' => $priority->value,
            'notification_id' => $payload['notification_id'] ?? null,
        ]);
    }

    public function consume(string $queueName, callable $callback, int $prefetchCount = 1): void
    {
        $channel = $this->getChannel();

        $channel->queue_declare($queueName, passive: false, durable: true, exclusive: false, auto_delete: false);
        $channel->basic_qos(null, $prefetchCount, null);

        $channel->basic_consume(
            queue: $queueName,
            callback: function (AMQPMessage $msg) use ($callback, $channel) {
                try {
                    $callback($msg);
                    $channel->basic_ack($msg->getDeliveryTag());
                } catch (\Throwable $e) {
                    Log::error('[QueueService] Consumer error, sending nack', [
                        'error' => $e->getMessage(),
                        'delivery_tag' => $msg->getDeliveryTag(),
                    ]);
                    $channel->basic_nack($msg->getDeliveryTag(), requeue: true);
                }
            }
        );

        while ($channel->is_consuming()) {
            $channel->wait();
        }
    }

    public function getChannel(): AMQPChannel
    {
        if ($this->channel === null || !$this->channel->is_open()) {
            $this->connect();
        }
        return $this->channel;
    }

    public function close(): void
    {
        try {
            $this->channel?->close();
            $this->connection?->close();
        } catch (\Throwable $e) {
            Log::warning('[QueueService] Error closing connection', ['error' => $e->getMessage()]);
        }
    }

    private function connect(): void
    {
        $this->connection = new AMQPStreamConnection(
            $this->host,
            $this->port,
            $this->user,
            $this->password,
            $this->vhost
        );
        $this->channel = $this->connection->channel();
    }
}
