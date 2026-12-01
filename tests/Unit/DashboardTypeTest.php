<?php

namespace Tests\Unit;

use App\Models\User;
use App\Support\DashboardType;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;

class DashboardTypeTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    public function test_priority_uses_permissions_and_role(): void
    {
        foreach ([
            [true, ['reports.assign'], DashboardType::Admin],
            [false, ['reports.assign', 'cases.summons'], DashboardType::Intake],
            [false, ['cases.summons', 'cases.view_confidential'], DashboardType::Lupon],
            [false, ['reports_center.view', 'reports.view'], DashboardType::Oversight],
            [false, ['cases.view_confidential'], DashboardType::Oversight],
            [false, ['reports.view'], DashboardType::Office],
        ] as [$admin, $permissions, $expected]) {
            $user = Mockery::mock(User::class)->makePartial();
            $user->shouldReceive('isAdmin')->andReturn($admin);
            $user->shouldReceive('hasPermission')->andReturnUsing(fn ($slug) => in_array($slug, $permissions, true));
            $this->assertSame($expected, DashboardType::resolve($user));
        }
    }
}
