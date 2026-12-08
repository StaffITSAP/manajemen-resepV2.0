<?php

namespace Tests\Unit;

use App\Support\JobCostingDecimal;
use PHPUnit\Framework\TestCase;

class JobCostingDecimalTest extends TestCase
{
    public function test_it_multiplies_quantities_without_float_arithmetic(): void
    {
        self::assertSame('1500.00', JobCostingDecimal::multiply('500.00', 3));
        self::assertSame('2850.00', JobCostingDecimal::multiply('950', 3));
        self::assertSame('0.30', JobCostingDecimal::multiply('0.10', 3));
        self::assertSame('150.00', JobCostingDecimal::subtract('2850.00', '2700.00'));
    }

    public function test_it_rejects_precision_outside_storage_scale(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        JobCostingDecimal::multiply('1.001', 2);
    }
}
