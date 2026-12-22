<?php

declare(strict_types=1);

namespace App\Tests\Integration\Mcp;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Wymaga bazy testowej po migracji (doctrine:migrations:migrate --env=test).
 * Każdy test czyści tabele aplikacji i wstawia własne dane.
 */
final class McpEndpointsTest extends WebTestCase
{
    private const string AGENT = '11111111-1111-4111-8111-111111111111';
    private const string VIEWER = '22222222-2222-4222-8222-222222222222';
    private const string INACTIVE = '33333333-3333-4333-8333-333333333333';

    private const string ACCOUNT_A = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
    private const string ACCOUNT_B = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
    private const string ACCOUNT_C = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc';

    private const string SVC_A1 = 'a1a1a1a1-0000-4000-8000-000000000001';
    private const string SVC_A2 = 'a2a2a2a2-0000-4000-8000-000000000002';
    private const string SVC_B1 = 'b1b1b1b1-0000-4000-8000-000000000003';
    private const string SVC_C1 = 'c1c1c1c1-0000-4000-8000-000000000004';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $db = $this->db();
        $db->executeStatement('TRUNCATE users, client_accounts, client_memberships, hosting_services, async_jobs, pending_approvals, audit_logs, mcp_idempotency_keys CASCADE');

        foreach ([[self::AGENT, 'support_agent', true], [self::VIEWER, 'viewer', true], [self::INACTIVE, 'support_agent', false]] as [$id, $role, $active]) {
            $db->insert('users', ['id' => $id, 'email' => $role.'-'.substr($id, 0, 4).'@example.test', 'password_hash' => 'x', 'role' => $role, 'is_active' => $active ? 'true' : 'false']);
        }
        foreach ([[self::ACCOUNT_A, 'starter'], [self::ACCOUNT_B, 'business'], [self::ACCOUNT_C, 'ecommerce_pro']] as [$id, $tier]) {
            $db->insert('client_accounts', ['id' => $id, 'name' => 'Account '.$tier, 'slug' => 'account-'.$tier, 'plan_tier' => $tier]);
        }
        foreach ([
            [self::AGENT, self::ACCOUNT_A, 'operations'],
            [self::AGENT, self::ACCOUNT_B, 'read_only'],
            [self::VIEWER, self::ACCOUNT_A, 'full_admin'],
            [self::INACTIVE, self::ACCOUNT_A, 'operations'],
        ] as $i => [$user, $account, $scope]) {
            $db->insert('client_memberships', ['id' => \sprintf('99999999-0000-4000-8000-%012d', $i), 'user_id' => $user, 'client_account_id' => $account, 'access_scope' => $scope]);
        }
        $sslSoon = (new \DateTimeImmutable('+10 days'))->format(\DATE_ATOM);
        foreach ([
            [self::SVC_A1, self::ACCOUNT_A, 'shop-a.example.test', 'woocommerce', 'healthy', $sslSoon],
            [self::SVC_A2, self::ACCOUNT_A, 'suspended-a.example.test', 'web_hosting', 'suspended', null],
            [self::SVC_B1, self::ACCOUNT_B, 'site-b.example.test', 'web_hosting', 'healthy', null],
            [self::SVC_C1, self::ACCOUNT_C, 'app-c.example.test', 'custom_app', 'healthy', null],
        ] as [$id, $account, $domain, $type, $status, $ssl]) {
            $db->insert('hosting_services', ['id' => $id, 'client_account_id' => $account, 'domain_name' => $domain, 'service_type' => $type, 'status' => $status, 'ssl_expires_at' => $ssl, 'php_version' => '8.3']);
        }
    }

    public function testRejectsMissingServiceTokenAndAuditsDenial(): void
    {
        [$status, $body] = $this->call('GET', '/services', token: null);

        self::assertSame(401, $status);
        self::assertSame('unauthenticated', self::field($body, 'error', 'code'));
        $audit = $this->lastAudit();
        self::assertSame(['list_client_services', 'denied', null], [$audit['action_name'], $audit['decision'], $audit['user_id']]);
        self::assertSame('invalid_service_token', self::field($audit['metadata'], 'reason'));
    }

    public function testRejectsUnknownAndInactiveActors(): void
    {
        self::assertSame(401, $this->call('GET', '/services', actor: '44444444-4444-4444-8444-444444444444')[0]);
        self::assertSame('unknown_actor', self::field($this->lastAudit()['metadata'], 'reason'));

        self::assertSame(401, $this->call('GET', '/services', actor: self::INACTIVE)[0]);
        $audit = $this->lastAudit();
        self::assertSame(self::INACTIVE, $audit['user_id']);
        self::assertSame('inactive_actor', self::field($audit['metadata'], 'reason'));
    }

    public function testListsOnlyServicesOfAccountsWithMembership(): void
    {
        [$status, $body] = $this->call('GET', '/services');

        self::assertSame(200, $status);
        $items = self::field($body, 'items');
        self::assertIsArray($items);
        $domains = array_map(static fn (mixed $item): mixed => self::field($item, 'domain_name'), $items);
        self::assertSame(['shop-a.example.test', 'site-b.example.test', 'suspended-a.example.test'], $domains);
        self::assertSame('allowed', $this->lastAudit()['decision']);
    }

    public function testRejectsUnknownQueryParameter(): void
    {
        [$status, $body] = $this->call('GET', '/services?owner=me');

        self::assertSame(422, $status);
        self::assertSame(['owner'], self::field($body, 'error', 'fields'));
        self::assertSame('validation_failed', $this->lastAudit()['decision']);
    }

    public function testForeignServiceLooksLikeMissingServiceButIsAudited(): void
    {
        [$status, $body] = $this->call('GET', '/services/'.self::SVC_C1.'/diagnostics');

        self::assertSame(404, $status);
        self::assertSame('not_found', self::field($body, 'error', 'code'));
        $audit = $this->lastAudit();
        self::assertSame(['denied', self::SVC_C1], [$audit['decision'], $audit['hosting_service_id']]);
        self::assertSame('no_membership', self::field($audit['metadata'], 'reason'));
    }

    public function testDiagnosticsReportSslStateAndRecentJobs(): void
    {
        $this->insertJob(self::SVC_A1, 'health_audit', 'completed', '-1 hour');

        [$status, $body] = $this->call('GET', '/services/'.self::SVC_A1.'/diagnostics');

        self::assertSame(200, $status);
        self::assertSame('expiring_soon', self::field($body, 'ssl', 'state'));
        self::assertSame('health_audit', self::field($body, 'recent_jobs', 0, 'job_type'));
        self::assertArrayNotHasKey('error_message', (array) self::field($body, 'recent_jobs', 0));
    }

    public function testMalformedServiceIdIsValidationError(): void
    {
        [$status, $body] = $this->call('GET', '/services/1%20OR%201=1/diagnostics');

        self::assertSame(422, $status);
        self::assertSame(['serviceId'], self::field($body, 'error', 'fields'));
    }

    public function testViewerCannotScheduleHealthAudit(): void
    {
        [$status] = $this->call('POST', '/services/'.self::SVC_A1.'/audits', [], actor: self::VIEWER, idempotencyKey: self::uuid4());

        self::assertSame(403, $status);
        self::assertSame(0, $this->rowCount('async_jobs'));
        $audit = $this->lastAudit();
        self::assertSame(['denied', self::VIEWER], [$audit['decision'], $audit['user_id']]);
        self::assertSame('insufficient_permissions', self::field($audit['metadata'], 'reason'));
    }

    public function testReadOnlyScopeCannotCreateBackup(): void
    {
        [$status] = $this->call('POST', '/services/'.self::SVC_B1.'/backups', [], idempotencyKey: self::uuid4());

        self::assertSame(403, $status);
        self::assertSame(0, $this->rowCount('async_jobs'));
    }

    public function testWriteRequiresIdempotencyKey(): void
    {
        [$status, $body] = $this->call('POST', '/services/'.self::SVC_A1.'/audits', []);

        self::assertSame(400, $status);
        self::assertSame('idempotency_key_required', self::field($body, 'error', 'code'));
        $audit = $this->lastAudit();
        self::assertSame('validation_failed', $audit['decision']);
        self::assertSame(self::SVC_A1, self::field($audit['metadata'], 'requested_service_id'));
    }

    public function testRetriedHealthAuditReturnsTheSameJob(): void
    {
        $key = self::uuid4();
        [$firstStatus, $first] = $this->call('POST', '/services/'.self::SVC_A1.'/audits', ['checks' => ['ssl', 'php']], idempotencyKey: $key);
        [$secondStatus, $second] = $this->call('POST', '/services/'.self::SVC_A1.'/audits', ['checks' => ['php', 'ssl']], idempotencyKey: $key);

        self::assertSame([202, 202], [$firstStatus, $secondStatus]);
        self::assertSame(self::field($first, 'job', 'id'), self::field($second, 'job', 'id'));
        self::assertSame('true', $this->client->getResponse()->headers->get('Idempotent-Replayed'));
        self::assertSame(1, $this->rowCount('async_jobs'));
        self::assertTrue(self::field($this->lastAudit()['metadata'], 'idempotent_replay'));
    }

    public function testReusedIdempotencyKeyWithOtherArgumentsIsRejected(): void
    {
        $key = self::uuid4();
        $this->call('POST', '/services/'.self::SVC_A1.'/audits', ['checks' => ['ssl']], idempotencyKey: $key);
        [$status, $body] = $this->call('POST', '/services/'.self::SVC_A1.'/audits', ['checks' => ['php']], idempotencyKey: $key);

        self::assertSame(422, $status);
        self::assertSame('idempotency_key_reused', self::field($body, 'error', 'code'));
        self::assertSame(1, $this->rowCount('async_jobs'));
    }

    public function testSecondBackupWhileFirstIsQueuedIsRejected(): void
    {
        [$firstStatus, $first] = $this->call('POST', '/services/'.self::SVC_A1.'/backups', ['backup_type' => 'database'], idempotencyKey: self::uuid4());
        [$secondStatus, $second] = $this->call('POST', '/services/'.self::SVC_A1.'/backups', ['backup_type' => 'database'], idempotencyKey: self::uuid4());

        self::assertSame(202, $firstStatus);
        self::assertSame('queued', self::field($first, 'job', 'status'));
        self::assertSame(409, $secondStatus);
        self::assertSame('backup_in_progress', self::field($second, 'error', 'code'));
        self::assertSame(1, $this->rowCount('async_jobs'));
    }

    public function testBackupLimitOfPlanIsEnforced(): void
    {
        // Plan starter: 1 backup na 24 h.
        $this->insertJob(self::SVC_A1, 'backup_snapshot', 'completed', '-2 hours');

        [$status, $body] = $this->call('POST', '/services/'.self::SVC_A1.'/backups', [], idempotencyKey: self::uuid4());

        self::assertSame(429, $status);
        self::assertSame('backup_limit_reached', self::field($body, 'error', 'code'));
        self::assertSame(1, self::field($this->lastAudit()['metadata'], 'limit'));
    }

    public function testSuspendedServiceRejectsBackup(): void
    {
        [$status, $body] = $this->call('POST', '/services/'.self::SVC_A2.'/backups', [], idempotencyKey: self::uuid4());

        self::assertSame(409, $status);
        self::assertSame('service_suspended', self::field($body, 'error', 'code'));
        self::assertSame(0, $this->rowCount('mcp_idempotency_keys'));
    }

    public function testMaintenanceRequestCreatesPendingApproval(): void
    {
        $payload = [
            'starts_at' => (new \DateTimeImmutable('+2 days'))->format(\DATE_ATOM),
            'duration_minutes' => 60,
            'reason' => 'Aktualizacja WooCommerce i wtyczek',
        ];

        [$status, $body] = $this->call('POST', '/services/'.self::SVC_A1.'/maintenance-requests', $payload, idempotencyKey: self::uuid4());

        self::assertSame(202, $status);
        self::assertSame(['pending_approval_id', 'risk_level', 'expires_at', 'proposed_arguments'], array_keys($body));
        self::assertSame('high', $body['risk_level']);
        self::assertSame('pending', $this->db()->fetchOne('SELECT status FROM pending_approvals WHERE id = :id', ['id' => $body['pending_approval_id']]));
        self::assertSame('pending_approval', $this->lastAudit()['decision']);
        self::assertSame(0, $this->rowCount('async_jobs'));

        [$duplicateStatus, $duplicate] = $this->call('POST', '/services/'.self::SVC_A1.'/maintenance-requests', $payload, idempotencyKey: self::uuid4());
        self::assertSame(409, $duplicateStatus);
        self::assertSame('maintenance_request_pending', self::field($duplicate, 'error', 'code'));
        self::assertSame(1, $this->rowCount('pending_approvals'));
    }

    public function testMaintenanceWindowInThePastIsRejected(): void
    {
        $payload = ['starts_at' => '2020-01-01T10:00:00Z', 'duration_minutes' => 30, 'reason' => 'Aktualizacja PHP do 8.4'];

        [$status, $body] = $this->call('POST', '/services/'.self::SVC_A1.'/maintenance-requests', $payload, idempotencyKey: self::uuid4());

        self::assertSame(422, $status);
        self::assertSame(['starts_at'], self::field($body, 'error', 'fields'));
        self::assertSame(0, $this->rowCount('pending_approvals'));
        self::assertSame(0, $this->rowCount('mcp_idempotency_keys'));
    }

    public function testAuditEventsRequireOperationsScope(): void
    {
        self::assertSame(403, $this->call('GET', '/audit-events?hosting_service_id='.self::SVC_B1)[0]);

        $this->call('GET', '/services/'.self::SVC_A1.'/diagnostics');
        [$status, $body] = $this->call('GET', '/audit-events?client_account_id='.self::ACCOUNT_A.'&limit=5');

        self::assertSame(200, $status);
        self::assertSame('get_service_diagnostics', self::field($body, 'items', 0, 'action_name'));
    }

    /**
     * @param array<string, mixed>|null $json
     *
     * @return array{int, array<string, mixed>}
     */
    private function call(
        string $method,
        string $path,
        ?array $json = null,
        ?string $actor = self::AGENT,
        ?string $token = '',
        ?string $idempotencyKey = null,
    ): array {
        $server = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'];
        if (null !== $token) {
            $server['HTTP_X_MCP_SERVICE_TOKEN'] = '' === $token ? self::serviceToken() : $token;
        }
        if (null !== $actor) {
            $server['HTTP_X_ACTOR_USER_ID'] = $actor;
        }
        if (null !== $idempotencyKey) {
            $server['HTTP_IDEMPOTENCY_KEY'] = $idempotencyKey;
        }

        $content = null === $json ? null : json_encode((object) $json, \JSON_THROW_ON_ERROR);
        $this->client->request($method, '/api/internal/mcp'.$path, server: $server, content: $content);
        $response = $this->client->getResponse();
        $decoded = json_decode((string) $response->getContent(), true, 64, \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        /** @var array<string, mixed> $decoded */
        return [$response->getStatusCode(), $decoded];
    }

    private function db(): Connection
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }

    private function rowCount(string $table): int
    {
        $count = $this->db()->fetchOne('SELECT COUNT(*) FROM '.$table);
        self::assertIsInt($count);

        return $count;
    }

    /**
     * @return array{action_name: mixed, decision: mixed, user_id: mixed, hosting_service_id: mixed, metadata: mixed}
     */
    private function lastAudit(): array
    {
        $row = $this->db()->fetchAssociative('SELECT action_name, decision, user_id, hosting_service_id, metadata FROM audit_logs ORDER BY created_at DESC LIMIT 1');
        self::assertIsArray($row);
        self::assertIsString($row['metadata']);

        return [
            'action_name' => $row['action_name'] ?? null,
            'decision' => $row['decision'] ?? null,
            'user_id' => $row['user_id'] ?? null,
            'hosting_service_id' => $row['hosting_service_id'] ?? null,
            'metadata' => json_decode($row['metadata'], true, 64, \JSON_THROW_ON_ERROR),
        ];
    }

    private function insertJob(string $serviceId, string $type, string $status, string $createdAgo): void
    {
        $this->db()->executeStatement(
            'INSERT INTO async_jobs (id, hosting_service_id, job_type, status, error_message, created_at) VALUES (gen_random_uuid(), :service, :type, :status, :error, :created)',
            ['service' => $serviceId, 'type' => $type, 'status' => $status, 'error' => 'internal worker detail', 'created' => (new \DateTimeImmutable($createdAgo))->format(\DATE_ATOM)],
        );
    }

    private static function field(mixed $data, string|int ...$path): mixed
    {
        foreach ($path as $key) {
            self::assertIsArray($data);
            self::assertArrayHasKey($key, $data);
            $data = $data[$key];
        }

        return $data;
    }

    /**
     * Token z .env.test albo ze zmiennej środowiskowej, która ma pierwszeństwo przed plikami .env.
     */
    private static function serviceToken(): string
    {
        $token = $_SERVER['MCP_SERVICE_TOKEN'] ?? $_ENV['MCP_SERVICE_TOKEN'] ?? null;
        self::assertIsString($token);

        return $token;
    }

    private static function uuid4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = \chr((\ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = \chr((\ord($bytes[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
