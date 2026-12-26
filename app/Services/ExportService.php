<?php

namespace App\Services;

use App\Models\DocumentSheet;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use OpenSpout\Writer\XLSX\Writer;
use OpenSpout\Common\Entity\Row;
use RuntimeException;
use Throwable;

class ExportService
{
    public function exportSheet(int $sheetId): string
    {
        $sheet = DocumentSheet::findOrFail($sheetId);

        $firstRow = $sheet->dataRows()
            ->orderBy('row_index', 'asc')
            ->first();

        if (! $firstRow) {
            throw new RuntimeException('لا توجد بيانات لتصديرها.');
        }

        $dataArray = is_string($firstRow->data)
            ? json_decode($firstRow->data, true)
            : $firstRow->data;

        $headers = array_keys($dataArray);

        // Create a temporary XLSX file on the server.
        $temporaryBasePath = tempnam(
            sys_get_temp_dir(),
            'data-engine-export-'
        );

        if ($temporaryBasePath === false) {
            throw new RuntimeException(
                'Unable to create a temporary export file.'
            );
        }

        $temporaryFilePath = $temporaryBasePath.'.xlsx';

        if (! rename($temporaryBasePath, $temporaryFilePath)) {
            @unlink($temporaryBasePath);

            throw new RuntimeException(
                'Unable to prepare the temporary export file.'
            );
        }

        // Use a unique object key to avoid filename collisions.
        $fileName = 'exports/sheet_'.$sheet->id.'_'.Str::uuid().'.xlsx';

        $writer = new Writer();
        $writerOpened = false;

        try {
            $writer->openToFile($temporaryFilePath);
            $writerOpened = true;

            // Write the header row.
            $writer->addRow(Row::fromValues($headers));

            // Write dataset rows in chunks.
            $sheet->dataRows()
                ->orderBy('row_index', 'asc')
                ->chunkById(1000, function ($rows) use ($writer, $headers) {
                    foreach ($rows as $dbRow) {
                        $rowData = is_string($dbRow->data)
                            ? json_decode($dbRow->data, true)
                            : $dbRow->data;

                        $rowValues = [];

                        foreach ($headers as $header) {
                            $rowValues[] = $rowData[$header] ?? '';
                        }

                        $writer->addRow(
                            Row::fromValues($rowValues)
                        );
                    }
                });

            $writer->close();
            $writerOpened = false;

            // Stream the generated file to Filebase.
            $stream = fopen($temporaryFilePath, 'rb');

            if (! is_resource($stream)) {
                throw new RuntimeException(
                    'Unable to read the generated export file.'
                );
            }

            try {
                Storage::disk('filebase')->writeStream(
                    $fileName,
                    $stream,
                    [
                         'visibility' => 'private',
    'mimetype' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    ]
                );
            } finally {
                fclose($stream);
            }

            if (! Storage::disk('filebase')->exists($fileName)) {
                throw new RuntimeException(
                    'The exported file could not be verified in Filebase.'
                );
            }

            return $fileName;

        } catch (Throwable $exception) {
            if ($writerOpened) {
                try {
                    $writer->close();
                } catch (Throwable $closeException) {
                    report($closeException);
                }
            }

            // Remove a partially uploaded object if an error occurs.
            try {
                Storage::disk('filebase')->delete($fileName);
            } catch (Throwable $cleanupException) {
                report($cleanupException);
            }

            throw $exception;

        } finally {
            // Always remove the temporary local file.
            if (
                is_file($temporaryFilePath)
                && ! @unlink($temporaryFilePath)
            ) {
                report(new RuntimeException(
                    'Failed to remove temporary export file.'
                ));
            }
        }
    }
}