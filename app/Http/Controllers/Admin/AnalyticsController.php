<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\FiscalYear;
use App\Models\Purok;
use App\Models\Report;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\FiscalYearContext;
use App\Services\Reporting\AnalyticsService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AnalyticsController extends Controller
{
    public function __construct(
        protected AnalyticsService $analyticsService,
        protected FiscalYearContext $fiscalYearContext,
        protected AuditLogger $audit,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $validator = Validator::make($request->query(), [
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'status' => ['nullable', Rule::in(['all', ...array_keys(Report::STATUSES)])],
            'category_id' => [
                'nullable',
                Rule::when(
                    $request->input('category_id') === 'unclassified',
                    [Rule::in(['unclassified'])],
                    ['integer', Rule::exists('categories', 'id')]
                ),
            ],
            'purok_id' => [
                'nullable',
                Rule::when(
                    $request->input('purok_id') === 'unassigned',
                    [Rule::in(['unassigned'])],
                    ['integer', Rule::exists('puroks', 'id')]
                ),
            ],
            'fiscal_year_id' => ['nullable', 'integer', Rule::exists('fiscal_years', 'id')],
        ]);

        $filters = $validator->validated();
        $analytics = $this->analyticsService->build($filters, $user);

        $fiscalYears = FiscalYear::query()->orderByDesc('starts_on')->get();
        $categories = Category::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $puroks = Purok::query()->orderBy('name')->get(['id', 'name']);
        $viewingFiscalYear = $this->fiscalYearContext->viewing();

        return view('admin.reports-center.analytics', compact(
            'analytics',
            'filters',
            'fiscalYears',
            'categories',
            'puroks',
            'viewingFiscalYear'
        ));
    }

    public function export(Request $request): Response|View
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        abort_unless($user->hasPermission('reports_center.export') || $user->role === 'admin', 403);

        $filters = $request->query();
        $analytics = $this->analyticsService->build($filters, $user);

        $format = strtolower($request->input('format', 'csv'));

        if ($format === 'print') {
            return view('admin.reports-center.analytics-print', compact('analytics'));
        }

        // CSV export
        $csvContent = $this->analyticsService->exportCsv($analytics);
        $filename = 'analytics-summary-'.now()->format('Ymd-His').'.csv';

        $this->audit->log($user, 'analytics.exported', 'analytics', [], [
            'format' => 'csv',
            'filters' => $filters,
        ]);

        return response($csvContent, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }
}
