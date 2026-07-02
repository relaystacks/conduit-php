<?php

declare(strict_types=1);

namespace RelayStacks\Conduit;

/**
 * Contract for delivering broadcast messages from PHP to the relay server.
 */
interface TransportInterface
{
    /**
     * Send a broadcast message to the relay server.
     *
     * @param  string               $channel  Channel name (e.g. "presence-chat.1")
     * @param  string               $event    Broadcast event name
     * @param  array<string, mixed>  $data     Arbitrary event payload
     * @return bool  True if the message was delivered successfully
     */
    public function send(string $channel, string $event, array $data = []): bool;
}
