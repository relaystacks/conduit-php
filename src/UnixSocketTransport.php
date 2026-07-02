<?php

declare(strict_types=1);

namespace RelayStacks\Conduit;

/**
 * Sends newline-delimited JSON frames over a Unix domain socket.
 *
 * Optionally signs each frame with HMAC-SHA256 when a shared secret is provided.
 *
 * @see TransportInterface
 */
class UnixSocketTransport implements TransportInterface
{
    /**
     * @param  string       $socketPath  Absolute path to the Unix socket file
     * @param  int          $timeout     Connect and write timeout in seconds
     * @param  string|null  $secret      Shared HMAC-SHA256 secret (null = unsigned)
     */
    public function __construct(
        private readonly string  $socketPath,
        private readonly int     $timeout = 2,
        private readonly ?string $secret  = null,
    ) {}

    /**
     * @param  string               $channel
     * @param  string               $event
     * @param  array<string, mixed>  $data
     * @return bool  True if the full frame was written to the socket
     */
    public function send(string $channel, string $event, array $data = []): bool
    {
        $frame = $this->buildFrame($channel, $event, $data);
        return $this->writeToSocket($frame);
    }

    /**
     * Build a newline-delimited JSON frame, optionally HMAC-signed.
     *
     * The HMAC is computed over the JSON of {channel, event, data} before the
     * hmac field is appended, so the verifier must strip the hmac key and
     * re-encode the remaining body to reproduce the signature.
     *
     * @param  array<string, mixed>  $data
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

    /**
     * Open a stream_socket_client connection and write the frame.
     *
     * @return bool  True only if the full frame was written without error
     */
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
