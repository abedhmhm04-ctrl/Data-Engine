<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Report;
use App\Models\ReportFeedback;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReportFeedbackController extends Controller
{
    use ApiResponse;

    private const REASONS = [
        'clarity',
        'accuracy',
        'navigation',
        'speed',
        'other',
    ];

    public function show(Request $request, int $reportId)
    {
        $report = $this->findOwnedReport($request, $reportId);

        if (! $this->isRateable($report)) {
            return $this->errorResponse('يمكنك تقييم التقرير بعد انتهاء المعالجة.', 409);
        }

        $feedback = ReportFeedback::query()
            ->where('user_id', $request->user()->id)
            ->where('report_id', $report->id)
            ->first();

        return $this->successResponse($this->present($feedback));
    }

    public function store(Request $request, int $reportId)
    {
        $validated = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'reason' => ['nullable', 'string', Rule::in(self::REASONS)],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);

        $report = $this->findOwnedReport($request, $reportId);

        if (! $this->isRateable($report)) {
            return $this->errorResponse('يمكنك تقييم التقرير بعد انتهاء المعالجة.', 409);
        }

        // A unique user/report key ensures one editable rating per customer and report.
        $feedback = ReportFeedback::updateOrCreate(
            [
                'user_id' => $request->user()->id,
                'report_id' => $report->id,
            ],
            [
                'rating' => $validated['rating'],
                'reason' => $validated['reason'] ?? null,
                'comment' => isset($validated['comment']) ? trim($validated['comment']) : null,
            ]
        );

        return $this->successResponse(
            $this->present($feedback),
            'تم حفظ تقييمك، شكرًا لمساعدتنا على تحسين التجربة.'
        );
    }

    private function findOwnedReport(Request $request, int $reportId): Report
    {
        return Report::query()
            ->where('user_id', $request->user()->id)
            ->with('document:id,status')
            ->findOrFail($reportId);
    }

    private function isRateable(Report $report): bool
    {
        return in_array($report->document?->status, ['completed', 'failed'], true);
    }

    private function present(?ReportFeedback $feedback): ?array
    {
        if (! $feedback) {
            return null;
        }

        return [
            'id' => $feedback->id,
            'rating' => $feedback->rating,
            'reason' => $feedback->reason,
            'comment' => $feedback->comment,
            'created_at' => $feedback->created_at?->toISOString(),
            'updated_at' => $feedback->updated_at?->toISOString(),
        ];
    }
}
