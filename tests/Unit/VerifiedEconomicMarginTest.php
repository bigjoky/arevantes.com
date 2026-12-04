<?php

namespace Tests\Unit;

use App\Services\Commercial\VerifiedEconomicMargin;
use PHPUnit\Framework\TestCase;

class VerifiedEconomicMarginTest extends TestCase
{
    public function test_complete_evidence_permits_exact_margin_including_negative_margin(): void
    {
        $costs = [
            'materials' => ['amount' => '0.10', 'evidence' => 'stock:1'],
            'labour' => ['amount' => '0.20', 'evidence' => 'time:1'],
            'services' => ['amount' => '0', 'evidence' => 'review:1'],
            'other' => ['amount' => '0', 'evidence' => 'review:2'],
        ];
        self::assertSame(['coverage' => 'verified', 'margin' => '-0.20', 'missing' => []], (new VerifiedEconomicMargin)->calculate('0.10', $costs));
    }

    public function test_absence_of_evidence_or_amount_never_becomes_zero(): void
    {
        $result = (new VerifiedEconomicMargin)->calculate('100', ['materials' => ['amount' => '0', 'evidence' => '']]);
        self::assertSame('partial', $result['coverage']);
        self::assertNull($result['margin']);
        self::assertSame(['materials', 'labour', 'services', 'other'], $result['missing']);
        self::assertSame('unknown', (new VerifiedEconomicMargin)->calculate(null, [])['coverage']);
    }
}
