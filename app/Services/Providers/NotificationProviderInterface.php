<?php

namespace App\Services\Providers;

interface NotificationProviderInterface
{
    public function send(string $recipient, string $message, array $options = []): array;
}
