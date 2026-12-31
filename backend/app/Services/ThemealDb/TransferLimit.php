<?php

namespace App\Services\ThemealDb;

use RuntimeException;

/**
 * Stops a download as soon as more than the allowed number of bytes arrived,
 * whatever `Content-Length` says. Use one instance per request.
 *
 * Compression is not negotiated, so the counted bytes are the stored bytes. The
 * time limit of the whole transfer is the request `timeout` (cURL handler; do
 * not combine these options with `stream`, which limits single reads only).
 */
final class TransferLimit
{
    public bool $exceeded = false;

    public function __construct(
        public readonly int $maxBytes,
    ) {}

    /**
     * @return array<string, mixed> Guzzle request options
     */
    public function options(): array
    {
        return [
            'decode_content' => false,
            'progress' => function (mixed $total, mixed $downloaded): void {
                if ($downloaded > $this->maxBytes) {
                    $this->exceeded = true;

                    throw new RuntimeException('The response is too large.');
                }
            },
        ];
    }
}
