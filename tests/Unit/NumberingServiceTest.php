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

        $case1 = $service->next('case', $fy);
        $this->assertSame('CASE-2026-00001', $case1);

        $case2 = $service->next('case', $fy);
        $this->assertSame('CASE-2026-00002', $case2);

        $blotter1 = $service->next('blotter', $fy);
        $this->assertSame('BLOT-2026-0001', $blotter1);

        $summons1 = $service->next('summons', $fy);
        $this->assertSame('SUM-2026-0001', $summons1);

        $seq = NumberSequence::where('type', 'case')
            ->where('fiscal_year_id', $fy->id)
            ->first();
        $this->assertNotNull($seq);
        $this->assertSame(2, $seq->last_number);
    }

    public function test_all_five_record_types_yield_distinct_prefixes(): void
    {
        $service = app(NumberingService::class);
        $fy = FiscalYear::where('year', 2026)->first() ?? FiscalYear::factory()->create(['year' => 2026, 'status' => 'active']);

        $numbers = [
            'blotter' => $service->next('blotter', $fy),
            'complaint' => $service->next('complaint', $fy),
            'case' => $service->next('case', $fy),
            'summons' => $service->next('summons', $fy),
            'referral' => $service->next('referral', $fy),
        ];

        $this->assertSame('BLOT-2026-0001', $numbers['blotter']);
        $this->assertSame('CMP-2026-0001', $numbers['complaint']);
        $this->assertSame('CASE-2026-00001', $numbers['case']);
        $this->assertSame('SUM-2026-0001', $numbers['summons']);
        $this->assertSame('REF-2026-0001', $numbers['referral']);

        $prefixes = array_map(fn (string $n): string => explode('-', $n)[0], array_values($numbers));
        $this->assertCount(5, array_unique($prefixes));
        $this->assertCount(5, array_unique(array_values($numbers)));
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
