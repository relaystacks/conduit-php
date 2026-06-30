<?php

declare(strict_types=1);

namespace RelayStack\Conduit;

interface TransportInterface
{
    /**
     * @param array<string, mixed> $data
     */
    public function send(string $channel, string $event, array $data = []): bool;
}
