<?php

namespace Tests\Feature\Agency;

use App\Models\FiscalYear;
use App\Models\Office;
use App\Models\Referral;
use App\Models\Report;
use App\Models\User;
use App\Services\ReferralService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AgencyReferralEligibilityTest extends TestCase
{
    use RefreshDatabase;

    private ReferralService $service;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        FiscalYear::first() ?? FiscalYear::factory()->create(['status' => 'active', 'year' => 2026]);
        $this->service = app(ReferralService::class);
        $this->staff = User::factory()->staff()->create();
    }

    public function test_referral_rejected_if_office_is_internal(): void
    {
        $internal = Office::create([
            'name' => 'Barangay Internal Office',
            'type' => 'barangay',
            'is_internal' => true,
            'is_external' => false,
            'is_active' => true,
        ]);
        $report = Report::factory()->create(['status' => 'submitted']);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Referrals require an external agency.');

        $this->service->prepareReferral($report, $internal, $this->staff);
    }

    public function test_referral_rejected_if_office_is_inactive(): void
    {
        $inactive = Office::create([
            'name' => 'Inactive Agency',
            'type' => 'external',
            'is_internal' => false,
            'is_external' => true,
            'is_active' => false,
        ]);
        $report = Report::factory()->create(['status' => 'submitted']);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The selected agency is inactive.');

        $this->service->prepareReferral($report, $inactive, $this->staff);
    }

    public function test_referral_rejected_if_report_is_emergency(): void
    {
        $agency = Office::create([
            'name' => 'Emergency Health Bureau',
            'type' => 'external',
            'is_internal' => false,
            'is_external' => true,
            'is_active' => true,
        ]);
        $report = Report::factory()->create([
            'status' => 'emergency_flagged',
            'is_emergency' => true,
        ]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Emergency reports cannot be referred to external agencies.');

        $this->service->prepareReferral($report, $agency, $this->staff);
    }

    public function test_referral_rejected_if_report_is_closed_or_resolved(): void
    {
        $agency = Office::create([
            'name' => 'City Legal Assistance',
            'type' => 'external',
            'is_internal' => false,
            'is_external' => true,
            'is_active' => true,
        ]);
        $report = Report::factory()->create(['status' => 'resolved']);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Closed or resolved reports cannot be referred.');

        $this->service->prepareReferral($report, $agency, $this->staff);
    }

    public function test_duplicate_active_referral_is_blocked(): void
    {
        $agency = Office::create([
            'name' => 'City Engineering Office',
            'type' => 'external',
            'is_internal' => false,
            'is_external' => true,
            'is_active' => true,
        ]);
        $report = Report::factory()->create(['status' => 'submitted']);

        // First referral prepared and marked sent
        $referral = $this->service->prepareReferral($report, $agency, $this->staff);
        $referral->update(['status' => 'sent']);

        // Attempting to prepare another referral to the same agency while active should be blocked
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('is already in progress with City Engineering Office');

        $this->service->prepareReferral($report, $agency, $this->staff);
    }

    public function test_prepared_referral_can_be_updated_before_transmission(): void
    {
        $agency = Office::create([
            'name' => 'City Veterinary Office',
            'type' => 'external',
            'is_internal' => false,
            'is_external' => true,
            'is_active' => true,
        ]);
        $report = Report::factory()->create(['status' => 'submitted']);

        $first = $this->service->prepareReferral($report, $agency, $this->staff, 'Draft letter 1');
        $this->assertSame('Draft letter 1', $first->referral_text);

        // Updating before transmission should succeed and update text
        $second = $this->service->prepareReferral($report, $agency, $this->staff, 'Draft letter 2 updated');
        $this->assertSame($first->id, $second->id);
        $this->assertSame('Draft letter 2 updated', $second->referral_text);
    }
}
