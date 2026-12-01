<?php

namespace Tests\Unit;

use App\Enums\ActivityPriority;
use App\Enums\ActivityStatus;
use App\Enums\ActivityType;
use PHPUnit\Framework\TestCase;

class ActivityRulesTest extends TestCase
{
    public function test_activity_types_have_the_supported_values(): void
    {
        $this->assertSame(['one_time', 'fixed'], array_column(ActivityType::cases(), 'value'));
    }

    public function test_activity_statuses_have_the_supported_values(): void
    {
        $this->assertSame(
            ['pending', 'completed', 'lost', 'active', 'ended'],
            array_column(ActivityStatus::cases(), 'value')
        );
    }

    public function test_activity_priorities_have_the_supported_values(): void
    {
        $this->assertSame(['low', 'medium', 'high'], array_column(ActivityPriority::cases(), 'value'));
    }

    public function test_enum_rejects_unknown_values(): void
    {
        $this->assertNull(ActivityStatus::tryFrom('unknown'));
        $this->assertNull(ActivityType::tryFrom('pending'));
        $this->assertNull(ActivityPriority::tryFrom('urgent'));
    }
}
