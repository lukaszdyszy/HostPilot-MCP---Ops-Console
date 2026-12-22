<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Klucze idempotencji (nagłówek Idempotency-Key) dla zapisów wywoływanych przez serwer MCP.
 * Ponowione wywołanie z tym samym kluczem zwraca zapisaną odpowiedź zamiast tworzyć kolejny
 * async_jobs lub pending_approvals.
 */
final class Version20261219000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add mcp_idempotency_keys for idempotent MCP write endpoints';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform,
            'Migration can only be executed safely on PostgreSQL.',
        );

        // response_status i response_body są uzupełniane w tej samej transakcji co INSERT,
        // więc inne transakcje nigdy nie widzą wiersza bez odpowiedzi.
        $this->addSql(<<<'SQL'
            CREATE TABLE mcp_idempotency_keys (
                user_id UUID NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                idempotency_key UUID NOT NULL,
                tool_name VARCHAR(128) NOT NULL,
                request_hash CHAR(64) NOT NULL,
                response_status SMALLINT,
                response_body JSONB,
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
                PRIMARY KEY (user_id, idempotency_key)
            )
            SQL);
        $this->addSql('CREATE INDEX idx_mcp_idempotency_keys_created ON mcp_idempotency_keys(created_at)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE mcp_idempotency_keys');
    }
}
