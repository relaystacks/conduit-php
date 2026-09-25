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
     * Version marker for signed frames.
     *
     * v1 signed a body that the receiver had to re-encode to verify. v2 carries the signed body
     * verbatim in an envelope, so verification is a byte comparison of the string that arrived.
     *
     * @var int
     */
    public const FRAME_VERSION = 2;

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
     * The signature covers the exact bytes that go on the wire. The body is serialized once, and
     * that same string is both signed and carried through the frame as `body` — nothing on either
     * side re-encodes it, so the two ends cannot disagree about escaping.
     *
     * That is the whole point: PHP's `json_encode` escapes `/` as `\/` and non-ASCII as `\uXXXX`
     * unless told otherwise, and JavaScript's `JSON.stringify` does neither. A signature computed
     * over one encoding and verified against the other never matches, and the failure is invisible
     * — the frame is simply dropped by the receiver while the write that sent it reported success.
     * Signing a re-derived encoding is the bug; signing the transmitted bytes cannot be.
     *
     * @param  array<string, mixed>  $data
     */
    private function buildFrame(string $channel, string $event, array $data): string
    {
        $flags = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

        $json = json_encode([
            'channel' => $channel,
            'event'   => $event,
            'data'    => $data,
        ], $flags);

        if ($this->secret === null) {
            return $json . "\n";
        }

        return json_encode([
            'v'    => self::FRAME_VERSION,
            'body' => $json,
            'hmac' => hash_hmac('sha256', $json, $this->secret),
        ], $flags) . "\n";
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
