<?php

declare(strict_types=1);

namespace App\Model;

use App\Enum\PlanTier;
use App\Enum\ServiceStatus;
use App\Enum\ServiceType;
use App\Support\Iso8601;

final readonly class HostingService
{
    public function __construct(
        public string $id,
        public string $clientAccountId,
        public string $domainName,
        public ServiceType $serviceType,
        public ServiceStatus $status,
        public ?\DateTimeImmutable $sslExpiresAt,
        public ?string $phpVersion,
        public PlanTier $planTier,
    ) {
    }

    /**
     * Kształt zgodny z HostingServiceOut w mcp-server/src/hostpilot_mcp/schemas.py.
     *
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'client_account_id' => $this->clientAccountId,
            'domain_name' => $this->domainName,
            'service_type' => $this->serviceType->value,
            'status' => $this->status->value,
            'ssl_expires_at' => Iso8601::format($this->sslExpiresAt),
            'php_version' => $this->phpVersion,
        ];
    }
}
