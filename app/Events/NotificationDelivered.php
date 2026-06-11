<?php

namespace App\Events;

use App\Models\Notification;
use Illuminate\Foundation\Events\Dispatchable;

class NotificationDelivered
{
    use Dispatchable;

    public function __construct(
        public readonly Notification $notification,
    ) {}
}
