<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\Report;
use App\Models\SheetData;
use App\Services\AnalysisService;
use App\Traits\ApiResponse;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ReportController extends Controller
{
    use ApiResponse;

    public function __construct(private AnalysisService $analysisService)
    {
    }

    /**
     * Return a small, paginated report list. Search checks both the report title
     * and the original source filename without loading each summary_data JSON.
     */
    public function index(Request $request)
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $userId = $request->user()->id;
        $search = trim((string) ($validated['search'] ?? ''));
        $perPage = (int) ($validated['per_page'] ?? 12);

        $query = Report::query()
            ->where('user_id', $userId)
            ->select(['id', 'user_id', 'document_id', 'title', 'created_at'])
            ->with(['document' => function ($documentQuery) use ($userId) {
                $documentQuery
                    ->where('user_id', $userId)
                    ->select(['id', 'file_name', 'status', 'profile_report_id', 'error_message']);
            }]);

        if ($search !== '') {
            $query->where(function ($reportsQuery) use ($search, $userId) {
                $reportsQuery
                    ->where('title', 'like', '%'.$search.'%')
                    ->orWhereHas('document', function ($documentsQuery) use ($search, $userId) {
                        $documentsQuery
                            ->where('user_id', $userId)
                            ->where('file_name', 'like', '%'.$search.'%');
                    });
            });
        }

        $reports = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        return $this->successResponse($reports);
    }

    /**
     * Lightweight report/document status for polling while background analysis runs.
     * Does not serialize report summaries or document profiling payloads.
     */
    public function status(Request $request, int $reportId)
    {
        $userId = $request->user()->id;

        $report = Report::query()
            ->where('user_id', $userId)
            ->select(['id', 'user_id', 'document_id'])
            ->with(['document' => function ($documentQuery) use ($userId) {
                $documentQuery
                    ->where('user_id', $userId)
                    ->select(['id', 'status', 'updated_at']);
            }])
            ->findOrFail($reportId);

        return $this->successResponse([
            'report_id' => $report->id,
            'document_id' => $report->document_id,
            'status' => $report->document?->status ?? 'unknown',
            'document_updated_at' => $report->document?->updated_at?->toISOString(),
        ]);
    }

    public function getDocumentData(Request $request, $documentId)
    {
        $document = Document::where('user_id', $request->user()->id)->findOrFail($documentId);

        $firstSheet = $document->sheets()->first();
        if (! $firstSheet) {
            return $this->errorResponse('لا توجد شيتات في هذا الملف.', 404);
        }

        $query = SheetData::where('sheet_id', $firstSheet->id);

        if ($request->has('search')) {
            $searchTerm = $request->input('search');
            $query->whereRaw('JSON_SEARCH(data, "all", ?) IS NOT NULL', ["%{$searchTerm}%"]);
        }

        $data = $query->orderBy('row_index')->paginate(50);

        return $this->successResponse($data);
    }

    public function generate(Request $request, $documentId)
    {
        $document = Document::where('user_id', $request->user()->id)
            ->with('sheets')
            ->findOrFail($documentId);

        $request->validate([
            'title' => 'required|string|max:255',
            'config' => 'nullable|array',
            'config.group_by' => 'nullable|string',
            'config.target_column' => 'nullable|string',
        ]);

        try {
            $report = $this->analysisService->generateReport(
                $document,
                $request->title,
                $request->config ?? []
            );

            Cache::forget('user_reports_summary_v2_'.$request->user()->id);

            return $this->successResponse($report, 'تم إنشاء التقرير بنجاح.', 201);
        } catch (Exception $e) {
            Log::error('Report Generation Failed: '.$e->getMessage(), ['document_id' => $documentId]);

            return $this->errorResponse('حدث خطأ داخلي أثناء تحليل البيانات وتوليد التقرير.', 500);
        }
    }

    public function show(Request $request, int $reportId)
    {
        $userId = $request->user()->id;

        $report = Report::query()
            ->where('user_id', $userId)
            ->with([
                'document' => function ($documentQuery) use ($userId) {
                    $documentQuery
                        ->where('user_id', $userId)
                        ->select([
                            'id',
                            'user_id',
                            'file_name',
                            'status',
                            'profile_report_id',
                            'error_message',
                            'updated_at',
                        ])
                        ->with('sheets:id,document_id,sheet_name');
                },
            ])
            ->findOrFail($reportId);

        return $this->successResponse($report);
    }

    public function summary(Request $request)
    {
        try {
            $userId = $request->user()->id;
            $cacheKey = 'user_reports_summary_v2_'.$userId;

            $summaryData = Cache::remember($cacheKey, now()->addMinutes(15), function () use ($userId) {
                return $this->analysisService->getUserReportsSummary($userId);
            });

            return $this->successResponse($summaryData, 'تم جلب ملخص التقارير بنجاح.');
        } catch (Exception $e) {
            Log::error('Reports Summary Fetch Failed: '.$e->getMessage(), ['user_id' => $request->user()->id]);

            return $this->errorResponse('تعذر جلب بيانات الملخص في الوقت الحالي.', 500);
        }
    }
}
