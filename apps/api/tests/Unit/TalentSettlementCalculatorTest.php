<?php

namespace Tests\Unit;

use App\Modules\Talent\Models\TalentBusinessRecord;
use App\Modules\Talent\Services\TalentSettlementService;
use PHPUnit\Framework\TestCase;

class TalentSettlementCalculatorTest extends TestCase
{
    public function test_fixed_price_returns_price(): void
    {
        $this->assertSame(19900, TalentSettlementService::amountCents(TalentBusinessRecord::PRICING_FIXED, 19900, 0, 0));
    }

    public function test_commission_rounds_half_cent_up(): void
    {
        // 9999 * 3333 / 10000 = 3332.9667 -> 3333
        $this->assertSame(3333, TalentSettlementService::amountCents(TalentBusinessRecord::PRICING_COMMISSION, 0, 9999, 3333));
    }

    public function test_commission_half_cent_rounds_up(): void
    {
        // 1 分 * 50% = 0.5 分，四舍五入为 1 分
        $this->assertSame(1, TalentSettlementService::amountCents(TalentBusinessRecord::PRICING_COMMISSION, 0, 1, 5000));
        // 3 分 * 50% = 1.5 分，四舍五入为 2 分
        $this->assertSame(2, TalentSettlementService::amountCents(TalentBusinessRecord::PRICING_COMMISSION, 0, 3, 5000));
    }

    public function test_zero_commission_stays_zero(): void
    {
        $this->assertSame(0, TalentSettlementService::amountCents(TalentBusinessRecord::PRICING_COMMISSION, 0, 10000, 0));
    }
}
