<?php

declare(strict_types=1);

namespace App\Repository;

use App\Enum\AccessScope;
use Doctrine\DBAL\Connection;

final readonly class ClientMembershipRepository
{
    public function __construct(private Connection $connection)
    {
    }

    public function findScope(string $userId, string $clientAccountId): ?AccessScope
    {
        $scope = $this->connection->fetchOne(
            'SELECT access_scope FROM client_memberships WHERE user_id = :user AND client_account_id = :account',
            ['user' => $userId, 'account' => $clientAccountId],
        );

        return \is_string($scope) ? AccessScope::from($scope) : null;
    }

    /**
     * @return array<string, AccessScope> client_account_id => access_scope
     */
    public function findScopesByAccount(string $userId): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT client_account_id, access_scope FROM client_memberships WHERE user_id = :user',
            ['user' => $userId],
        );

        $scopes = [];
        foreach ($rows as $row) {
            $scopes[Row::string($row, 'client_account_id')] = AccessScope::from(Row::string($row, 'access_scope'));
        }

        return $scopes;
    }
}
