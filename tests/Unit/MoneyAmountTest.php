<?php

namespace Tests\Unit;

use App\Support\MoneyAmount;
use Brick\Math\BigRational;
use PHPUnit\Framework\TestCase;

class MoneyAmountTest extends TestCase
{
    /** Los restos mayores reciben los peniques disponibles y los empates se resuelven por ID. */
    public function test_monthly_allocation_is_stable_when_rows_are_reordered(): void
    {
        $parts = [
            9 => BigRational::of(12006)->dividedBy(12),
            2 => BigRational::of(12006)->dividedBy(12),
            11 => BigRational::of(12010)->dividedBy(12),
            4 => BigRational::of(12000)->dividedBy(12),
        ];
        $forward = MoneyAmount::reconcileRoundedParts($parts);
        $reverse = MoneyAmount::reconcileRoundedParts(array_reverse($parts, true));
        $this->assertSame([9 => 1000, 2 => 1001, 11 => 1001, 4 => 1000], $forward);
        $this->assertSame(array_reverse($forward, true), $reverse);
        $this->assertSame(4002, array_sum($forward));
    }
}
