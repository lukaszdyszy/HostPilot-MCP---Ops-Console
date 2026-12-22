<?php

declare(strict_types=1);

namespace App\Http;

use Symfony\Component\HttpFoundation\JsonResponse;

final readonly class McpResult
{
    /**
     * @param array<string, mixed> $body
     */
    public function __construct(
        public int $status,
        public array $body,
        public bool $replayed = false,
    ) {
    }

    public function toResponse(): JsonResponse
    {
        $headers = $this->replayed ? [McpRequest::HEADER_IDEMPOTENT_REPLAY => 'true'] : [];

        return new JsonResponse($this->body, $this->status, $headers);
    }
}
