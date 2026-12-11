<?php

namespace Tests\Unit;

use App\Modules\Task\Support\PublicDataMetric;
use PHPUnit\Framework\TestCase;

class PublicDataMetricTest extends TestCase
{
    public function test_missing_metrics_stay_null_and_are_never_coerced_to_zero(): void
    {
        $metrics = PublicDataMetric::withNulls(['like' => 183, 'comment' => 82]);

        $this->assertSame(183, $metrics['like']);
        $this->assertSame(82, $metrics['comment']);
        $this->assertNull($metrics['collect']);
        $this->assertNull($metrics['share']);
        $this->assertNull($metrics['play']);
        $this->assertNull($metrics['view']);
    }

    public function test_chinese_and_short_units_are_normalized(): void
    {
        $metrics = PublicDataMetric::normalize([
            'like' => '1.2万', 'comment' => '3,456', 'collect' => '1.5w', 'share' => '2k', 'play' => null, 'view' => '—',
        ]);

        $this->assertSame(12000, $metrics['like']);
        $this->assertSame(3456, $metrics['comment']);
        $this->assertSame(15000, $metrics['collect']);
        $this->assertSame(2000, $metrics['share']);
        $this->assertArrayNotHasKey('play', $metrics);
        $this->assertArrayNotHasKey('view', $metrics);
    }
}
