<?php

namespace App\Engines;

use Illuminate\Support\Facades\DB;

class SchemaDetectionEngine
{
    // Keep IN-clause bindings below the common SQLite variable limit.
    private const SAMPLE_SIZE = 900;

    public function detect(int $sheetId, array $columns): array
    {
        $bounds = DB::table('sheet_data')
            ->where('sheet_id', $sheetId)
            ->selectRaw('MIN(row_index) AS min_row, MAX(row_index) AS max_row, COUNT(*) AS total_rows')
            ->first();

        if (! $bounds || (int) $bounds->total_rows === 0) {
            return array_fill_keys($columns, 'Unknown');
        }

        $totalRows = (int) $bounds->total_rows;
        $query = DB::table('sheet_data')->where('sheet_id', $sheetId);

        if ($totalRows <= self::SAMPLE_SIZE) {
            $sampleData = $query
                ->orderBy('row_index')
                ->limit(self::SAMPLE_SIZE)
                ->pluck('data');
        } else {
            // Select evenly spaced row indexes. This uses the existing
            // (sheet_id, row_index) index and avoids a full random sort.
            $minRow = (int) $bounds->min_row;
            $maxRow = (int) $bounds->max_row;
            $targets = [];
            $span = $maxRow - $minRow;

            for ($index = 0; $index < self::SAMPLE_SIZE; $index++) {
                $targets[] = (int) round($minRow + ($span * $index / (self::SAMPLE_SIZE - 1)));
            }

            $targets = array_values(array_unique($targets));
            $sampleData = (clone $query)
                ->whereIn('row_index', $targets)
                ->orderBy('row_index')
                ->pluck('data');

            // Empty source rows can create gaps in row_index. Fill any missing
            // sample slots from the beginning without an expensive random sort.
            $remaining = self::SAMPLE_SIZE - $sampleData->count();
            if ($remaining > 0) {
                $fallback = $query
                    ->whereNotIn('row_index', $targets)
                    ->orderBy('row_index')
                    ->limit($remaining)
                    ->pluck('data');
                $sampleData = $sampleData->concat($fallback)->values();
            }
        }

        $sampleData = $sampleData->map(
            fn ($row) => is_string($row) ? json_decode($row, true) : $row
        );

        $schema = [];
        foreach ($columns as $column) {
            $schema[$column] = $this->inferColumnType($sampleData, $column);
        }

        return $schema;
    }

    private function inferColumnType($sampleData, string $column): string
    {
        $types = ['numeric' => 0, 'date' => 0, 'boolean' => 0, 'email' => 0, 'categorical' => 0];
        $total = 0;

        foreach ($sampleData as $row) {
            if (! is_array($row)) {
                continue;
            }

            $value = $row[$column] ?? null;
            if ($value === null) {
                continue;
            }

            if (! is_scalar($value)) {
                $total++;
                continue;
            }

            $value = trim((string) $value);
            if ($value === '') {
                continue;
            }

            $total++;

            if ($this->isNumeric($value)) {
                $types['numeric']++;
            } elseif (strtotime($value) !== false) {
                $types['date']++;
            } elseif (in_array(strtolower($value), ['true', 'false', '1', '0', 'yes', 'no', 'نعم', 'لا'], true)) {
                $types['boolean']++;
            } elseif (filter_var($value, FILTER_VALIDATE_EMAIL)) {
                $types['email']++;
            } else {
                $types['categorical']++;
            }
        }

        if ($total === 0) {
            return 'Empty';
        }

        foreach ($types as $type => $count) {
            if (($count / $total) >= 0.90) {
                return $type;
            }
        }

        return 'mixed';
    }

    private function isNumeric($value): bool
    {
        return is_numeric(str_replace([',', ' '], '', $value));
    }
}
