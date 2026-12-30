<?php

namespace Tests\Feature;

use App\Engines\SchemaDetectionEngine;
use App\Models\Document;
use App\Models\DocumentSheet;
use App\Models\Report;
use App\Models\User;
use App\Services\AnalysisService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AnalyticsEngineRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_schema_detection_handles_large_sheets_with_row_index_gaps(): void
    {
        $user = User::factory()->create();
        $document = Document::create([
            'user_id' => $user->id,
            'file_name' => 'large-schema-fixture.csv',
            'file_path' => 'documents/'.$user->id.'/large-schema-fixture.csv',
            'status' => 'processing',
            'row_count' => 1100,
        ]);
        $sheet = DocumentSheet::create([
            'document_id' => $document->id,
            'sheet_name' => 'Sheet1',
        ]);

        $now = now();
        $rows = [];
        for ($index = 1; $index <= 1100; $index++) {
            // Non-consecutive row indexes deliberately exercise the deterministic
            // fallback path after evenly spaced sample targets miss some rows.
            $rows[] = [
                'sheet_id' => $sheet->id,
                'row_index' => ($index * 2) - 1,
                'data' => json_encode(['amount' => $index], JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($rows, 180) as $chunk) {
            DB::table('sheet_data')->insert($chunk);
        }

        $schema = app(SchemaDetectionEngine::class)->detect($sheet->id, ['amount']);

        $this->assertSame('numeric', $schema['amount']);
    }

    public function test_report_maximum_is_correct_when_every_numeric_value_is_negative(): void
    {
        $user = User::factory()->create();
        $document = Document::create([
            'user_id' => $user->id,
            'file_name' => 'negative-values.csv',
            'file_path' => 'documents/'.$user->id.'/negative-values.csv',
            'status' => 'processing',
            'row_count' => 3,
        ]);
        $sheet = DocumentSheet::create([
            'document_id' => $document->id,
            'sheet_name' => 'Sheet1',
        ]);

        foreach ([-8, -3, -5] as $index => $amount) {
            $sheet->dataRows()->create([
                'row_index' => $index + 1,
                'data' => ['amount' => $amount],
            ]);
        }

        $report = app(AnalysisService::class)->generateReport(
            $document->load('sheets'),
            'Negative values regression'
        );

        $this->assertInstanceOf(Report::class, $report);
        $this->assertEquals(-8.0, $report->summary_data['aggregations']['amount']['min']);
        $this->assertEquals(-3.0, $report->summary_data['aggregations']['amount']['max']);
    }
}
