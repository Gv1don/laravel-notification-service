<?php

namespace App\Services\Providers;

use Illuminate\Support\Facades\Log;

class SmsProvider implements NotificationProviderInterface
{
    private string $apiKey;
    private string $providerUrl;

    public function __construct()
    {
        $this->apiKey = config('services.sms.api_key');
        $this->providerUrl = config('services.sms.provider_url');
    }

    public function send(string $recipient, string $message, array $options = []): array
    {
        Log::info('[SmsProvider] Sending SMS', [
            'recipient' => $recipient,
            'message_length' => strlen($message),
        ]);

        $success = (bool) random_int(0, 1);

        if ($success) {
            return [
                'success' => true,
                'provider' => 'sms_mock',
                'provider_message_id' => 'sms_' . bin2hex(random_bytes(16)),
                'timestamp' => now()->toIso8601String(),
            ];
        }

        throw new \RuntimeException('SMS provider temporarily unavailable');
    }
}
