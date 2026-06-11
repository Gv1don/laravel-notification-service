<?php

namespace App\Services\Providers;

use Illuminate\Support\Facades\Log;

class EmailProvider implements NotificationProviderInterface
{
    private string $apiKey;
    private string $providerUrl;

    public function __construct()
    {
        $this->apiKey = config('services.email.api_key');
        $this->providerUrl = config('services.email.provider_url');
    }

    public function send(string $recipient, string $message, array $options = []): array
    {
        Log::info('[EmailProvider] Sending email', [
            'recipient' => $recipient,
            'message_length' => strlen($message),
        ]);

        $success = (bool) random_int(0, 1);

        if ($success) {
            return [
                'success' => true,
                'provider' => 'email_mock',
                'provider_message_id' => 'email_' . bin2hex(random_bytes(16)),
                'timestamp' => now()->toIso8601String(),
            ];
        }

        throw new \RuntimeException('Email provider temporarily unavailable');
    }
}
