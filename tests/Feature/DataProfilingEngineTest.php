<?php

namespace Tests\Feature;

use App\Engines\DataProfilingEngine;
use App\Models\Document;
use App\Models\DocumentSheet;
use App\Models\SheetData;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DataProfilingEngineTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_keeps_numeric_statistics_and_trims_categories_with_bounded_top_values(): void
    {
        $user = User::factory()->create();
        $document = Document::create([
            'user_id' => $user->id,
            'file_name' => 'profiling-fixture.csv',
            'file_path' => 'documents/'.$user->id.'/profiling-fixture.csv',
            'status' => 'processing',
            'row_count' => 8,
        ]);
        $sheet = DocumentSheet::create([
            'document_id' => $document->id,
            'sheet_name' => 'Sheet1',
        ]);

        $rows = [
            ['segment' => ' Sales ', 'amount' => 12],
            ['segment' => 'Sales', 'amount' => 8],
            ['segment' => 'Support', 'amount' => 4],
            ['segment' => null, 'amount' => 6],
            ['segment' => false, 'amount' => 2],
            ['segment' => true, 'amount' => 10],
            ['segment' => ['nested' => 'array should be ignored'], 'amount' => 1],
            ['segment' => (object) ['nested' => 'object should be ignored'], 'amount' => 1],
        ];

        foreach ($rows as $index => $data) {
            SheetData::create([
                'sheet_id' => $sheet->id,
                'row_index' => $index + 1,
                'data' => $data,
            ]);
        }

        $profile = app(DataProfilingEngine::class)->profile($sheet->id, [
            'segment' => 'categorical',
            'amount' => 'numeric',
        ]);

        $this->assertSame(8, $profile['meta']['total_rows']);
        $this->assertSame(44.0, $profile['numeric_stats']['amount']['sum']);
        $this->assertSame(5.5, $profile['numeric_stats']['amount']['average']);
        $this->assertSame(3, $profile['categorical_stats']['segment']['distinct_count']);
        $this->assertSame('Sales', $profile['categorical_stats']['segment']['top_values'][0]['category']);
        $this->assertSame(2, $profile['categorical_stats']['segment']['top_values'][0]['frequency']);
        $this->assertSame(20.0, $profile['cross_aggregations']['segment']['amount']['Sales']);
    }
}
