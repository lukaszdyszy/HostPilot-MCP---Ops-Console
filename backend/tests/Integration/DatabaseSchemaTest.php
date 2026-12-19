<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Wymaga bazy testowej po migracji (doctrine:migrations:migrate --env=test).
 */
final class DatabaseSchemaTest extends KernelTestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
    }

    public function testAllTablesExist(): void
    {
        $tables = $this->connection->createSchemaManager()->introspectTableNames();
        $names = array_map(static fn ($name): string => $name->getUnqualifiedName()->getValue(), $tables);

        foreach (['users', 'client_accounts', 'client_memberships', 'hosting_services', 'async_jobs', 'pending_approvals', 'audit_logs'] as $expected) {
            self::assertContains($expected, $names);
        }
    }

    public function testRoleCheckConstraintRejectsUnknownRole(): void
    {
        $this->connection->beginTransaction();
        try {
            $this->expectException(DriverException::class);
            $this->connection->executeStatement(
                "INSERT INTO users (id, email, password_hash, role) VALUES (gen_random_uuid(), 'x@example.test', 'x', 'superuser')",
            );
        } finally {
            $this->connection->rollBack();
        }
    }
}
