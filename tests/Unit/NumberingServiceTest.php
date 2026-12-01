<?php

namespace Tests\Unit;

use App\Models\FiscalYear;
use App\Models\NumberSequence;
use App\Services\NumberingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NumberingServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_numbering_service_uses_fixed_format_constants_and_increments_sequence(): void
    {
        $service = app(NumberingService::class);
        $fy = FiscalYear::where('year', 2026)->first() ?? FiscalYear::factory()->create(['year' => 2026, 'status' => 'active']);
        $month = now()->format('m');

        $case1 = $service->next('case', $fy);
        $this->assertSame("{$month}-001-2026", $case1);

        $case2 = $service->next('case', $fy);
        $this->assertSame("{$month}-002-2026", $case2);

        $blotter1 = $service->next('blotter', $fy);
        $this->assertSame("{$month}-001-2026", $blotter1);

        $summons1 = $service->next('summons', $fy);
        $this->assertSame('SUM-2026-0001', $summons1);

        $seq = NumberSequence::where('type', 'case')
            ->where('fiscal_year_id', $fy->id)
            ->first();
        $this->assertNotNull($seq);
        $this->assertSame(2, $seq->last_number);
    }

    public function test_numbering_sequences_reset_across_fiscal_years(): void
    {
        $service = app(NumberingService::class);

        $fy2025 = FiscalYear::factory()->create(['year' => 2025, 'status' => 'closed']);
        $fy2026 = FiscalYear::where('year', 2026)->first() ?? FiscalYear::factory()->create(['year' => 2026, 'status' => 'active']);

        $code2025 = $service->next('referral', $fy2025);
        $this->assertSame('REF-2025-0001', $code2025);

        $code2026 = $service->next('referral', $fy2026);
        $this->assertSame('REF-2026-0001', $code2026);
    }
}
