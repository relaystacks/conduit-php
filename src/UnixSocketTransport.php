<?php

declare(strict_types=1);

namespace RelayStack\Conduit;

class UnixSocketTransport implements TransportInterface
{
    public function __construct(
        private readonly string  $socketPath,
        private readonly int     $timeout = 2,
        private readonly ?string $secret  = null,
    ) {}

    public function send(string $channel, string $event, array $data = []): bool
    {
        $frame = $this->buildFrame($channel, $event, $data);
        return $this->writeToSocket($frame);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function buildFrame(string $channel, string $event, array $data): string
    {
        $body = [
            'channel' => $channel,
            'event'   => $event,
            'data'    => $data,
        ];

        if ($this->secret !== null) {
            $json         = json_encode($body, JSON_THROW_ON_ERROR);
            $body['hmac'] = hash_hmac('sha256', $json, $this->secret);
        }

        return json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) . "\n";
    }

    private function writeToSocket(string $frame): bool
    {
        $errorCode    = 0;
        $errorMessage = '';

        $socket = @stream_socket_client(
            "unix://{$this->socketPath}",
            $errorCode,
            $errorMessage,
            $this->timeout,
        );

        if ($socket === false) {
            return false;
        }

        stream_set_timeout($socket, $this->timeout);

        $written = @fwrite($socket, $frame);
        fclose($socket);

        return $written !== false && $written === strlen($frame);
    }
}
