<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Schemat początkowy HostPilot: użytkownicy, konta klientów, usługi,
 * zadania asynchroniczne, kolejka zatwierdzeń (human-in-the-loop) i audit log.
 */
final class Version20261213000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Initial HostPilot schema (users, client accounts, hosting services, async jobs, pending approvals, audit logs)';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform,
            'Migration can only be executed safely on PostgreSQL.',
        );

        // Użytkownicy panelu / operatorzy (np. viewer, support_agent, admin)
        $this->addSql(<<<'SQL'
            CREATE TABLE users (
                id UUID PRIMARY KEY,
                email VARCHAR(255) NOT NULL UNIQUE,
                password_hash VARCHAR(255) NOT NULL,
                role VARCHAR(32) NOT NULL CHECK (role IN ('viewer', 'support_agent', 'admin')),
                is_active BOOLEAN NOT NULL DEFAULT TRUE,
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
            )
            SQL);

        // Konta klientów (np. właściciele stron / sklepów)
        $this->addSql(<<<'SQL'
            CREATE TABLE client_accounts (
                id UUID PRIMARY KEY,
                name VARCHAR(255) NOT NULL,
                slug VARCHAR(120) NOT NULL UNIQUE,
                plan_tier VARCHAR(32) NOT NULL CHECK (plan_tier IN ('starter', 'business', 'ecommerce_pro')),
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
            )
            SQL);

        // Powiązanie użytkownika z kontem klienta oraz zakres uprawnień
        $this->addSql(<<<'SQL'
            CREATE TABLE client_memberships (
                id UUID PRIMARY KEY,
                user_id UUID NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                client_account_id UUID NOT NULL REFERENCES client_accounts(id) ON DELETE CASCADE,
                access_scope VARCHAR(32) NOT NULL CHECK (access_scope IN ('read_only', 'operations', 'full_admin')),
                UNIQUE (user_id, client_account_id)
            )
            SQL);

        // Usługi hostingowe / sklepy przypisane do klienta
        $this->addSql(<<<'SQL'
            CREATE TABLE hosting_services (
                id UUID PRIMARY KEY,
                client_account_id UUID NOT NULL REFERENCES client_accounts(id) ON DELETE CASCADE,
                domain_name VARCHAR(255) NOT NULL UNIQUE,
                service_type VARCHAR(32) NOT NULL CHECK (service_type IN ('web_hosting', 'woocommerce', 'custom_app')),
                status VARCHAR(32) NOT NULL CHECK (status IN ('healthy', 'degraded', 'maintenance', 'suspended')),
                ssl_expires_at TIMESTAMPTZ,
                php_version VARCHAR(16),
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
            )
            SQL);

        // Zadania asynchroniczne (np. tworzenie backupu, audyt konfiguracji, odświeżenie SSL)
        $this->addSql(<<<'SQL'
            CREATE TABLE async_jobs (
                id UUID PRIMARY KEY,
                hosting_service_id UUID NOT NULL REFERENCES hosting_services(id) ON DELETE CASCADE,
                requested_by_user_id UUID REFERENCES users(id) ON DELETE SET NULL,
                job_type VARCHAR(64) NOT NULL,
                status VARCHAR(32) NOT NULL CHECK (status IN ('queued', 'running', 'completed', 'failed', 'rejected')),
                payload JSONB NOT NULL DEFAULT '{}'::jsonb,
                result_summary JSONB,
                error_message TEXT,
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                completed_at TIMESTAMPTZ
            )
            SQL);

        // Kolejka akcji wymagających jawnego zatwierdzenia człowieka (human-in-the-loop)
        $this->addSql(<<<'SQL'
            CREATE TABLE pending_approvals (
                id UUID PRIMARY KEY,
                hosting_service_id UUID NOT NULL REFERENCES hosting_services(id) ON DELETE CASCADE,
                requested_by_user_id UUID NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                tool_name VARCHAR(128) NOT NULL,
                proposed_arguments JSONB NOT NULL,
                risk_level VARCHAR(16) NOT NULL CHECK (risk_level IN ('medium', 'high')),
                status VARCHAR(24) NOT NULL CHECK (status IN ('pending', 'approved', 'rejected', 'expired')),
                decided_by_user_id UUID REFERENCES users(id) ON DELETE SET NULL,
                decided_at TIMESTAMPTZ,
                expires_at TIMESTAMPTZ NOT NULL,
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
            )
            SQL);

        // Audit log wywołań narzędzi i decyzji bezpieczeństwa
        $this->addSql(<<<'SQL'
            CREATE TABLE audit_logs (
                id UUID PRIMARY KEY,
                user_id UUID REFERENCES users(id) ON DELETE SET NULL,
                client_account_id UUID REFERENCES client_accounts(id) ON DELETE SET NULL,
                hosting_service_id UUID REFERENCES hosting_services(id) ON DELETE SET NULL,
                actor_type VARCHAR(24) NOT NULL CHECK (actor_type IN ('user', 'ai_agent_mcp', 'system_worker')),
                action_name VARCHAR(128) NOT NULL,
                decision VARCHAR(24) NOT NULL CHECK (decision IN ('allowed', 'denied', 'pending_approval', 'validation_failed')),
                metadata JSONB NOT NULL DEFAULT '{}'::jsonb,
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
            )
            SQL);

        $this->addSql('CREATE INDEX idx_hosting_services_client ON hosting_services(client_account_id)');
        $this->addSql('CREATE INDEX idx_async_jobs_service_status ON async_jobs(hosting_service_id, status)');
        $this->addSql('CREATE INDEX idx_pending_approvals_status ON pending_approvals(status, expires_at)');
        $this->addSql('CREATE INDEX idx_audit_logs_service_created ON audit_logs(hosting_service_id, created_at DESC)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE audit_logs');
        $this->addSql('DROP TABLE pending_approvals');
        $this->addSql('DROP TABLE async_jobs');
        $this->addSql('DROP TABLE hosting_services');
        $this->addSql('DROP TABLE client_memberships');
        $this->addSql('DROP TABLE client_accounts');
        $this->addSql('DROP TABLE users');
    }
}
