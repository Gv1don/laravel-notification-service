<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class DeduplicationService
{
    private const TTL_SECONDS = 86400;

    public function isProcessed(string $idempotencyKey): bool
    {
        return Cache::has($this->key($idempotencyKey));
    }

    public function markProcessed(string $idempotencyKey, array $result): void
    {
        Cache::put(
            $this->key($idempotencyKey),
            $result,
            now()->addSeconds(self::TTL_SECONDS)
        );

        Log::debug('[Deduplication] Key marked as processed', [
            'idempotency_key' => $idempotencyKey,
        ]);
    }

    public function getResult(string $idempotencyKey): ?array
    {
        return Cache::get($this->key($idempotencyKey));
    }

    private function key(string $idempotencyKey): string
    {
        return "idempotency:{$idempotencyKey}";
    }
}
