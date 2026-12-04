<?php

namespace Tests\Unit;

use App\Services\Commercial\CommissionAllocator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class CommissionAllocatorTest extends TestCase
{
    public function test_splits_60_40_without_losing_cents(): void
    {
        $result = (new CommissionAllocator)->allocate('37.50', [11 => '60', 12 => '40']);
        $this->assertSame('37.50', $result['total']);
        $this->assertSame([11 => '22.50', 12 => '15.00'], $result['amounts']);
    }

    public function test_one_cent_tie_uses_lowest_stable_id_regardless_of_input_order(): void
    {
        $service = new CommissionAllocator;
        $expected = [1 => '0.01', 2 => '0.00'];
        $this->assertSame($expected, $service->allocate('0.01', [2 => '50', 1 => '50'])['amounts']);
        $this->assertSame($expected, $service->allocate('0.01', [1 => '50', 2 => '50'])['amounts']);
    }

    public function test_three_participants_use_largest_remainder_after_total_rounding(): void
    {
        $result = (new CommissionAllocator)->allocate('0.025', [9 => '33.3333', 4 => '33.3333', 7 => '33.3334']);
        $this->assertSame('0.03', $result['total']);
        $this->assertSame([4 => '0.01', 7 => '0.01', 9 => '0.01'], $result['amounts']);
        $result = (new CommissionAllocator)->allocate('0.02', [9 => '33.3333', 4 => '33.3333', 7 => '33.3334']);
        $this->assertSame([4 => '0.01', 7 => '0.01', 9 => '0.00'], $result['amounts']);
    }

    public function test_rejects_incomplete_shares(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new CommissionAllocator)->allocate('1', [1 => '60', 2 => '39']);
    }
}
