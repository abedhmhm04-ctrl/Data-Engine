<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Report;
use App\Models\ReportFeedback;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportFeedbackTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_owner_can_submit_and_read_feedback(): void
    {
        $user = User::factory()->create();
        $report = $this->createReport($user);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/reports/{$report->id}/feedback", [
                'rating' => 5,
                'reason' => 'clarity',
                'comment' => 'النتائج واضحة وسهلة المتابعة.',
            ])
            ->assertOk()
            ->assertJsonPath('data.rating', 5)
            ->assertJsonPath('data.reason', 'clarity')
            ->assertJsonMissingPath('data.user_id')
            ->assertJsonMissingPath('data.report_id');

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/reports/{$report->id}/feedback")
            ->assertOk()
            ->assertJsonPath('data.rating', 5)
            ->assertJsonPath('data.comment', 'النتائج واضحة وسهلة المتابعة.');
    }

    public function test_feedback_is_updated_instead_of_duplicated(): void
    {
        $user = User::factory()->create();
        $report = $this->createReport($user);

        $this->actingAs($user, 'sanctum')->postJson("/api/reports/{$report->id}/feedback", [
            'rating' => 3,
            'reason' => 'navigation',
        ])->assertOk();

        $this->actingAs($user, 'sanctum')->postJson("/api/reports/{$report->id}/feedback", [
            'rating' => 4,
            'reason' => 'clarity',
            'comment' => 'أصبحت النتائج أوضح.',
        ])->assertOk()->assertJsonPath('data.rating', 4);

        $this->assertSame(
            1,
            ReportFeedback::query()
                ->where('user_id', $user->id)
                ->where('report_id', $report->id)
                ->count()
        );
    }

    public function test_feedback_is_scoped_to_the_authenticated_report_owner(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $report = $this->createReport($owner);

        $this->actingAs($otherUser, 'sanctum')
            ->getJson("/api/reports/{$report->id}/feedback")
            ->assertNotFound();

        $this->actingAs($otherUser, 'sanctum')
            ->postJson("/api/reports/{$report->id}/feedback", [
                'rating' => 5,
            ])
            ->assertNotFound();

        $this->assertDatabaseMissing('report_feedback', [
            'user_id' => $otherUser->id,
            'report_id' => $report->id,
        ]);
    }

    public function test_feedback_validates_rating_reason_and_comment_length(): void
    {
        $user = User::factory()->create();
        $report = $this->createReport($user);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/reports/{$report->id}/feedback", [
                'rating' => 6,
                'reason' => 'unknown-reason',
                'comment' => str_repeat('x', 1001),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['rating', 'reason', 'comment']);
    }

    public function test_feedback_is_not_available_while_document_is_processing(): void
    {
        $user = User::factory()->create();
        $report = $this->createReport($user, 'processing');

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/reports/{$report->id}/feedback")
            ->assertStatus(409);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/reports/{$report->id}/feedback", ['rating' => 4])
            ->assertStatus(409);
    }

    private function createReport(User $user, string $status = 'completed'): Report
    {
        $document = Document::create([
            'user_id' => $user->id,
            'file_name' => 'feedback-dataset.csv',
            'file_path' => "documents/{$user->id}/feedback-dataset.csv",
            'status' => $status,
            'row_count' => 2,
        ]);

        return Report::create([
            'user_id' => $user->id,
            'document_id' => $document->id,
            'title' => 'Feedback test report',
            'summary_data' => ['Sales' => ['meta' => ['total_rows' => 2]]],
        ]);
    }
}
