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

    public function test_priority_uses_permissions_and_office_membership(): void
    {
        foreach ([
            [true, ['reports.assign'], 1, DashboardType::Admin],
            [false, ['reports.assign', 'cases.summons'], 1, DashboardType::Intake],
            [false, ['cases.summons', 'cases.view_confidential'], 1, DashboardType::Lupon],
            [false, ['reports_center.view', 'reports.view'], 1, DashboardType::Oversight],
            [false, ['cases.view_confidential'], null, DashboardType::Oversight],
            [false, ['reports.view'], 1, DashboardType::Office],
            [false, ['reports.view'], null, DashboardType::Minimal],
        ] as [$admin, $permissions, $office, $expected]) {
            $user = Mockery::mock(User::class)->makePartial();
            $user->office_id = $office;
            $user->shouldReceive('isAdmin')->andReturn($admin);
            $user->shouldReceive('hasPermission')->andReturnUsing(fn ($slug) => in_array($slug, $permissions, true));
            $this->assertSame($expected, DashboardType::resolve($user));
        }
    }
}
