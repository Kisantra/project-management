<?php

namespace App\Broadcasting;

use Illuminate\Broadcasting\Broadcasters\NullBroadcaster;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class UnconfiguredBroadcaster extends NullBroadcaster
{
    public function __construct(
        private readonly string $connection,
        private readonly array $missing,
    ) {}

    public function auth($request): never
    {
        throw new AccessDeniedHttpException;
    }

    public function broadcast(array $channels, $event, array $payload = []): void
    {
        // Warn on a skipped delivery, without logging chat contents or credentials.
        Log::warning('Broadcast skipped due to incomplete configuration.', [
            'connection' => $this->connection,
            'missing' => $this->missing,
        ]);
    }
}
