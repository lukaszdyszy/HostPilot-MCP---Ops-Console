<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Mcp;

use App\Exception\McpApiException;
use App\Service\Mcp\Input\BackupInput;
use App\Service\Mcp\Input\HealthAuditInput;
use App\Service\Mcp\Input\ListServicesQuery;
use App\Service\Mcp\Input\MaintenanceWindowInput;
use App\Support\Uuid;
use PHPUnit\Framework\TestCase;

final class McpInputTest extends TestCase
{
    public function testUuidNormalizationAndVersion4Check(): void
    {
        self::assertSame('0f8e2d4c-1b3a-4c5d-8e6f-7a8b9c0d1e2f', Uuid::normalize('0F8E2D4C-1B3A-4C5D-8E6F-7A8B9C0D1E2F'));
        self::assertNull(Uuid::normalize('0f8e2d4c-1b3a-4c5d-8e6f-7a8b9c0d1e2f '));
        self::assertNull(Uuid::normalize(['0f8e2d4c-1b3a-4c5d-8e6f-7a8b9c0d1e2f']));
        self::assertNull(Uuid::normalizeV4('0f8e2d4c-1b3a-1c5d-8e6f-7a8b9c0d1e2f'));
    }

    public function testListServicesRejectsUnknownAndInvalidParameters(): void
    {
        $fields = $this->fieldsOf(static fn () => ListServicesQuery::fromQuery(['status' => 'deleted', 'limit' => '500', 'sql' => '1']));

        self::assertSame(['limit', 'sql', 'status'], $fields);
    }

    public function testHealthAuditDefaultsToAllChecksInCanonicalOrder(): void
    {
        self::assertSame(HealthAuditInput::CHECKS, HealthAuditInput::fromPayload([])->checks);
        self::assertSame(['ssl', 'php'], HealthAuditInput::fromPayload(['checks' => ['php', 'ssl']])->checks);
    }

    public function testHealthAuditRejectsDuplicatesAndUnknownChecks(): void
    {
        self::assertSame(['checks'], $this->fieldsOf(static fn () => HealthAuditInput::fromPayload(['checks' => ['ssl', 'ssl']])));
        self::assertSame(['checks'], $this->fieldsOf(static fn () => HealthAuditInput::fromPayload(['checks' => ['rm -rf']])));
    }

    public function testBackupRejectsControlCharactersAndUnknownFields(): void
    {
        $fields = $this->fieldsOf(static fn () => BackupInput::fromPayload(['note' => "a\x00b", 'path' => '/etc']));

        self::assertSame(['note', 'path'], $fields);
    }

    public function testMaintenanceWindowParsesRfc3339(): void
    {
        $input = MaintenanceWindowInput::fromPayload([
            'starts_at' => '2027-01-10T22:00:00+01:00',
            'duration_minutes' => 60,
            'reason' => '  Aktualizacja PHP do 8.4  ',
        ]);

        self::assertSame('2027-01-10T21:00:00+00:00', $input->toArray()['starts_at']);
        self::assertSame('Aktualizacja PHP do 8.4', $input->reason);
        self::assertSame('2027-01-10T22:00:00+00:00', $input->endsAt()->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM));
    }

    public function testMaintenanceWindowRejectsInvalidValues(): void
    {
        $fields = $this->fieldsOf(static fn () => MaintenanceWindowInput::fromPayload([
            'starts_at' => '2027-02-30T10:00:00Z',
            'duration_minutes' => '60',
            'reason' => 'krótko',
        ]));

        self::assertSame(['duration_minutes', 'reason', 'starts_at'], $fields);
    }

    /**
     * @param callable(): mixed $parse
     *
     * @return list<string>
     */
    private function fieldsOf(callable $parse): array
    {
        try {
            $parse();
        } catch (McpApiException $exception) {
            self::assertSame(422, $exception->getStatusCode());

            return $exception->fields;
        }

        self::fail('Expected McpApiException.');
    }
}
