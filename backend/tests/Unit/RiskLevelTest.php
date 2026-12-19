<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Enum\RiskLevel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RiskLevelTest extends TestCase
{
    /**
     * @return iterable<string, array{RiskLevel, bool}>
     */
    public static function cases(): iterable
    {
        yield 'low' => [RiskLevel::Low, false];
        yield 'medium' => [RiskLevel::Medium, true];
        yield 'high' => [RiskLevel::High, true];
    }

    #[DataProvider('cases')]
    public function testRequiresApproval(RiskLevel $level, bool $expected): void
    {
        self::assertSame($expected, $level->requiresApproval());
    }
}
