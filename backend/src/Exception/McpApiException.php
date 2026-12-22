<?php

declare(strict_types=1);

namespace App\Exception;

use App\Enum\AuditDecision;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Odmowa lub błąd walidacji w API dla serwera MCP.
 *
 * Do klienta trafia tylko errorCode, publicMessage i lista błędnych pól.
 * Powód szczegółowy (reason) i metadane trafiają wyłącznie do audit_logs.
 */
final class McpApiException extends \RuntimeException implements HttpExceptionInterface
{
    private ?string $auditUserId = null;
    private ?string $clientAccountId = null;
    private ?string $hostingServiceId = null;
    /** @var array<string, mixed> */
    private array $auditMetadata = [];

    /**
     * @param list<string> $fields
     */
    private function __construct(
        private readonly int $statusCode,
        public readonly string $errorCode,
        public readonly string $publicMessage,
        public readonly AuditDecision $decision,
        public readonly string $reason,
        public readonly array $fields = [],
    ) {
        parent::__construct(\sprintf('MCP API %d %s (%s)', $statusCode, $errorCode, $reason));
    }

    public static function unauthenticated(string $reason): self
    {
        return new self(401, 'unauthenticated', 'Brak poprawnego uwierzytelnienia usługi lub kontekstu operatora.', AuditDecision::Denied, $reason);
    }

    public static function forbidden(string $reason): self
    {
        return new self(403, 'access_denied', 'Brak uprawnień do wykonania tej operacji.', AuditDecision::Denied, $reason);
    }

    public static function notFound(string $reason): self
    {
        return new self(404, 'not_found', 'Nie znaleziono zasobu.', AuditDecision::Denied, $reason);
    }

    /**
     * @param list<string> $fields nazwy błędnych pól, bez wartości wejściowych
     */
    public static function validation(array $fields, int $statusCode = 422, string $errorCode = 'validation_failed'): self
    {
        $fields = array_values(array_unique($fields));
        sort($fields);

        return new self($statusCode, $errorCode, 'Nieprawidłowe parametry wywołania.', AuditDecision::ValidationFailed, $errorCode, $fields);
    }

    /**
     * Odrzucenie przez regułę domenową (stan usługi, limit, trwająca operacja).
     */
    public static function rejected(int $statusCode, string $errorCode, string $publicMessage): self
    {
        return new self($statusCode, $errorCode, $publicMessage, AuditDecision::Denied, $errorCode);
    }

    public function withSubject(?string $clientAccountId, ?string $hostingServiceId): self
    {
        $this->clientAccountId = $clientAccountId;
        $this->hostingServiceId = $hostingServiceId;

        return $this;
    }

    public function withAuditUserId(string $userId): self
    {
        $this->auditUserId = $userId;

        return $this;
    }

    /**
     * @param array<string, mixed> $metadata
     */
    public function withAuditMetadata(array $metadata): self
    {
        $this->auditMetadata = $metadata + $this->auditMetadata;

        return $this;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    /**
     * @return array<string, string>
     */
    public function getHeaders(): array
    {
        return [];
    }

    public function getAuditUserId(): ?string
    {
        return $this->auditUserId;
    }

    public function getClientAccountId(): ?string
    {
        return $this->clientAccountId;
    }

    public function getHostingServiceId(): ?string
    {
        return $this->hostingServiceId;
    }

    /**
     * @return array<string, mixed>
     */
    public function getAuditMetadata(): array
    {
        return ['reason' => $this->reason] + ($this->fields !== [] ? ['fields' => $this->fields] : []) + $this->auditMetadata;
    }
}
