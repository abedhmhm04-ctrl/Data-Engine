<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportsReadPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_list_is_paginated_and_includes_only_lightweight_source_metadata(): void
    {
        $user = User::factory()->create();

        for ($index = 1; $index <= 13; $index++) {
            $document = $this->createDocument($user, "dataset-{$index}.csv");
            Report::create([
                'user_id' => $user->id,
                'document_id' => $document->id,
                'title' => "Report {$index}",
                'summary_data' => ['large' => ['sample' => str_repeat('x', 100)]],
            ]);
        }

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/reports?per_page=12&page=1')
            ->assertOk()
            ->assertJsonPath('data.total', 13)
            ->assertJsonPath('data.per_page', 12)
            ->assertJsonCount(12, 'data.data')
            ->assertJsonPath('data.data.0.document.file_name', 'dataset-13.csv')
            ->assertJsonPath('data.data.0.document.status', 'completed')
            ->assertJsonMissingPath('data.data.0.summary_data');
    }

    public function test_report_search_matches_original_document_filename(): void
    {
        $user = User::factory()->create();
        $document = $this->createDocument($user, 'quarterly-sales-source.csv');

        Report::create([
            'user_id' => $user->id,
            'document_id' => $document->id,
            'title' => 'Automatic analysis',
            'summary_data' => ['meta' => ['total_rows' => 4]],
        ]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/reports?search=quarterly-sales')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.document.file_name', 'quarterly-sales-source.csv');
    }

    public function test_report_list_does_not_expose_a_document_owned_by_another_user(): void
    {
        $reportOwner = User::factory()->create();
        $documentOwner = User::factory()->create();
        $foreignDocument = $this->createDocument($documentOwner, 'foreign-private-source.csv', 'processing');

        Report::create([
            'user_id' => $reportOwner->id,
            'document_id' => $foreignDocument->id,
            'title' => 'Report with inconsistent relation',
            'summary_data' => ['meta' => ['total_rows' => 1]],
        ]);

        $this->actingAs($reportOwner, 'sanctum')
            ->getJson('/api/reports')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.document', null);

        $this->actingAs($reportOwner, 'sanctum')
            ->getJson('/api/reports?search=foreign-private-source')
            ->assertOk()
            ->assertJsonPath('data.total', 0);
    }

    public function test_report_status_endpoint_returns_only_processing_metadata(): void
    {
        $user = User::factory()->create();
        $document = $this->createDocument($user, 'in-progress.csv', 'processing');
        $report = Report::create([
            'user_id' => $user->id,
            'document_id' => $document->id,
            'title' => 'Partial report',
            'summary_data' => ['meta' => ['total_rows' => 1]],
        ]);

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/reports/{$report->id}/status")
            ->assertOk()
            ->assertJsonPath('data.status', 'processing')
            ->assertJsonMissingPath('data.summary_data');
    }

    public function test_report_status_endpoint_does_not_disclose_another_users_report(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $document = $this->createDocument($owner, 'private-report.csv', 'processing');
        $report = Report::create([
            'user_id' => $owner->id,
            'document_id' => $document->id,
            'title' => 'Private report',
            'summary_data' => ['meta' => ['total_rows' => 1]],
        ]);

        $this->actingAs($otherUser, 'sanctum')
            ->getJson("/api/reports/{$report->id}/status")
            ->assertNotFound();
    }

    public function test_document_status_feed_is_scoped_to_the_authenticated_user(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $this->createDocument($user, 'my-active-file.csv', 'processing');
        $this->createDocument($otherUser, 'other-active-file.csv', 'processing');

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/documents/status')
            ->assertOk();

        $this->assertSame(
            ['my-active-file.csv'],
            collect($response->json('data'))->pluck('file_name')->all()
        );
    }

    public function test_document_status_endpoint_excludes_large_profile_payloads(): void
    {
        $user = User::factory()->create();
        $document = $this->createDocument($user, 'large-profile.csv', 'processing');
        $document->forceFill([
            'profile_data' => ['large' => ['payload' => str_repeat('x', 1000)]],
            'detected_schemas' => ['sheet' => ['amount' => 'numeric']],
        ])->save();

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/documents/status')
            ->assertOk()
            ->assertJsonPath('data.0.status', 'processing')
            ->assertJsonMissingPath('data.0.profile_data')
            ->assertJsonMissingPath('data.0.detected_schemas');
    }


    public function test_internal_document_error_details_are_not_serialized_to_customer_apis(): void
    {
        $user = User::factory()->create();
        $document = $this->createDocument($user, 'failed-private-details.csv', 'failed');
        $document->forceFill([
            'error_message' => 'SQLSTATE[HY000] /var/www/app/Jobs/ProcessDatasetJob.php:123',
        ])->save();

        $report = Report::create([
            'user_id' => $user->id,
            'document_id' => $document->id,
            'title' => 'Partial failed report',
            'summary_data' => ['meta' => ['total_rows' => 1]],
        ]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/documents')
            ->assertOk()
            ->assertJsonMissingPath('data.0.error_message');

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/documents/status')
            ->assertOk()
            ->assertJsonMissingPath('data.0.error_message');

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/documents/{$document->id}")
            ->assertOk()
            ->assertJsonMissingPath('data.error_message');

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/reports')
            ->assertOk()
            ->assertJsonMissingPath('data.data.0.document.error_message');

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/reports/{$report->id}")
            ->assertOk()
            ->assertJsonMissingPath('data.document.error_message');
    }

    private function createDocument(User $user, string $fileName, string $status = 'completed'): Document
    {
        return Document::create([
            'user_id' => $user->id,
            'file_name' => $fileName,
            'file_path' => "documents/{$user->id}/{$fileName}",
            'status' => $status,
            'row_count' => 1,
        ]);
    }
}
