<?php

declare(strict_types=1);

namespace App\Http;

use App\Exception\McpApiException;
use App\Support\Uuid;
use Symfony\Component\HttpFoundation\Request;

/**
 * Nagłówki i atrybuty żądań do /api/internal/mcp.
 */
final class McpRequest
{
    public const string PATH_PREFIX = '/api/internal/mcp';
    public const string HEADER_SERVICE_TOKEN = 'X-MCP-Service-Token';
    public const string HEADER_ACTOR_USER_ID = 'X-Actor-User-Id';
    public const string HEADER_IDEMPOTENCY_KEY = 'Idempotency-Key';
    public const string HEADER_IDEMPOTENT_REPLAY = 'Idempotent-Replayed';

    /** Atrybut ustawiany przez McpAuthenticationListener po poprawnym uwierzytelnieniu. */
    public const string ATTR_ACTOR = '_mcp_actor';
    /** Domyślna wartość trasy z nazwą narzędzia MCP (audit_logs.action_name). */
    public const string ATTR_TOOL = '_mcp_tool';

    private const int MAX_BODY_BYTES = 16384;

    public static function isMcpPath(Request $request): bool
    {
        $path = $request->getPathInfo();

        return $path === self::PATH_PREFIX || str_starts_with($path, self::PATH_PREFIX.'/');
    }

    public static function serviceId(string $raw): string
    {
        return Uuid::normalize($raw) ?? throw McpApiException::validation(['serviceId']);
    }

    public static function idempotencyKey(Request $request): string
    {
        $raw = $request->headers->get(self::HEADER_IDEMPOTENCY_KEY);
        if (null === $raw || '' === $raw) {
            throw McpApiException::validation([self::HEADER_IDEMPOTENCY_KEY], 400, 'idempotency_key_required');
        }

        return Uuid::normalizeV4($raw)
            ?? throw McpApiException::validation([self::HEADER_IDEMPOTENCY_KEY], 400, 'idempotency_key_invalid');
    }

    /**
     * Treść żądania jako obiekt JSON. Pusta treść oznacza pusty obiekt.
     *
     * @return array<string, mixed>
     */
    public static function jsonBody(Request $request): array
    {
        $content = $request->getContent();
        if ('' === trim($content)) {
            return [];
        }
        if (\strlen($content) > self::MAX_BODY_BYTES) {
            throw McpApiException::validation(['<body>'], 413, 'payload_too_large');
        }

        try {
            $decoded = json_decode($content, true, 16, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw McpApiException::validation(['<body>'], 400, 'malformed_json');
        }

        if (!\is_array($decoded) || ([] !== $decoded && array_is_list($decoded))) {
            throw McpApiException::validation(['<body>'], 400, 'malformed_json');
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }
}
