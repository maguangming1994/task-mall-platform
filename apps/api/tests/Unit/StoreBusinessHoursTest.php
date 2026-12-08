<?php

namespace Tests\Unit;

use App\Modules\Store\Models\Store;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

class StoreBusinessHoursTest extends TestCase
{
    /** @param array<string, mixed> $attributes */
    private function store(array $attributes = []): Store
    {
        return new Store(array_merge(['business_status' => 'open', 'business_hours' => null], $attributes));
    }

    public function test_missing_or_invalid_hours_is_treated_as_all_day_open(): void
    {
        $this->assertTrue($this->store()->isOpenNow(Carbon::parse('2026-12-08 03:00:00')));
        $this->assertTrue($this->store(['business_hours' => '全天营业'])->isOpenNow(Carbon::parse('2026-12-08 03:00:00')));
        $this->assertNull($this->store()->nextOpenAt(Carbon::parse('2026-12-08 03:00:00')));
    }

    public function test_resting_status_is_always_closed_and_cannot_preorder(): void
    {
        $store = $this->store(['business_status' => 'resting', 'business_hours' => '09:00-21:00']);

        $this->assertFalse($store->isOpenNow(Carbon::parse('2026-12-08 10:00:00')));
        $this->assertNull($store->nextOpenAt(Carbon::parse('2026-12-08 10:00:00')));
    }

    public function test_single_range_respects_boundaries(): void
    {
        $store = $this->store(['business_hours' => '09:00-21:00']);

        $this->assertFalse($store->isOpenNow(Carbon::parse('2026-12-08 08:59:00')));
        $this->assertTrue($store->isOpenNow(Carbon::parse('2026-12-08 09:00:00')));
        $this->assertTrue($store->isOpenNow(Carbon::parse('2026-12-08 21:00:00')));
        $this->assertFalse($store->isOpenNow(Carbon::parse('2026-12-08 21:01:00')));
    }

    public function test_multiple_ranges_are_supported(): void
    {
        $store = $this->store(['business_hours' => '09:00-12:00, 14:00-18:00']);

        $this->assertTrue($store->isOpenNow(Carbon::parse('2026-12-08 10:00:00')));
        $this->assertFalse($store->isOpenNow(Carbon::parse('2026-12-08 13:00:00')));
        $this->assertTrue($store->isOpenNow(Carbon::parse('2026-12-08 15:00:00')));
        $this->assertFalse($store->isOpenNow(Carbon::parse('2026-12-08 18:30:00')));
    }

    public function test_cross_midnight_range_is_supported(): void
    {
        $store = $this->store(['business_hours' => '22:00-02:00']);

        $this->assertTrue($store->isOpenNow(Carbon::parse('2026-12-08 23:30:00')));
        $this->assertTrue($store->isOpenNow(Carbon::parse('2026-12-09 01:00:00')));
        $this->assertFalse($store->isOpenNow(Carbon::parse('2026-12-09 03:00:00')));
    }

    public function test_next_open_at_returns_today_start_or_tomorrow_start(): void
    {
        $store = $this->store(['business_hours' => '09:00-21:00']);

        $this->assertSame(
            '2026-12-08 09:00',
            $store->nextOpenAt(Carbon::parse('2026-12-08 07:30:00'))?->format('Y-m-d H:i'),
        );
        $this->assertSame(
            '2026-12-09 09:00',
            $store->nextOpenAt(Carbon::parse('2026-12-08 22:00:00'))?->format('Y-m-d H:i'),
        );
    }
}
