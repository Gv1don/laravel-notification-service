<?php

namespace App\Models;

use App\Enums\NotificationChannel;
use App\Enums\NotificationPriority;
use App\Enums\NotificationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Notification extends Model
{
    protected $table = 'notifications';

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'id',
        'recipient_id',
        'recipient_address',
        'channel',
        'message',
        'priority',
        'status',
        'batch_id',
        'idempotency_key',
        'attempts',
        'max_attempts',
        'provider_response',
        'error_message',
        'queued_at',
        'sent_at',
        'delivered_at',
        'discarded_at',
    ];

    protected $casts = [
        'channel' => NotificationChannel::class,
        'priority' => NotificationPriority::class,
        'status' => NotificationStatus::class,
        'attempts' => 'integer',
        'max_attempts' => 'integer',
        'provider_response' => 'array',
        'queued_at' => 'datetime',
        'sent_at' => 'datetime',
        'delivered_at' => 'datetime',
        'discarded_at' => 'datetime',
    ];

    protected static function boot(): void
    {
        parent::boot();
        static::creating(function (Notification $notification) {
            if (empty($notification->id)) {
                $notification->id = (string) Str::uuid();
            }
            if (empty($notification->status)) {
                $notification->status = NotificationStatus::Queued;
            }
        });
    }

    public function isRetryable(): bool
    {
        return $this->attempts < $this->max_attempts;
    }

    public function markSent(string $providerResponse = null): void
    {
        $this->status = NotificationStatus::Sent;
        $this->sent_at = now();
        $this->provider_response = $providerResponse ? json_decode($providerResponse, true) : null;
        $this->save();
    }

    public function markDelivered(): void
    {
        $this->status = NotificationStatus::Delivered;
        $this->delivered_at = now();
        $this->save();
    }

    public function markDiscarded(string $errorMessage = null): void
    {
        $this->status = NotificationStatus::Discarded;
        $this->discarded_at = now();
        $this->error_message = $errorMessage;
        $this->save();
    }

    public function incrementAttempts(): void
    {
        $this->attempts++;
        $this->save();
    }
}
