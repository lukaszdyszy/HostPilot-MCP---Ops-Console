<?php

declare(strict_types=1);

namespace App\Service\Mcp;

use App\Enum\AuditDecision;
use App\Enum\McpTool;
use App\Repository\AuditLogRepository;

/**
 * Zapis do audit_logs dla wywołań narzędzi MCP (actor_type = ai_agent_mcp).
 */
final readonly class McpAuditLogger
{
    public const string ACTOR_TYPE = 'ai_agent_mcp';

    public function __construct(private AuditLogRepository $auditLogs)
    {
    }

    /**
     * @param array<string, mixed> $metadata
     */
    public function record(
        McpTool|string $action,
        AuditDecision $decision,
        ?string $userId,
        ?string $clientAccountId = null,
        ?string $hostingServiceId = null,
        array $metadata = [],
    ): void {
        $this->auditLogs->insert(
            self::ACTOR_TYPE,
            $action instanceof McpTool ? $action->value : $action,
            $decision,
            $userId,
            $clientAccountId,
            $hostingServiceId,
            $metadata,
        );
    }
}
