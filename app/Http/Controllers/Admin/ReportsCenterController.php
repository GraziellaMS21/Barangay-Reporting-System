<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CaseType;
use App\Models\Category;
use App\Models\ComplaintIntake;
use App\Models\FiscalYear;
use App\Models\GeneratedReport;
use App\Models\PartnerAgency;
use App\Models\Purok;
use App\Models\Referral;
use App\Models\Report;
use App\Models\User;
use App\Services\FiscalYearContext;
use App\Services\Reporting\ReportGeneratorService;
use App\Support\BarangayPosition;
use App\Support\CaseStatus;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportsCenterController extends Controller
{
    public function __construct(
        protected ReportGeneratorService $reportGenerator,
        protected FiscalYearContext $fiscalYearContext,
    ) {}

    public function index(): View
    {
        $templates = $this->reportGenerator->catalog();
        $viewingFiscalYear = $this->fiscalYearContext->viewing();
        $defaultFormat = (string) setting('reports.default_format', 'print');

        return view('admin.reports-center.index', compact(
            'templates',
            'viewingFiscalYear',
            'defaultFormat'
        ));
    }

    public function show(Request $request, string $key): View
    {
        $filters = $this->validatedFilters($request);

        $reportData = $this->reportGenerator->build($key, $filters, $request->user());

        $filterOptions = [
            'fiscalYears' => FiscalYear::query()->orderByDesc('year')->get(),
            'puroks' => Purok::query()->orderBy('name')->get(),
            'categories' => Category::query()->where('is_active', true)->orderBy('name')->get(),
            'caseTypes' => CaseType::query()->orderBy('sort_order')->orderBy('name')->get(),
            'offices' => PartnerAgency::query()->orderBy('name')->get(),
            'positions' => BarangayPosition::options(),
            'recordingOfficers' => User::query()
                ->whereIn('role', ['admin', 'staff'])
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name']),
            'caseStatuses' => CaseStatus::labels(),
            'reportStatuses' => Report::STATUSES,
            'referralStatuses' => Referral::STATUSES,
            'blotterStatuses' => ['recorded' => 'Recorded', 'amended' => 'Amended', 'archived' => 'Archived'],
            'complaintStatuses' => ComplaintIntake::query()
                ->whereNotNull('status')
                ->distinct()
                ->orderBy('status')
                ->pluck('status')
                ->mapWithKeys(fn (string $status): array => [$status => ucfirst(str_replace('_', ' ', $status))]),
            'serviceResults' => [
                'pending' => 'Pending',
                'received' => 'Received',
                'refused' => 'Refused',
                'not_found' => 'Not found',
                'other' => 'Other',
            ],
            'months' => [
                1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
                5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
                9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December',
            ],
            'dateBases' => [
                'reported' => 'Date recorded',
                'incident' => 'Incident date',
            ],
        ];

        $paperSize = (string) setting('reports.paper_size', 'a4');
        $defaultFormat = (string) setting('reports.default_format', 'print');

        if ($request->boolean('print')) {
            abort_unless($request->user()->hasPermission('reports_center.export'), 403);

            $view = view('admin.reports-center.print', [
                ...$reportData,
                'paperSize' => $paperSize,
            ]);

            $this->reportGenerator->recordGeneration(
                $reportData['template'],
                $filters,
                'print',
                $reportData['fiscal_year'],
                $request->user()
            );

            return $view;
        }

        return view('admin.reports-center.show', [
            ...$reportData,
            'filters' => $filters,
            'filterOptions' => $filterOptions,
            'paperSize' => $paperSize,
            'defaultFormat' => $defaultFormat,
        ]);
    }

    public function export(Request $request, string $key): Response|StreamedResponse|BinaryFileResponse
    {
        $validated = $request->validate([
            'format' => ['required', 'string', Rule::in(['print', 'pdf', 'xlsx', 'excel', 'csv'])],
        ]);
        $format = strtolower($validated['format']);
        if ($format === 'excel') {
            $format = 'xlsx';
        }

        $filters = $this->validatedFilters($request);

        $reportData = $this->reportGenerator->build($key, $filters, $request->user());
        $template = $reportData['template'];
        $paperSize = (string) setting('reports.paper_size', 'a4');

        $response = $this->streamExport($key, $format, $reportData, $paperSize);
        $this->reportGenerator->recordGeneration(
            $template,
            $filters,
            $format,
            $reportData['fiscal_year'],
            $request->user()
        );

        return $response;
    }

    public function history(): View
    {
        $generatedReports = GeneratedReport::query()
            ->with(['reportTemplate', 'fiscalYear', 'generatedBy'])
            ->latest('id')
            ->paginate(25);

        return view('admin.reports-center.history', compact('generatedReports'));
    }

    public function download(Request $request, GeneratedReport $generatedReport): Response|StreamedResponse|BinaryFileResponse
    {
        $key = $generatedReport->report_key ?: ($generatedReport->reportTemplate?->key ?? 'case_summary');
        $params = is_array($generatedReport->params) ? $generatedReport->params : [];
        if ($generatedReport->fiscal_year_id && ! isset($params['fiscal_year_id'])) {
            $params['fiscal_year_id'] = $generatedReport->fiscal_year_id;
        }

        $format = match (strtolower($generatedReport->format ?: 'csv')) {
            'excel' => 'xlsx',
            'print', 'pdf', 'xlsx', 'csv' => strtolower($generatedReport->format ?: 'csv'),
            default => throw new \LogicException('The stored report export format is unsupported.'),
        };
        $reportData = $this->reportGenerator->build($key, $params, $request->user());
        $paperSize = (string) setting('reports.paper_size', 'a4');
        $response = $this->streamExport($key, $format, $reportData, $paperSize);
        $this->reportGenerator->recordDownload($generatedReport, $request->user());

        return $response;
    }

    /**
     * @param  array<string, mixed>  $reportData
     */
    protected function streamExport(
        string $key,
        string $format,
        array $reportData,
        string $paperSize
    ): Response|StreamedResponse|BinaryFileResponse {
        $template = $reportData['template'];
        $columns = $reportData['columns'];
        $rows = $reportData['rows'];
        $totals = $reportData['totals'];
        $generatedAt = $reportData['generated_at'];
        $filename = 'report-'.Str::slug($key).'-'.$generatedAt->format('Ymd-His');
        $metadata = [
            ['Report', $template->title],
            ['Definition', $template->description],
            ['Record type', $template->source],
            ['Generated at', $generatedAt->format('Y-m-d H:i:s T')],
            ['Applied filters', collect($reportData['applied_filters'] ?? [])
                ->map(fn (string $value, string $label): string => $label.': '.$value)
                ->implode('; ') ?: 'None'],
        ];

        if ($format === 'print') {
            $html = view('admin.reports-center.print', [
                ...$reportData,
                'paperSize' => $paperSize,
            ])->render();

            return response($html, 200, [
                'Content-Type' => 'text/html',
                'Content-Disposition' => 'attachment; filename="'.$filename.'.html"',
            ]);
        }

        if ($format === 'pdf') {
            $dompdfPaper = match (strtolower($paperSize)) {
                'letter' => 'letter',
                'legal', 'long', 'long_bond' => 'legal',
                default => 'a4',
            };
            $orientation = $template->orientation === 'landscape' ? 'landscape' : 'portrait';

            abort_unless(class_exists(Pdf::class), 503, 'PDF export is unavailable.');
            $pdf = Pdf::loadView('admin.reports-center.print', [
                ...$reportData,
                'paperSize' => $paperSize,
                'isPdf' => true,
            ])->setPaper($dompdfPaper, $orientation);

            return $pdf->download($filename.'.pdf');
        }

        if ($format === 'xlsx') {
            abort_unless(class_exists(XlsxWriter::class), 503, 'Excel export is unavailable.');

            $tempPath = tempnam(sys_get_temp_dir(), 'brg_report_');
            if ($tempPath === false) {
                throw new \RuntimeException('Unable to allocate a temporary file for the Excel export.');
            }

            try {
                $writer = new XlsxWriter;
                $writer->openToFile($tempPath);
                foreach ($metadata as [$label, $value]) {
                    $writer->addRow(Row::fromValues([
                        $this->safeSpreadsheetValue($label),
                        $this->safeSpreadsheetValue($value),
                    ]));
                }
                $writer->addRow(Row::fromValues([]));
                $writer->addRow(Row::fromValues(array_map(
                    fn (string $label): string => $this->safeSpreadsheetValue($label),
                    array_column($columns, 'label')
                )));

                foreach ($rows as $row) {
                    $line = [];
                    foreach ($columns as $column) {
                        $line[] = $this->safeSpreadsheetValue($row[$column['key']] ?? '');
                    }
                    $writer->addRow(Row::fromValues($line));
                }

                if ($totals !== []) {
                    $writer->addRow(Row::fromValues(array_map(
                        fn (array $column): string => $this->safeSpreadsheetValue($totals[$column['key']] ?? ''),
                        $columns
                    )));
                }

                $writer->close();
            } catch (\Throwable $exception) {
                if (is_file($tempPath)) {
                    unlink($tempPath);
                }

                throw $exception;
            }

            return response()->download($tempPath, $filename.'.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])->deleteFileAfterSend(true);
        }

        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new \RuntimeException('Unable to create a temporary stream for the CSV export.');
        }
        foreach ($metadata as [$label, $value]) {
            fputcsv($handle, [$this->safeSpreadsheetValue($label), $this->safeSpreadsheetValue($value)]);
        }
        fputcsv($handle, []);
        fputcsv($handle, array_map(
            fn (string $label): string => $this->safeSpreadsheetValue($label),
            array_column($columns, 'label')
        ));
        foreach ($rows as $row) {
            $line = [];
            foreach ($columns as $column) {
                $line[] = $this->safeSpreadsheetValue($row[$column['key']] ?? '');
            }
            fputcsv($handle, $line);
        }
        if ($totals !== []) {
            $totalLine = [];
            foreach ($columns as $column) {
                $totalLine[] = $this->safeSpreadsheetValue($totals[$column['key']] ?? '');
            }
            fputcsv($handle, $totalLine);
        }
        rewind($handle);
        $csvContent = (string) stream_get_contents($handle);
        fclose($handle);

        return response($csvContent, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'.csv"',
        ]);
    }

    private function safeSpreadsheetValue(mixed $value): string
    {
        $string = (string) $value;

        return preg_match('/^[\s\x00-\x1F]*[=+\-@]/', $string) === 1
            ? "'".$string
            : $string;
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedFilters(Request $request): array
    {
        $fiscalYearIds = FiscalYear::query()->pluck('id')->map(fn (int $id): string => (string) $id)->all();
        $recordingOfficerIds = User::query()
            ->whereIn('role', ['admin', 'staff'])
            ->where('is_active', true)
            ->pluck('id')
            ->map(fn (int $id): string => (string) $id)
            ->all();

        return $request->validate([
            'fiscal_year_id' => ['sometimes', 'nullable', Rule::in(['all', ...$fiscalYearIds])],
            'compare_fiscal_year_id' => ['sometimes', 'nullable', 'integer', 'exists:fiscal_years,id'],
            'month' => ['sometimes', 'nullable', 'integer', 'between:1,12'],
            'date_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'date_to' => [
                'sometimes',
                'nullable',
                'date_format:Y-m-d',
                ...($request->filled('date_from') ? ['after_or_equal:date_from'] : []),
            ],
            'date_basis' => ['sometimes', 'nullable', Rule::in(['reported', 'incident'])],
            'purok_id' => ['sometimes', 'nullable', 'integer', 'exists:puroks,id'],
            'category_id' => ['sometimes', 'nullable', 'integer', 'exists:categories,id'],
            'case_type_id' => ['sometimes', 'nullable', 'integer', 'exists:case_types,id'],
            'office_id' => ['sometimes', 'nullable', 'integer', 'exists:partner_agencies,id'],
            'partner_agency_id' => ['sometimes', 'nullable', 'integer', 'exists:partner_agencies,id'],
            'position' => ['sometimes', 'nullable', 'string', Rule::in(BarangayPosition::values())],
            'recorded_by' => ['sometimes', 'nullable', Rule::in($recordingOfficerIds)],
            'status' => ['sometimes', 'nullable', 'string', 'max:50'],
            'service_result' => ['sometimes', 'nullable', 'string', 'max:50'],
        ]);
    }
}
