<?php

namespace App\Services;

use App\Models\BarangayCase;
use App\Models\Blotter;
use App\Models\ComplaintIntake;
use App\Models\FiscalYear;
use App\Models\NumberSequence;
use App\Models\Referral;
use App\Models\Summons;
use Illuminate\Support\Facades\DB;

class NumberingService
{
    /**
     * Fixed record number formats.
     * UNCONFIRMED WITH BARANGAY: These formats are operational defaults and have not yet
     * been formally signed off as final by Barangay Calarian. Existing records keep their
     * original numbers and are never renumbered.
     */
    public const FORMAT_REFERRAL = 'REF-{YEAR}-{SEQ:4}';

    public const FORMAT_CASE = 'CASE-{YEAR}-{SEQ:5}';

    public const FORMAT_BLOTTER = 'BLOT-{YEAR}-{SEQ:4}';

    public const FORMAT_SUMMONS = 'SUM-{YEAR}-{SEQ:4}';

    public const FORMAT_COMPLAINT = 'CMP-{YEAR}-{SEQ:4}';

    public const FORMAT_CFA = 'CFA-{YEAR}-{SEQ:4}';

    /** @var array<string, string> */
    public const FORMATS = [
        'referral' => self::FORMAT_REFERRAL,
        'case' => self::FORMAT_CASE,
        'blotter' => self::FORMAT_BLOTTER,
        'summons' => self::FORMAT_SUMMONS,
        'complaint' => self::FORMAT_COMPLAINT,
        'cfa' => self::FORMAT_CFA,
    ];

    public function __construct(
        protected FiscalYearService $fiscalYearService
    ) {}

    public function next(string $type, ?FiscalYear $fy = null): string
    {
        $fiscalYear = $fy ?? $this->fiscalYearService->forNewRecord();
        $format = $this->getFormat($type);

        return DB::transaction(function () use ($type, $fiscalYear, $format) {
            $sequence = NumberSequence::where('type', $type)
                ->where('fiscal_year_id', $fiscalYear->id)
                ->lockForUpdate()
                ->first();

            if (! $sequence) {
                $sequence = NumberSequence::create([
                    'type' => $type,
                    'fiscal_year_id' => $fiscalYear->id,
                    'last_number' => 0,
                ]);
            }

            do {
                $newNumber = $sequence->last_number + 1;
                $sequence->update(['last_number' => $newNumber]);

                $formatted = $this->formatNumber($format, $fiscalYear, $newNumber);
            } while ($this->numberExists($type, $formatted));

            return $formatted;
        });
    }

    public function preview(string $type, ?FiscalYear $fy = null): string
    {
        $fiscalYear = $fy ?? $this->fiscalYearService->forNewRecord();
        $format = $this->getFormat($type);

        $sequence = NumberSequence::where('type', $type)
            ->where('fiscal_year_id', $fiscalYear->id)
            ->first();

        $previewNumber = ($sequence?->last_number ?? 0) + 1;

        return $this->formatNumber($format, $fiscalYear, $previewNumber);
    }

    public function getFormat(string $type): string
    {
        return self::FORMATS[$type] ?? strtoupper($type).'-{YEAR}-{SEQ:4}';
    }

    protected function numberExists(string $type, string $number): bool
    {
        return match ($type) {
            'summons' => Summons::where('summons_number', $number)->exists(),
            'case' => BarangayCase::where('case_number', $number)->exists() || Blotter::where('blotter_number', $number)->exists(),
            'blotter' => Blotter::where('blotter_number', $number)->exists() || BarangayCase::where('case_number', $number)->exists(),
            'complaint' => ComplaintIntake::where('complaint_number', $number)->exists(),
            'referral' => Referral::where('reference_no', $number)->exists(),
            default => false,
        };
    }

    protected function formatNumber(string $format, FiscalYear $fy, int $number, ?string $date = null): string
    {
        $year = (string) $fy->year;
        $yy = substr($year, -2);
        $month = $date ? date('m', strtotime($date)) : now()->format('m');

        $formatted = str_replace(
            ['{YEAR}', '{YY}', '{MM}'],
            [$year, $yy, $month],
            $format
        );

        if (preg_match('/\{SEQ:(\d+)\}/', $formatted, $matches)) {
            $digits = (int) $matches[1];
            $padded = str_pad((string) $number, $digits, '0', STR_PAD_LEFT);
            $formatted = str_replace($matches[0], $padded, $formatted);
        } else {
            $formatted .= '-'.$number;
        }

        return $formatted;
    }
}
