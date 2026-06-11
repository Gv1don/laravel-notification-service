<?php

namespace App\Events;

use App\Models\Notification;
use Illuminate\Foundation\Events\Dispatchable;

class NotificationSent
{
    use Dispatchable;

    public function __construct(
        public readonly Notification $notification,
    ) {}
}
