<?php

declare(strict_types=1);

namespace App\Repository;

use App\Enum\UserRole;
use Doctrine\DBAL\Connection;

final readonly class UserRepository
{
    public function __construct(private Connection $connection)
    {
    }

    /**
     * @return array{role: UserRole, isActive: bool}|null
     */
    public function findActorStatus(string $userId): ?array
    {
        $row = $this->connection->fetchAssociative('SELECT role, is_active FROM users WHERE id = :id', ['id' => $userId]);
        if (false === $row) {
            return null;
        }

        return ['role' => UserRole::from(Row::string($row, 'role')), 'isActive' => Row::bool($row, 'is_active')];
    }
}
