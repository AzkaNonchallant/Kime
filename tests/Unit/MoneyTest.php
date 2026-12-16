<?php

namespace Tests\Unit;

use App\Support\Money;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_addition_avoids_binary_float_drift(): void
    {
        // 0.1 + 0.2 === 0.30000000000000004 pada float.
        $this->assertSame('0.30', Money::add('0.10', '0.20'));
        $this->assertSame('1.40', Money::add(Money::add('0.10', '0.20'), '1.10'));
    }

    public function test_subtraction_can_go_negative(): void
    {
        $this->assertSame('-5.25', Money::sub('10.00', '15.25'));
    }

    public function test_negate_flips_sign(): void
    {
        $this->assertSame('-1234.56', Money::negate('1234.56'));
        $this->assertSame('1234.56', Money::negate('-1234.56'));
    }

    public function test_large_values_keep_every_cent(): void
    {
        // Di luar jangkauan tepat double, tetap eksak karena bcmath.
        $this->assertSame('9007199254740.98', Money::sub('9007199254740.99', '0.01'));
        $this->assertSame('9999999999999.99', Money::format('9999999999999.99'));
    }

    public function test_values_are_normalized_to_two_decimals(): void
    {
        $this->assertSame('100.00', Money::format('100'));
        $this->assertSame('100.50', Money::format('100.5'));
        $this->assertSame('0.00', Money::format('-0.00'));
    }

    public function test_rejects_non_numeric_input(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::add('12,50', '1.00');
    }
}
