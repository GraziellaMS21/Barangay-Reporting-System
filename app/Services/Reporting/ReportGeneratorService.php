<?php

namespace App\Services\Reporting;

use App\Models\AuditLog;
use App\Models\BarangayCase;
use App\Models\Blotter;
use App\Models\CaseType;
use App\Models\Category;
use App\Models\ComplaintIntake;
use App\Models\FiscalYear;
use App\Models\GeneratedReport;
use App\Models\PartnerAgency;
use App\Models\Purok;
use App\Models\Referral;
use App\Models\Report;
use App\Models\ReportTemplate;
use App\Models\Summons;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\FiscalYearContext;
use App\Services\SignatoryResolver;
use App\Support\BarangayPosition;
use App\Support\CaseStatus;
use App\Support\UserRole;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReportGeneratorService
{
    private const AUDIT_ACTIVITY_ROW_LIMIT = 5000;

    public function __construct(
        protected FiscalYearContext $fiscalYearContext,
        protected SignatoryResolver $signatoryResolver,
        protected AuditLogger $audit,
    ) {}

    /**
     * Canonical report definitions from PLACEHOLDERS.md B6 & SPEC_ADDENDUM.md 4.2.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function canonicalTemplates(): array
    {
        return [
            'kp_accomplishment' => [
                'key' => 'kp_accomplishment',
                'title' => 'KP Accomplishment Report (DILG)',
                'description' => 'Yearly and monthly Katarungang Pambarangay accomplishment summary by dispute type and status submitted to DILG.',
                'source' => 'cases',
                'orientation' => 'landscape',
                'signatory_document_type' => 'monthly_report',
                'columns' => [
                    ['key' => 'case_type', 'label' => 'Case Type', 'type' => 'string', 'align' => 'left'],
                    ['key' => 'filed', 'label' => 'Cases Filed', 'type' => 'int', 'align' => 'right'],
                    ['key' => 'settled', 'label' => 'Settled', 'type' => 'int', 'align' => 'right'],
                    ['key' => 'unsettled', 'label' => 'Unsettled', 'type' => 'int', 'align' => 'right'],
                    ['key' => 'escalated', 'label' => 'Escalated (CFA)', 'type' => 'int', 'align' => 'right'],
                    ['key' => 'dismissed', 'label' => 'Dismissed', 'type' => 'int', 'align' => 'right'],
                    ['key' => 'withdrawn', 'label' => 'Withdrawn', 'type' => 'int', 'align' => 'right'],
                    ['key' => 'pending', 'label' => 'Pending / Ongoing', 'type' => 'int', 'align' => 'right'],
                ],
                'filters' => [
                    ['key' => 'fiscal_year_id', 'type' => 'fiscal_year', 'default' => 'viewing'],
                    ['key' => 'month', 'type' => 'select', 'source' => 'months'],
                ],
                'is_active' => true,
                'is_confirmed' => false,
            ],
            'case_summary' => [
                'key' => 'case_summary',
                'title' => 'Monthly Case Summary by Type (DILG)',
                'description' => 'Monthly register of filed Katarungang Pambarangay cases with party residency, summons count, and status breakdown.',
                'source' => 'cases',
                'orientation' => 'landscape',
                'signatory_document_type' => 'monthly_report',
                'columns' => [
                    ['key' => 'case_number', 'label' => 'Case No.', 'type' => 'string', 'align' => 'left'],
                    ['key' => 'filed_on', 'label' => 'Filed On', 'type' => 'date', 'align' => 'left'],
                    ['key' => 'case_type', 'label' => 'Case Type', 'type' => 'string', 'align' => 'left'],
                    ['key' => 'complainant_residency', 'label' => 'Complainant Residency', 'type' => 'string', 'align' => 'left'],
                    ['key' => 'respondent_residency', 'label' => 'Respondent Residency', 'type' => 'string', 'align' => 'left'],
                    ['key' => 'status', 'label' => 'Status', 'type' => 'badge', 'align' => 'center'],
                    ['key' => 'summons_count', 'label' => 'Summons Count', 'type' => 'int', 'align' => 'right'],
                    ['key' => 'outcome', 'label' => 'Outcome / Notes', 'type' => 'string', 'align' => 'left'],
                ],
                'filters' => [
                    ['key' => 'fiscal_year_id', 'type' => 'fiscal_year', 'default' => 'viewing'],
                    ['key' => 'date_from', 'type' => 'date'],
                    ['key' => 'date_to', 'type' => 'date'],
                    ['key' => 'case_type_id', 'type' => 'select', 'source' => 'case_types'],
                    ['key' => 'status', 'type' => 'select', 'source' => 'case_statuses'],
                    ['key' => 'purok_id', 'type' => 'select', 'source' => 'puroks'],
                ],
                'is_active' => true,
                'is_confirmed' => false,
            ],
            'purok_category_matrix' => [
                'key' => 'purok_category_matrix',
                'title' => 'Concerns and Formal Records by Purok',
                'description' => 'Separate counts for concern submissions, blotter entries, complaint intakes, and barangay cases. Unknown locations remain visible.',
                'source' => 'mixed',
                'orientation' => 'landscape',
                'signatory_document_type' => 'monthly_report',
                'columns' => [
                    ['key' => 'purok', 'label' => 'Purok', 'type' => 'string', 'align' => 'left'],
                    ['key' => 'concern_submissions', 'label' => 'Concern Submissions', 'type' => 'int', 'align' => 'right'],
                    ['key' => 'blotter_entries', 'label' => 'Blotter Entries', 'type' => 'int', 'align' => 'right'],
                    ['key' => 'complaint_intakes', 'label' => 'Complaint Intakes', 'type' => 'int', 'align' => 'right'],
                    ['key' => 'barangay_cases', 'label' => 'Barangay Cases', 'type' => 'int', 'align' => 'right'],
                ],
                'filters' => [
                    ['key' => 'fiscal_year_id', 'type' => 'fiscal_year', 'default' => 'viewing'],
                    ['key' => 'date_from', 'type' => 'date'],
                    ['key' => 'date_to', 'type' => 'date'],
                ],
                'is_active' => true,
                'is_confirmed' => false,
            ],
            'blotter_register' => [
                'key' => 'blotter_register',
                'title' => 'Blotter Entry Register',
                'description' => 'A register of recorded blotter entries. Entry counts are distinct from concern, complaint, and case counts; party details are omitted.',
                'source' => 'blotters',
                'orientation' => 'landscape',
                'signatory_document_type' => 'monthly_report',
                'columns' => [
                    ['key' => 'blotter_number', 'label' => 'Blotter No.', 'type' => 'string', 'align' => 'left'],
                    ['key' => 'incident_date', 'label' => 'Incident Date', 'type' => 'date', 'align' => 'left'],
                    ['key' => 'reported_at', 'label' => 'Date Recorded', 'type' => 'date', 'align' => 'left'],
                    ['key' => 'incident_type', 'label' => 'Incident Type', 'type' => 'string', 'align' => 'left'],
                    ['key' => 'purok', 'label' => 'Recorded Purok', 'type' => 'string', 'align' => 'left'],
                    ['key' => 'source', 'label' => 'Source', 'type' => 'string', 'align' => 'left'],
                    ['key' => 'status', 'label' => 'Status', 'type' => 'string', 'align' => 'left'],
                ],
                'filters' => [
                    ['key' => 'fiscal_year_id', 'type' => 'fiscal_year', 'default' => 'viewing'],
                    ['key' => 'date_basis', 'type' => 'select', 'source' => 'blotter_date_basis'],
                    ['key' => 'date_from', 'type' => 'date'],
                    ['key' => 'date_to', 'type' => 'date'],
                    ['key' => 'purok_id', 'type' => 'select', 'source' => 'puroks'],
                    ['key' => 'recorded_by', 'type' => 'select', 'source' => 'recording_officers'],
                    ['key' => 'status', 'type' => 'select', 'source' => 'blotter_statuses'],
                ],
                'is_active' => true,
                'is_confirmed' => false,
            ],
            'complaint_intake_summary' => [
                'key' => 'complaint_intake_summary',
                'title' => 'Complaint Intake by Source and Status',
                'description' => 'Counts complaint intake records by their stored source and status. This is not a count of cases or blotter entries.',
                'source' => 'complaint_intakes',
                'orientation' => 'landscape',
                'signatory_document_type' => 'monthly_report',
                'columns' => [
                    ['key' => 'source', 'label' => 'Recorded Source', 'type' => 'string', 'align' => 'left'],
                    ['key' => 'status', 'label' => 'Stored Status', 'type' => 'string', 'align' => 'left'],
                    ['key' => 'intake_count', 'label' => 'Complaint Intakes', 'type' => 'int', 'align' => 'right'],
                    ['key' => 'linked_case_count', 'label' => 'Intakes Linked to Cases', 'type' => 'int', 'align' => 'right'],
                ],
                'filters' => [
                    ['key' => 'date_from', 'type' => 'date'],
                    ['key' => 'date_to', 'type' => 'date'],
                    ['key' => 'status', 'type' => 'select', 'source' => 'complaint_statuses'],
                ],
                'is_active' => true,
                'is_confirmed' => false,
            ],
            'problem_reports_summary' => [
                'key' => 'problem_reports_summary',
                'title' => 'Problem Reports Summary',
                'description' => 'Community problem reports grouped by category, purok, status, and average days to resolve.',
                'source' => 'problem_reports',
                'orientation' => 'portrait',
                'signatory_document_type' => 'monthly_report',
                'columns' => [
                    ['key' => 'category', 'label' => 'Category', 'type' => 'string', 'align' => 'left'],
                    ['key' => 'purok', 'label' => 'Purok', 'type' => 'string', 'align' => 'left'],
                    ['key' => 'status', 'label' => 'Status', 'type' => 'badge', 'align' => 'center'],
                    ['key' => 'count', 'label' => 'Count', 'type' => 'int', 'align' => 'right'],
                    ['key' => 'avg_days_to_resolve', 'label' => 'Avg Days to Resolve', 'type' => 'string', 'align' => 'right'],
                    ['key' => 'resolution_sample_size', 'label' => 'Resolution Average Sample Size', 'type' => 'int', 'align' => 'right'],
                ],
                'filters' => [
                    ['key' => 'fiscal_year_id', 'type' => 'fiscal_year', 'default' => 'viewing'],
                    ['key' => 'date_from', 'type' => 'date'],
                    ['key' => 'date_to', 'type' => 'date'],
                    ['key' => 'purok_id', 'type' => 'select', 'source' => 'puroks'],
                    ['key' => 'category_id', 'type' => 'select', 'source' => 'categories'],
                    ['key' => 'status', 'type' => 'select', 'source' => 'report_statuses'],
                ],
                'is_active' => true,
                'is_confirmed' => false,
            ],
            'referral_register' => [
                'key' => 'referral_register',
                'title' => 'External Referrals Register',
                'description' => 'Separate referral-record counts by status, outcome, and overdue follow-up. Date filters use the referral prepared/created date; referral and concern counts are distinct. Response-time intervals are unavailable because acknowledgment timestamps are not stored consistently.',
                'source' => 'referrals',
                'orientation' => 'landscape',
                'signatory_document_type' => 'monthly_report',
                'columns' => [
                    ['key' => 'reference_no', 'label' => 'Referral No.', 'type' => 'string', 'align' => 'left'],
                    ['key' => 'date_prepared', 'label' => 'Date Prepared', 'type' => 'date', 'align' => 'left'],
                    ['key' => 'date_sent', 'label' => 'Date Sent', 'type' => 'date', 'align' => 'left'],
                    ['key' => 'office', 'label' => 'Office / Agency', 'type' => 'string', 'align' => 'left'],
                    ['key' => 'category', 'label' => 'Category', 'type' => 'string', 'align' => 'left'],
                    ['key' => 'status', 'label' => 'Status', 'type' => 'badge', 'align' => 'center'],
                    ['key' => 'outcome', 'label' => 'Outcome', 'type' => 'string', 'align' => 'left'],
                    ['key' => 'follow_up_date', 'label' => 'Follow-up Date', 'type' => 'date', 'align' => 'left'],
                ],
                'filters' => [
                    ['key' => 'fiscal_year_id', 'type' => 'fiscal_year', 'default' => 'viewing'],
                    ['key' => 'date_from', 'type' => 'date'],
                    ['key' => 'date_to', 'type' => 'date'],
                    ['key' => 'office_id', 'type' => 'select', 'source' => 'offices'],
                    ['key' => 'status', 'type' => 'select', 'source' => 'referral_statuses'],
                ],
                'is_active' => true,
                'is_confirmed' => false,
            ],
            'audit_activity' => [
                'key' => 'audit_activity',
                'title' => 'Audit Activity Register',
                'description' => 'Read-only audit activity showing actor, action, record type, record ID, and event time. Requires audit.view; before/after values and other audit details are deliberately excluded.',
                'source' => 'audit_logs',
                'orientation' => 'landscape',
                'signatory_document_type' => 'monthly_report',
                'columns' => [
                    ['key' => 'actor', 'label' => 'Actor', 'type' => 'string', 'align' => 'left'],
                    ['key' => 'action', 'label' => 'Action', 'type' => 'string', 'align' => 'left'],
                    ['key' => 'record_type', 'label' => 'Record Type', 'type' => 'string', 'align' => 'left'],
                    ['key' => 'record_id', 'label' => 'Record ID', 'type' => 'string', 'align' => 'left'],
                    ['key' => 'occurred_at', 'label' => 'Occurred At', 'type' => 'datetime', 'align' => 'left'],
                ],
                'filters' => [
                    ['key' => 'fiscal_year_id', 'type' => 'fiscal_year', 'default' => 'viewing'],
                    ['key' => 'date_from', 'type' => 'date'],
                    ['key' => 'date_to', 'type' => 'date'],
                ],
                'is_active' => true,
                'is_confirmed' => false,
            ],
            'summons_log' => [
                'key' => 'summons_log',
                'title' => 'Summons & Service Log',
                'description' => 'Log of all issued summons notices, delivery service results, and hearing attendance.',
                'source' => 'summons',
                'orientation' => 'landscape',
                'signatory_document_type' => 'summons',
                'columns' => [
                    ['key' => 'summons_number', 'label' => 'Summons No.', 'type' => 'string', 'align' => 'left'],
                    ['key' => 'case_number', 'label' => 'Case No.', 'type' => 'string', 'align' => 'left'],
                    ['key' => 'respondent', 'label' => 'Respondent', 'type' => 'string', 'align' => 'left'],
                    ['key' => 'issued_on', 'label' => 'Issued On', 'type' => 'date', 'align' => 'left'],
                    ['key' => 'hearing_date', 'label' => 'Hearing Date', 'type' => 'datetime', 'align' => 'left'],
                    ['key' => 'service_result', 'label' => 'Service Result', 'type' => 'badge', 'align' => 'center'],
                    ['key' => 'attendance', 'label' => 'Attendance', 'type' => 'badge', 'align' => 'center'],
                    ['key' => 'voided', 'label' => 'Voided', 'type' => 'string', 'align' => 'center'],
                ],
                'filters' => [
                    ['key' => 'fiscal_year_id', 'type' => 'fiscal_year', 'default' => 'viewing'],
                    ['key' => 'date_from', 'type' => 'date'],
                    ['key' => 'date_to', 'type' => 'date'],
                    ['key' => 'case_type_id', 'type' => 'select', 'source' => 'case_types'],
                    ['key' => 'service_result', 'type' => 'select', 'source' => 'service_results'],
                ],
                'is_active' => true,
                'is_confirmed' => false,
            ],
            'personnel_list' => [
                'key' => 'personnel_list',
                'title' => 'Barangay Officials & Personnel Roster',
                'description' => 'Directory of active and past barangay officials, Lupon members, terms of office, and signatory designations.',
                'source' => 'personnel',
                'orientation' => 'portrait',
                'signatory_document_type' => 'annual_report',
                'columns' => [
                    ['key' => 'full_name', 'label' => 'Name', 'type' => 'string', 'align' => 'left'],
                    ['key' => 'position', 'label' => 'Position', 'type' => 'string', 'align' => 'left'],
                    ['key' => 'term_start', 'label' => 'Term Start', 'type' => 'date', 'align' => 'left'],
                    ['key' => 'term_end', 'label' => 'Term End', 'type' => 'date', 'align' => 'left'],
                    ['key' => 'signatory', 'label' => 'Signatory', 'type' => 'string', 'align' => 'center'],
                    ['key' => 'status', 'label' => 'Status', 'type' => 'badge', 'align' => 'center'],
                ],
                'filters' => [
                    ['key' => 'position', 'type' => 'select', 'source' => 'positions'],
                    ['key' => 'status', 'type' => 'select', 'source' => 'personnel_statuses'],
                ],
                'is_active' => true,
                'is_confirmed' => false,
            ],
            'year_over_year' => [
                'key' => 'year_over_year',
                'title' => 'Year-over-Year Operational Comparison',
                'description' => 'Comparative summary across fiscal years for reports filed, reports resolved, referrals sent, cases filed, and cases settled.',
                'source' => 'mixed',
                'orientation' => 'portrait',
                'signatory_document_type' => 'annual_report',
                'columns' => [
                    ['key' => 'metric', 'label' => 'Operational Metric', 'type' => 'string', 'align' => 'left'],
                    ['key' => 'fy_a', 'label' => 'Previous FY', 'type' => 'int', 'align' => 'right'],
                    ['key' => 'fy_b', 'label' => 'Selected FY', 'type' => 'int', 'align' => 'right'],
                    ['key' => 'change', 'label' => 'Change', 'type' => 'string', 'align' => 'right'],
                    ['key' => 'change_percent', 'label' => 'Change %', 'type' => 'percent', 'align' => 'right'],
                ],
                'filters' => [
                    ['key' => 'fiscal_year_id', 'type' => 'fiscal_year', 'default' => 'viewing'],
                    ['key' => 'compare_fiscal_year_id', 'type' => 'fiscal_year'],
                ],
                'is_active' => true,
                'is_confirmed' => false,
            ],
        ];
    }

    /**
     * Ensure canonical templates exist in DB and return active templates.
     *
     * @return Collection<int, ReportTemplate>
     */
    public function catalog(): Collection
    {
        foreach (self::canonicalTemplates() as $key => $def) {
            ReportTemplate::firstOrCreate(['key' => $key], $def);
        }

        return ReportTemplate::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get();
    }

    public function findTemplate(string $key): ReportTemplate
    {
        $canonical = self::canonicalTemplates();
        if (isset($canonical[$key])) {
            return ReportTemplate::firstOrCreate(['key' => $key], $canonical[$key]);
        }

        return ReportTemplate::query()->where('key', $key)->firstOrFail();
    }

    /**
     * Build report dataset, columns, totals, filters metadata, and signatories.
     *
     * @param  array<string, mixed>  $filters
     * @return array{
     *   template: ReportTemplate,
     *   columns: array<int, array{key: string, label: string, type: string, align: string}>,
     *   rows: array<int, array<string, mixed>>,
     *   totals: array<string, mixed>,
     *   summary: array<string, mixed>,
     *   applied_filters: array<string, string>,
     *   signatories: array<int, array<string, mixed>>,
     *   generated_at: Carbon,
     *   fiscal_year: ?FiscalYear
     * }
     */
    public function build(string $key, array $filters, User $user): array
    {
        $template = $this->findTemplate($key);
        $canonical = self::canonicalTemplates()[$key] ?? null;
        $columns = $this->normalizeColumns($template->columns ?: ($canonical['columns'] ?? []));

        $viewingFy = $this->fiscalYearContext->viewing();
        $fiscalYear = null;
        if (array_key_exists('fiscal_year_id', $filters)) {
            $fyInput = $filters['fiscal_year_id'];
            $fiscalYear = ($fyInput === '' || $fyInput === 'all' || $fyInput === null)
                ? null
                : FiscalYear::find((int) $fyInput);
        } else {
            $fiscalYear = $viewingFy;
        }

        $result = match ($key) {
            'kp_accomplishment' => $this->buildKpAccomplishment($fiscalYear, $filters, $user),
            'case_summary', 'cases_summary', 'kp_monthly' => $this->buildCaseSummary($fiscalYear, $filters, $user, $columns),
            'purok_category_matrix' => $this->buildPurokCategoryMatrix($fiscalYear, $filters, $user, $columns),
            'blotter_register' => $this->buildBlotterRegister($fiscalYear, $filters, $user),
            'complaint_intake_summary' => $this->buildComplaintIntakeSummary($fiscalYear, $filters, $user),
            'problem_reports_summary' => $this->buildProblemReportsSummary($fiscalYear, $filters),
            'referral_register', 'referrals_status' => $this->buildReferralRegister($fiscalYear, $filters, $user),
            'audit_activity' => $this->buildAuditActivityReport($fiscalYear, $filters, $user),
            'summons_log' => $this->buildSummonsLog($fiscalYear, $filters, $user),
            'personnel_list' => $this->buildPersonnelList($filters, $user),
            'year_over_year' => $this->buildYearOverYear($fiscalYear, $filters, $columns, $user),
            default => ['rows' => [], 'totals' => [], 'summary' => [], 'columns' => $columns],
        };

        $finalColumns = $result['columns'] ?? $columns;
        $docType = $template->signatory_document_type ?: ($canonical['signatory_document_type'] ?? 'monthly_report');
        $signatories = $this->signatoryResolver->forDocument($docType);

        return [
            'template' => $template,
            'columns' => $finalColumns,
            'rows' => $result['rows'],
            'totals' => $result['totals'] ?? [],
            'summary' => $result['summary'] ?? [],
            'applied_filters' => $this->describeFilters($fiscalYear, $filters),
            'signatories' => $signatories,
            'generated_at' => now(),
            'fiscal_year' => $fiscalYear,
        ];
    }

    public function recordGeneration(
        ReportTemplate $template,
        array $filters,
        string $format,
        ?FiscalYear $fiscalYear,
        User $user
    ): GeneratedReport {
        $record = GeneratedReport::create([
            'report_template_id' => $template->id,
            'report_key' => $template->key,
            'params' => $filters,
            'format' => $format,
            'fiscal_year_id' => $fiscalYear?->id,
            'generated_by' => $user->id,
        ]);

        $this->audit->log($user, 'report.generated', $record, [], [
            'report_key' => $template->key,
            'format' => $format,
            'fiscal_year_id' => $fiscalYear?->id,
            'filters' => $filters,
        ]);

        return $record;
    }

    public function recordDownload(GeneratedReport $generatedReport, User $user): void
    {
        $this->audit->log($user, 'report.downloaded', $generatedReport, [], [
            'report_key' => $generatedReport->report_key,
            'format' => $generatedReport->format,
            'generated_report_id' => $generatedReport->id,
        ]);
    }

    /**
     * @param  array<int, mixed>  $rawColumns
     * @return array<int, array{key: string, label: string, type: string, align: string}>
     */
    protected function normalizeColumns(array $rawColumns): array
    {
        $normalized = [];
        foreach ($rawColumns as $col) {
            if (is_string($col)) {
                $normalized[] = [
                    'key' => $col,
                    'label' => ucwords(str_replace('_', ' ', $col)),
                    'type' => 'string',
                    'align' => 'left',
                ];
            } elseif (is_array($col) && isset($col['key'])) {
                $normalized[] = [
                    'key' => (string) $col['key'],
                    'label' => (string) ($col['label'] ?? ucwords(str_replace('_', ' ', $col['key']))),
                    'type' => (string) ($col['type'] ?? 'string'),
                    'align' => (string) ($col['align'] ?? 'left'),
                ];
            }
        }

        return $normalized;
    }

    protected function buildKpAccomplishment(?FiscalYear $fiscalYear, array $filters, User $user): array
    {
        abort_unless($user->hasPermission('cases.view'), 403);

        $caseTypes = CaseType::query()->orderBy('sort_order')->orderBy('name')->get();
        $query = BarangayCase::query()->forFiscalYear($fiscalYear)->visibleTo($user);

        if (! empty($filters['month'])) {
            $query->whereMonth('filed_on', (int) $filters['month']);
        }

        $caseTypeGroups = $query
            ->select('case_type_id')
            ->selectRaw('COUNT(*) as filed')
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as settled', [CaseStatus::SETTLED])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as unsettled', [CaseStatus::UNSETTLED])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as escalated', [CaseStatus::ESCALATED])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as dismissed', [CaseStatus::DISMISSED])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as withdrawn', [CaseStatus::WITHDRAWN])
            ->selectRaw('SUM(CASE WHEN status IN (?, ?, ?) THEN 1 ELSE 0 END) as pending', [
                CaseStatus::FILED,
                CaseStatus::IN_MEDIATION,
                CaseStatus::IN_CONCILIATION,
            ])
            ->groupBy('case_type_id')
            ->get()
            ->keyBy('case_type_id');

        $rows = [];
        $totals = [
            'case_type' => 'TOTAL',
            'filed' => 0,
            'settled' => 0,
            'unsettled' => 0,
            'escalated' => 0,
            'dismissed' => 0,
            'withdrawn' => 0,
            'pending' => 0,
        ];

        foreach ($caseTypes as $type) {
            $group = $caseTypeGroups->get($type->id);
            $filed = (int) ($group?->filed ?? 0);
            $settled = (int) ($group?->settled ?? 0);
            $unsettled = (int) ($group?->unsettled ?? 0);
            $escalated = (int) ($group?->escalated ?? 0);
            $dismissed = (int) ($group?->dismissed ?? 0);
            $withdrawn = (int) ($group?->withdrawn ?? 0);
            $pending = (int) ($group?->pending ?? 0);

            $rows[] = [
                'case_type' => $type->name,
                'filed' => $filed,
                'settled' => $settled,
                'unsettled' => $unsettled,
                'escalated' => $escalated,
                'dismissed' => $dismissed,
                'withdrawn' => $withdrawn,
                'pending' => $pending,
            ];

            $totals['filed'] += $filed;
            $totals['settled'] += $settled;
            $totals['unsettled'] += $unsettled;
            $totals['escalated'] += $escalated;
            $totals['dismissed'] += $dismissed;
            $totals['withdrawn'] += $withdrawn;
            $totals['pending'] += $pending;
        }

        return [
            'rows' => $rows,
            'totals' => $totals,
            'summary' => [
                'Total Cases Filed' => $totals['filed'],
                'Total Settled' => $totals['settled'],
                'Total Escalated (CFA)' => $totals['escalated'],
                'Total Pending' => $totals['pending'],
            ],
        ];
    }

    protected function buildCaseSummary(?FiscalYear $fiscalYear, array $filters, User $user, array $columns): array
    {
        abort_unless($user->hasPermission('cases.view'), 403);

        $baseQuery = BarangayCase::query()->forFiscalYear($fiscalYear);

        if (! empty($filters['date_from'])) {
            $baseQuery->whereDate('filed_on', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $baseQuery->whereDate('filed_on', '<=', $filters['date_to']);
        }
        if (! empty($filters['case_type_id'])) {
            $baseQuery->where('case_type_id', (int) $filters['case_type_id']);
        }
        if (! empty($filters['status'])) {
            $statuses = is_array($filters['status']) ? $filters['status'] : [$filters['status']];
            $baseQuery->whereIn('status', array_filter($statuses));
        }
        if (! empty($filters['purok_id'])) {
            $baseQuery->where('purok_id', (int) $filters['purok_id']);
        }

        $visibleQuery = (clone $baseQuery)->visibleTo($user);
        $totalInScope = (clone $visibleQuery)->count();

        $cases = (clone $visibleQuery)
            ->with(['caseType', 'complainants', 'respondents'])
            ->withCount(['activeSummons', 'hearings'])
            ->orderByDesc('filed_on')
            ->orderByDesc('id')
            ->get();

        $rows = [];
        foreach ($cases as $case) {
            $compResidency = $case->complainants->pluck('pivot.residency_at_filing')->filter()->unique()->implode(', ')
                ?: ($case->complainants->pluck('residency_status')->filter()->unique()->implode(', ') ?: 'N/A');
            $respResidency = $case->respondents->pluck('pivot.residency_at_filing')->filter()->unique()->implode(', ')
                ?: ($case->respondents->pluck('residency_status')->filter()->unique()->implode(', ') ?: 'N/A');

            $rows[] = [
                'case_number' => $case->case_number,
                'filed_on' => $case->filed_on?->format('Y-m-d') ?? '',
                'title' => $case->title,
                'case_type' => $case->caseType?->name ?? 'Unassigned',
                'complainant_residency' => ucfirst(str_replace('_', ' ', $compResidency)),
                'respondent_residency' => ucfirst(str_replace('_', ' ', $respResidency)),
                'status' => CaseStatus::labels()[$case->status] ?? ucfirst(str_replace('_', ' ', $case->status)),
                'summons_count' => (int) $case->active_summons_count,
                'settled_on' => $case->settled_on?->format('Y-m-d') ?? '—',
                'hearings_count' => (int) $case->hearings_count,
                'outcome' => $case->settlement_terms ?: ($case->outcome_note ?: '—'),
            ];
        }

        return [
            'columns' => $columns,
            'rows' => $rows,
            'totals' => [],
            'summary' => [
                'Total Cases (Visible)' => $totalInScope,
                'Visible Rows' => count($rows),
            ],
        ];
    }

    protected function buildBlotterRegister(?FiscalYear $fiscalYear, array $filters, User $user): array
    {
        abort_unless($user->hasPermission('cases.view'), 403);

        $dateBasis = ($filters['date_basis'] ?? 'reported') === 'incident'
            ? 'incident_date'
            : 'reported_at';
        $query = Blotter::query()
            ->visibleTo($user)
            ->forFiscalYear($fiscalYear)
            ->with('purok:id,name')
            ->orderByDesc($dateBasis)
            ->orderByDesc('id');

        if (! empty($filters['date_from'])) {
            $query->whereDate($dateBasis, '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate($dateBasis, '<=', $filters['date_to']);
        }
        if (! empty($filters['purok_id'])) {
            $query->where('purok_id', (int) $filters['purok_id']);
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['recorded_by'])) {
            $query->where('recorded_by', (int) $filters['recorded_by']);
        }

        $blotters = $query->get([
            'id',
            'blotter_number',
            'incident_date',
            'reported_at',
            'incident_type',
            'purok_id',
            'source',
            'status',
        ]);
        $rows = $blotters->map(fn (Blotter $blotter): array => [
            'blotter_number' => $blotter->blotter_number,
            'incident_date' => $blotter->incident_date?->format('Y-m-d') ?? 'Not recorded',
            'reported_at' => $blotter->reported_at?->format('Y-m-d') ?? 'Not recorded',
            'incident_type' => $blotter->incident_type ?: 'Not classified',
            'purok' => $blotter->purok?->name ?? 'Unknown / Unverified',
            'source' => ucfirst(str_replace('_', ' ', (string) $blotter->source)),
            'status' => ucfirst(str_replace('_', ' ', (string) $blotter->status)),
        ])->all();

        return [
            'rows' => $rows,
            'totals' => [],
            'summary' => [
                'Blotter Entries' => $blotters->count(),
                'Concern Handoffs' => $blotters->where('source', 'concern_handoff')->count(),
            ],
        ];
    }

    protected function buildComplaintIntakeSummary(?FiscalYear $fiscalYear, array $filters, User $user): array
    {
        abort_unless($user->hasPermission('cases.view'), 403);

        $query = ComplaintIntake::query();
        if ($fiscalYear) {
            $query
                ->whereDate('submitted_at', '>=', $fiscalYear->starts_on)
                ->whereDate('submitted_at', '<=', $fiscalYear->ends_on);
        }
        if (! empty($filters['date_from'])) {
            $query->whereDate('submitted_at', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('submitted_at', '<=', $filters['date_to']);
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        $groups = $query
            ->selectRaw("COALESCE(source, 'Not recorded') as source_label")
            ->addSelect('status')
            ->selectRaw('COUNT(*) as intake_count')
            ->selectRaw('COUNT(case when case_id is not null then 1 end) as linked_case_count')
            ->groupBy('source', 'status')
            ->orderBy('source_label')
            ->orderBy('status')
            ->get();
        $rows = $groups->map(fn (object $group): array => [
            'source' => ucfirst(str_replace('_', ' ', $group->source_label)),
            'status' => ucfirst(str_replace('_', ' ', (string) $group->status)),
            'intake_count' => (int) $group->intake_count,
            'linked_case_count' => (int) $group->linked_case_count,
        ])->all();

        return [
            'rows' => $rows,
            'totals' => [
                'source' => 'TOTAL COMPLAINT INTAKES',
                'status' => '',
                'intake_count' => (int) $groups->sum('intake_count'),
                'linked_case_count' => (int) $groups->sum('linked_case_count'),
            ],
            'summary' => [
                'Complaint Intake Records' => (int) $groups->sum('intake_count'),
                'Complaint Intakes Linked to Cases' => (int) $groups->sum('linked_case_count'),
            ],
        ];
    }

    protected function buildPurokCategoryMatrix(
        ?FiscalYear $fiscalYear,
        array $filters,
        User $user,
        array $defaultColumns
    ): array {
        $puroks = Purok::query()->orderBy('name')->get(['id', 'name']);
        $categories = Category::query()->orderBy('name')->get(['id', 'name']);
        $reportQuery = Report::query()->forFiscalYear($fiscalYear);

        if (! empty($filters['date_from'])) {
            $reportQuery->whereDate('created_at', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $reportQuery->whereDate('created_at', '<=', $filters['date_to']);
        }

        $reportGroups = $reportQuery
            ->select('purok_id', 'category_id')
            ->selectRaw('COUNT(*) as record_count')
            ->groupBy('purok_id', 'category_id')
            ->get();

        $canViewFormalRecords = $user->hasPermission('cases.view');
        $blotterGroups = collect();
        $complaintGroups = collect();
        $caseGroups = collect();

        if ($canViewFormalRecords) {
            $blotterQuery = Blotter::query()->forFiscalYear($fiscalYear);
            $complaintQuery = ComplaintIntake::query();
            $caseQuery = BarangayCase::query()->forFiscalYear($fiscalYear)->visibleTo($user);

            if ($fiscalYear) {
                $complaintQuery
                    ->whereDate('submitted_at', '>=', $fiscalYear->starts_on)
                    ->whereDate('submitted_at', '<=', $fiscalYear->ends_on);
            }

            if (! empty($filters['date_from'])) {
                $blotterQuery->whereDate('reported_at', '>=', $filters['date_from']);
                $complaintQuery->whereDate('submitted_at', '>=', $filters['date_from']);
                $caseQuery->whereDate('filed_on', '>=', $filters['date_from']);
            }
            if (! empty($filters['date_to'])) {
                $blotterQuery->whereDate('reported_at', '<=', $filters['date_to']);
                $complaintQuery->whereDate('submitted_at', '<=', $filters['date_to']);
                $caseQuery->whereDate('filed_on', '<=', $filters['date_to']);
            }

            $blotterGroups = $blotterQuery
                ->select('purok_id')
                ->selectRaw('COUNT(*) as record_count')
                ->groupBy('purok_id')
                ->get()
                ->keyBy(fn (object $row): string => (string) ($row->purok_id ?? 'unknown'));
            $complaintGroups = $complaintQuery
                ->select('purok_id')
                ->selectRaw('COUNT(*) as record_count')
                ->groupBy('purok_id')
                ->get()
                ->keyBy(fn (object $row): string => (string) ($row->purok_id ?? 'unknown'));
            $caseGroups = $caseQuery
                ->select('purok_id')
                ->selectRaw('COUNT(*) as record_count')
                ->groupBy('purok_id')
                ->get()
                ->keyBy(fn (object $row): string => (string) ($row->purok_id ?? 'unknown'));
        }

        $categoryKeys = $categories->mapWithKeys(fn (Category $category): array => [
            $category->id => 'category_'.$category->id,
        ]);
        $columns = [
            ['key' => 'purok', 'label' => 'Recorded Purok', 'type' => 'string', 'align' => 'left'],
        ];
        foreach ($categories as $category) {
            $columns[] = [
                'key' => 'category_'.$category->id,
                'label' => $category->name,
                'type' => 'int',
                'align' => 'right',
            ];
        }
        $columns[] = ['key' => 'category_unclassified', 'label' => 'Unclassified Concern Submissions', 'type' => 'int', 'align' => 'right'];

        if ($canViewFormalRecords) {
            $columns[] = ['key' => 'blotter_entries', 'label' => 'Blotter Entries', 'type' => 'int', 'align' => 'right'];
            $columns[] = ['key' => 'complaint_intakes', 'label' => 'Complaint Intakes', 'type' => 'int', 'align' => 'right'];
            $columns[] = ['key' => 'barangay_cases', 'label' => 'Barangay Cases', 'type' => 'int', 'align' => 'right'];
        }

        $totals = ['purok' => 'TOTAL'];
        foreach ($categoryKeys as $columnKey) {
            $totals[$columnKey] = 0;
        }
        $totals['category_unclassified'] = 0;
        if ($canViewFormalRecords) {
            $totals['blotter_entries'] = 0;
            $totals['complaint_intakes'] = 0;
            $totals['barangay_cases'] = 0;
        }

        $rows = [];
        $purokRows = $puroks->map(fn (Purok $purok): array => [
            'id' => (string) $purok->id,
            'name' => $purok->name,
        ])->all();
        $purokRows[] = ['id' => 'unknown', 'name' => 'Unknown / Unverified'];

        foreach ($purokRows as $purokRow) {
            $row = ['purok' => $purokRow['name']];
            foreach ($categoryKeys as $categoryId => $columnKey) {
                $count = (int) $reportGroups
                    ->where('purok_id', $purokRow['id'] === 'unknown' ? null : (int) $purokRow['id'])
                    ->where('category_id', (int) $categoryId)
                    ->sum('record_count');
                $row[$columnKey] = $count;
                $totals[$columnKey] += $count;
            }

            $unclassifiedCount = (int) $reportGroups
                ->where('purok_id', $purokRow['id'] === 'unknown' ? null : (int) $purokRow['id'])
                ->whereNull('category_id')
                ->sum('record_count');
            $row['category_unclassified'] = $unclassifiedCount;
            $totals['category_unclassified'] += $unclassifiedCount;

            if ($canViewFormalRecords) {
                $groupKey = $purokRow['id'];
                $row['blotter_entries'] = (int) ($blotterGroups->get($groupKey)?->record_count ?? 0);
                $row['complaint_intakes'] = (int) ($complaintGroups->get($groupKey)?->record_count ?? 0);
                $row['barangay_cases'] = (int) ($caseGroups->get($groupKey)?->record_count ?? 0);
                $totals['blotter_entries'] += $row['blotter_entries'];
                $totals['complaint_intakes'] += $row['complaint_intakes'];
                $totals['barangay_cases'] += $row['barangay_cases'];
            }

            $rows[] = $row;
        }

        $summary = [
            'Concern Submission Records' => array_sum(array_map(
                fn (string $key): int => (int) $totals[$key],
                [...$categoryKeys->values()->all(), 'category_unclassified']
            )),
        ];
        if ($canViewFormalRecords) {
            $summary['Blotter Entries'] = $totals['blotter_entries'];
            $summary['Complaint Intakes'] = $totals['complaint_intakes'];
            $summary['Barangay Cases'] = $totals['barangay_cases'];
        }

        return [
            'columns' => $columns ?: $defaultColumns,
            'rows' => $rows,
            'totals' => $totals,
            'summary' => $summary,
        ];
    }

    protected function buildProblemReportsSummary(?FiscalYear $fiscalYear, array $filters): array
    {
        $driver = DB::connection()->getDriverName();
        $averageDaysExpression = match ($driver) {
            'sqlite' => 'AVG(CASE WHEN reports.status = ? AND reports.resolved_at IS NOT NULL AND reports.created_at <= reports.resolved_at THEN julianday(reports.resolved_at) - julianday(reports.created_at) END)',
            'mysql', 'mariadb' => 'AVG(CASE WHEN reports.status = ? AND reports.resolved_at IS NOT NULL AND reports.created_at <= reports.resolved_at THEN TIMESTAMPDIFF(MICROSECOND, reports.created_at, reports.resolved_at) / 86400000000 END)',
            default => throw new \LogicException("Unsupported database driver [{$driver}] for report resolution aggregation."),
        };
        $query = Report::query()
            ->forFiscalYear($fiscalYear)
            ->leftJoin('categories', 'reports.category_id', '=', 'categories.id')
            ->leftJoin('puroks', 'reports.purok_id', '=', 'puroks.id')
            ->selectRaw("COALESCE(categories.name, 'Unclassified') as category_label")
            ->selectRaw("COALESCE(puroks.name, 'Unknown / Unverified') as purok_label")
            ->addSelect('reports.status')
            ->selectRaw('COUNT(reports.id) as record_count')
            ->selectRaw('SUM(CASE WHEN reports.status = ? AND reports.resolved_at IS NOT NULL AND reports.created_at <= reports.resolved_at THEN 1 ELSE 0 END) as resolution_sample_size', ['resolved'])
            ->selectRaw($averageDaysExpression.' as average_days_to_resolve', ['resolved']);

        if (! empty($filters['date_from'])) {
            $query->whereDate('reports.created_at', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('reports.created_at', '<=', $filters['date_to']);
        }
        if (! empty($filters['purok_id'])) {
            $query->where('reports.purok_id', (int) $filters['purok_id']);
        }
        if (! empty($filters['category_id'])) {
            $query->where('reports.category_id', (int) $filters['category_id']);
        }
        if (! empty($filters['status'])) {
            $statuses = is_array($filters['status']) ? $filters['status'] : [$filters['status']];
            $query->whereIn('reports.status', array_filter($statuses));
        }

        $groups = $query
            ->groupBy('categories.name', 'puroks.name', 'reports.status')
            ->orderBy('category_label')
            ->orderBy('purok_label')
            ->orderBy('reports.status')
            ->get();
        $rows = [];
        $totalCount = 0;
        $resolvedCount = 0;
        $resolutionSampleSize = 0;

        foreach ($groups as $group) {
            $count = (int) $group->record_count;
            $sampleSize = (int) $group->resolution_sample_size;
            $totalCount += $count;
            $resolutionSampleSize += $sampleSize;
            if ($group->status === 'resolved') {
                $resolvedCount += $count;
            }

            $rows[] = [
                'category' => $group->category_label,
                'purok' => $group->purok_label,
                'status' => Report::STATUSES[$group->status] ?? ucfirst(str_replace('_', ' ', $group->status)),
                'count' => $count,
                'avg_days_to_resolve' => $group->average_days_to_resolve === null
                    ? '—'
                    : number_format((float) $group->average_days_to_resolve, 1).' d',
                'resolution_sample_size' => $sampleSize,
            ];
        }

        return [
            'rows' => $rows,
            'totals' => [
                'category' => 'TOTAL CONCERN SUBMISSIONS',
                'purok' => '',
                'status' => '',
                'count' => $totalCount,
                'avg_days_to_resolve' => '',
                'resolution_sample_size' => $resolutionSampleSize,
            ],
            'summary' => [
                'Concern Submission Records' => $totalCount,
                'Currently Resolved' => $resolvedCount,
                'Valid Resolution Durations (n)' => $resolutionSampleSize,
            ],
        ];
    }

    protected function buildReferralRegister(?FiscalYear $fiscalYear, array $filters, User $user): array
    {
        abort_unless($user->hasPermission('referrals.manage'), 403);

        $query = Referral::query()->forFiscalYear($fiscalYear);

        if (! empty($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }
        if (! empty($filters['partner_agency_id'])) {
            $query->where('partner_agency_id', (int) $filters['partner_agency_id']);
        } elseif (! empty($filters['office_id'])) {
            $query->where('partner_agency_id', (int) $filters['office_id']);
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        $asOf = now();
        $summary = (clone $query)
            ->selectRaw('COUNT(*) as total_referrals')
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as prepared_referrals', ['prepared'])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as sent_referrals', ['sent'])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as acknowledged_referrals', ['acknowledged'])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as action_taken_referrals', ['action_taken'])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as closed_referrals', ['closed'])
            ->selectRaw('SUM(CASE WHEN status != ? AND follow_up_at IS NOT NULL AND follow_up_at < ? THEN 1 ELSE 0 END) as overdue_follow_ups', [
                'closed',
                $asOf->toDateTimeString(),
            ])
            ->selectRaw('SUM(CASE WHEN outcome = ? THEN 1 ELSE 0 END) as declined_outcomes', ['declined'])
            ->selectRaw('SUM(CASE WHEN outcome = ? THEN 1 ELSE 0 END) as no_response_outcomes', ['no_response'])
            ->first();

        $referrals = (clone $query)
            ->with(['partnerAgency:id,name', 'report.category:id,name'])
            ->orderByDesc('id')
            ->get();
        $rows = [];
        foreach ($referrals as $referral) {
            $rows[] = [
                'reference_no' => $referral->reference_no ?? 'Not assigned',
                'date_prepared' => $referral->created_at?->format('Y-m-d') ?? '',
                'date_sent' => $referral->sent_at?->format('Y-m-d') ?? 'Not sent',
                'office' => $referral->agencyDisplayName(),
                'category' => $referral->report?->category?->name ?? 'Unassigned',
                'status' => Referral::STATUSES[$referral->status] ?? ucfirst($referral->status),
                'outcome' => $referral->outcome ? (Referral::OUTCOMES[$referral->outcome] ?? ucfirst($referral->outcome)) : 'Pending',
                'follow_up_date' => $referral->follow_up_at?->format('Y-m-d') ?? '—',
                'sent_at' => $referral->sent_at?->format('Y-m-d') ?? 'Not sent',
                'follow_up_at' => $referral->follow_up_at?->format('Y-m-d') ?? '—',
            ];
        }

        return [
            'rows' => $rows,
            'totals' => [],
            'summary' => [
                'Total Referral Records' => (int) ($summary?->total_referrals ?? 0),
                'Prepared (Not Sent)' => (int) ($summary?->prepared_referrals ?? 0),
                'Sent' => (int) ($summary?->sent_referrals ?? 0),
                'Acknowledged' => (int) ($summary?->acknowledged_referrals ?? 0),
                'Action Taken' => (int) ($summary?->action_taken_referrals ?? 0),
                'Closed' => (int) ($summary?->closed_referrals ?? 0),
                'Overdue Follow-ups' => (int) ($summary?->overdue_follow_ups ?? 0),
                'Declined Outcomes' => (int) ($summary?->declined_outcomes ?? 0),
                'No-response Outcomes' => (int) ($summary?->no_response_outcomes ?? 0),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *   rows: array<int, array<string, mixed>>,
     *   totals: array<string, mixed>,
     *   summary: array<string, int>
     * }
     */
    protected function buildAuditActivityReport(?FiscalYear $fiscalYear, array $filters, User $user): array
    {
        abort_unless($user->hasPermission('audit.view'), 403);

        $query = AuditLog::query()
            ->select(['id', 'user_id', 'action', 'model', 'model_id', 'created_at'])
            ->with('user:id,name');

        if ($fiscalYear) {
            $query
                ->whereDate('created_at', '>=', $fiscalYear->starts_on)
                ->whereDate('created_at', '<=', $fiscalYear->ends_on);
        }
        if (! empty($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        $auditLogs = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::AUDIT_ACTIVITY_ROW_LIMIT + 1)
            ->get();

        if ($auditLogs->count() > self::AUDIT_ACTIVITY_ROW_LIMIT) {
            throw ValidationException::withMessages([
                'date_from' => 'This audit report exceeds the 5,000-row limit. Select a smaller date range or fiscal year.',
            ]);
        }

        $rows = $auditLogs->map(fn (AuditLog $auditLog): array => [
            'actor' => $auditLog->user?->name ?? 'System / deleted user',
            'action' => $auditLog->action,
            'record_type' => $auditLog->model ? class_basename($auditLog->model) : 'Not recorded',
            'record_id' => $auditLog->model_id !== null ? (string) $auditLog->model_id : 'Not recorded',
            'occurred_at' => $auditLog->created_at?->format('Y-m-d H:i:s') ?? '',
        ])->all();

        return [
            'rows' => $rows,
            'totals' => [],
            'summary' => [
                'Audit Events' => count($rows),
            ],
        ];
    }

    protected function buildSummonsLog(?FiscalYear $fiscalYear, array $filters, User $user): array
    {
        abort_unless($user->hasPermission('cases.view'), 403);

        $visibleCaseIds = BarangayCase::query()
            ->forFiscalYear($fiscalYear)
            ->visibleTo($user)
            ->when(! empty($filters['case_type_id']), fn ($q) => $q->where('case_type_id', (int) $filters['case_type_id']))
            ->pluck('id');

        $query = Summons::query()
            ->with(['barangayCase:id,case_number', 'respondentCaseParty.party:id,full_name'])
            ->whereIn('case_id', $visibleCaseIds)
            ->orderByDesc('issued_on')
            ->orderByDesc('id');

        if (! empty($filters['date_from'])) {
            $query->whereDate('issued_on', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('issued_on', '<=', $filters['date_to']);
        }
        if (! empty($filters['service_result'])) {
            $query->where('service_result', $filters['service_result']);
        }

        $summonsList = $query->get();
        $rows = [];
        foreach ($summonsList as $summons) {
            $rows[] = [
                'summons_number' => $summons->summons_number ?? ('#'.$summons->sequence_no),
                'case_number' => $summons->barangayCase?->case_number ?? '—',
                'respondent' => $summons->respondentCaseParty?->party?->full_name ?? '—',
                'issued_on' => $summons->issued_on?->format('Y-m-d') ?? '',
                'hearing_date' => $summons->hearing_at?->format('Y-m-d H:i') ?? '—',
                'service_result' => ucfirst(str_replace('_', ' ', $summons->service_result)),
                'attendance' => ucfirst(str_replace('_', ' ', $summons->attendance)),
                'voided' => $summons->voided_at ? 'Yes' : 'No',
            ];
        }

        return [
            'rows' => $rows,
            'totals' => [],
            'summary' => [
                'Total Summons' => $summonsList->count(),
                'Received / Served' => $summonsList->whereIn('service_result', ['received', 'served_personal', 'served_substituted'])->count(),
                'Voided' => $summonsList->whereNotNull('voided_at')->count(),
            ],
        ];
    }

    protected function buildPersonnelList(array $filters, User $user): array
    {
        abort_unless($user->hasPermission('users.manage'), 403);

        $query = User::query()
            ->whereIn('role', [UserRole::ADMIN, UserRole::STAFF])
            ->orderByDesc('is_active')
            ->orderBy('name');

        if (! empty($filters['position'])) {
            $query->where('position', (string) $filters['position']);
        }
        if (isset($filters['status']) && $filters['status'] !== '') {
            $query->where('is_active', $filters['status'] === 'active');
        }

        $officials = $query->get();
        $rows = [];
        foreach ($officials as $person) {
            $rows[] = [
                'full_name' => $person->name,
                'position' => $person->position_label ?? 'Unassigned',
                'term_start' => $person->term_start?->format('Y-m-d') ?? '—',
                'term_end' => $person->term_end?->format('Y-m-d') ?? 'Present',
                'signatory' => $person->is_signatory ? 'Yes' : 'No',
                'status' => $person->is_active ? 'Active' : 'Inactive',
            ];
        }

        return [
            'rows' => $rows,
            'totals' => [],
            'summary' => [
                'Total Officials' => $officials->count(),
                'Active' => $officials->where('is_active', true)->count(),
                'Authorized Signatories' => $officials->where('is_signatory', true)->where('is_active', true)->count(),
            ],
        ];
    }

    protected function buildYearOverYear(
        ?FiscalYear $fiscalYear,
        array $filters,
        array $defaultColumns,
        User $user
    ): array {
        abort_unless($user->hasPermission('cases.view'), 403);

        $fyB = $fiscalYear ?? FiscalYear::query()->orderByDesc('year')->first();
        $fyA = ! empty($filters['compare_fiscal_year_id'])
            ? FiscalYear::find((int) $filters['compare_fiscal_year_id'])
            : ($fyB ? FiscalYear::query()->where('year', '<', $fyB->year)->orderByDesc('year')->first() : null);

        $labelA = $fyA ? $fyA->label : 'Previous FY';
        $labelB = $fyB ? $fyB->label : 'Current FY';

        $columns = [
            ['key' => 'metric', 'label' => 'Operational Metric', 'type' => 'string', 'align' => 'left'],
            ['key' => 'fy_a', 'label' => $labelA, 'type' => 'int', 'align' => 'right'],
            ['key' => 'fy_b', 'label' => $labelB, 'type' => 'int', 'align' => 'right'],
            ['key' => 'change', 'label' => 'Change', 'type' => 'string', 'align' => 'right'],
            ['key' => 'change_percent', 'label' => 'Change %', 'type' => 'percent', 'align' => 'right'],
        ];

        $metrics = [
            'Problem Reports Filed' => [
                $fyA ? Report::query()->where('fiscal_year_id', $fyA->id)->count() : 0,
                $fyB ? Report::query()->where('fiscal_year_id', $fyB->id)->count() : 0,
            ],
            'Problem Reports Resolved' => [
                $fyA ? Report::query()->where('fiscal_year_id', $fyA->id)->where('status', 'resolved')->count() : 0,
                $fyB ? Report::query()->where('fiscal_year_id', $fyB->id)->where('status', 'resolved')->count() : 0,
            ],
            'External Referrals Sent' => [
                $fyA ? Referral::query()->where('fiscal_year_id', $fyA->id)->count() : 0,
                $fyB ? Referral::query()->where('fiscal_year_id', $fyB->id)->count() : 0,
            ],
            'KP Cases Filed' => [
                $fyA ? BarangayCase::query()->visibleTo($user)->where('fiscal_year_id', $fyA->id)->count() : 0,
                $fyB ? BarangayCase::query()->visibleTo($user)->where('fiscal_year_id', $fyB->id)->count() : 0,
            ],
            'KP Cases Settled' => [
                $fyA ? BarangayCase::query()->visibleTo($user)->where('fiscal_year_id', $fyA->id)->where('status', CaseStatus::SETTLED)->count() : 0,
                $fyB ? BarangayCase::query()->visibleTo($user)->where('fiscal_year_id', $fyB->id)->where('status', CaseStatus::SETTLED)->count() : 0,
            ],
        ];

        $rows = [];
        foreach ($metrics as $label => [$valA, $valB]) {
            $diff = $valB - $valA;
            $pct = $valA > 0
                ? sprintf('%+.1f%%', ($diff / $valA) * 100)
                : 'N/A';

            $rows[] = [
                'metric' => $label,
                'fy_a' => $valA,
                'fy_b' => $valB,
                'change' => sprintf('%+d', $diff),
                'change_percent' => $pct,
            ];
        }

        return [
            'columns' => $columns ?: $defaultColumns,
            'rows' => $rows,
            'totals' => [],
            'summary' => [
                'Baseline Year' => $labelA,
                'Comparison Year' => $labelB,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, string>
     */
    protected function describeFilters(?FiscalYear $fiscalYear, array $filters): array
    {
        $described = [
            'Fiscal Year' => $fiscalYear ? $fiscalYear->label : 'All Fiscal Years',
        ];
        $dateBasis = ($filters['date_basis'] ?? 'reported') === 'incident'
            ? 'incident date'
            : 'date recorded';
        if (isset($filters['date_basis'])) {
            $described['Date basis'] = ucfirst($dateBasis);
        }

        if (! empty($filters['month'])) {
            $monthNum = (int) $filters['month'];
            $described['Month'] = date('F', mktime(0, 0, 0, max(1, min(12, $monthNum)), 1));
        }
        if (! empty($filters['date_from'])) {
            $described['From'.(isset($filters['date_basis']) ? ' ('.$dateBasis.')' : '')] = (string) $filters['date_from'];
        }
        if (! empty($filters['date_to'])) {
            $described['To'.(isset($filters['date_basis']) ? ' ('.$dateBasis.')' : '')] = (string) $filters['date_to'];
        }
        if (! empty($filters['purok_id'])) {
            $described['Purok'] = Purok::find((int) $filters['purok_id'])?->name ?? (string) $filters['purok_id'];
        }
        if (! empty($filters['category_id'])) {
            $described['Category'] = Category::find((int) $filters['category_id'])?->name ?? (string) $filters['category_id'];
        }
        if (! empty($filters['case_type_id'])) {
            $described['Case Type'] = CaseType::find((int) $filters['case_type_id'])?->name ?? (string) $filters['case_type_id'];
        }
        if (! empty($filters['partner_agency_id'])) {
            $described['Partner Agency'] = PartnerAgency::find((int) $filters['partner_agency_id'])?->name ?? (string) $filters['partner_agency_id'];
        } elseif (! empty($filters['office_id'])) {
            $described['Partner Agency'] = PartnerAgency::find((int) $filters['office_id'])?->name ?? (string) $filters['office_id'];
        }
        if (! empty($filters['position'])) {
            $described['Position'] = BarangayPosition::label((string) $filters['position']) ?? (string) $filters['position'];
        }
        if (! empty($filters['recorded_by'])) {
            $described['Recording officer'] = User::find((int) $filters['recorded_by'])?->name ?? (string) $filters['recorded_by'];
        }
        if (! empty($filters['status'])) {
            $statusVal = is_array($filters['status']) ? implode(', ', $filters['status']) : (string) $filters['status'];
            $described['Status'] = ucfirst(str_replace('_', ' ', $statusVal));
        }

        return $described;
    }
}
