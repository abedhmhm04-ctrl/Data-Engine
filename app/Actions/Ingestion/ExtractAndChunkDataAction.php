<?php

namespace App\Actions\Ingestion;

use App\Models\Document;
use App\Models\DocumentSheet;
use App\Models\SheetData;
use Closure;
use Exception;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Reader\CSV\Reader as CSVReader;
use OpenSpout\Reader\XLSX\Reader as XLSXReader;
use RuntimeException;
use Throwable;

class ExtractAndChunkDataAction
{
    public function handle(Document $document, Closure $next)
    {
        // Get the extension from the original uploaded filename.
        $extension = strtolower(
            pathinfo($document->file_name, PATHINFO_EXTENSION)
        );

        if ($extension === 'csv') {
            $reader = new CSVReader;
        } elseif (in_array($extension, ['xlsx', 'xls'], true)) {
            $reader = new XLSXReader;
        } else {
            throw new Exception(
                'صيغة الملف غير مدعومة للقراءة: '.$extension
            );
        }

        // Download a temporary processing copy from Filebase.
        $filePath = $this->downloadToTemporaryFile(
            $document,
            $extension
        );

        $readerOpened = false;
        $totalRowCount = 0;
        $sheetNumber = 0;

        try {
            $reader->open($filePath);
            $readerOpened = true;

            foreach ($reader->getSheetIterator() as $sheet) {
                $sheetNumber++;

                $sheetName = trim((string) $sheet->getName());

                $dbSheet = DocumentSheet::create([
                    'document_id' => $document->id,
                    'sheet_name' => $sheetName !== ''
                        ? $sheetName
                        : 'Sheet '.$sheetNumber,
                ]);

                $headers = [];
                $batchData = [];
                $rowIndex = 1;

                foreach ($sheet->getRowIterator() as $row) {
                    $cells = $row->toArray();

                    if ($rowIndex === 1) {
                        $headers = $this->sanitizeHeaders($cells);
                        $rowIndex++;

                        continue;
                    }

                    if (empty(array_filter($cells))) {
                        $rowIndex++;

                        continue;
                    }

                    $rowData = [];

                   foreach ($headers as $index => $header) {
    $value = $cells[$index] ?? null;

    // Convert Excel date cells to a consistent text format.
    if ($value instanceof \DateTimeInterface) {
        $value = $value->format('Y-m-d H:i:s');
    }

    // Convert Excel duration cells to an ISO-style text value.
    elseif ($value instanceof \DateInterval) {
        $value = $value->format('%rPT%hH%iM%sS');
    }

    $rowData[$header] = $value;
}

                    $batchData[] = [
                        'sheet_id' => $dbSheet->id,
                        'row_index' => $rowIndex,
                        'data' => json_encode(
                            $rowData,
                            JSON_UNESCAPED_UNICODE
                        ),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];

                    $totalRowCount++;

                    if (count($batchData) >= 500) {
                        SheetData::insert($batchData);
                        $batchData = [];
                    }

                    $rowIndex++;
                }

                if (! empty($batchData)) {
                    SheetData::insert($batchData);
                }
            }
        } finally {
            // Close the reader before removing its temporary file.
            if ($readerOpened) {
                try {
                    $reader->close();
                } catch (Throwable $exception) {
                    report($exception);
                }
            }

            // Remove the temporary copy after processing.
            if (is_file($filePath) && ! @unlink($filePath)) {
                report(new RuntimeException(
                    'Failed to remove temporary dataset file.'
                ));
            }
        }

        $document->update([
            'row_count' => $totalRowCount,
        ]);

        return $next($document);
    }

    /**
     * Download a private Filebase object into a temporary local file.
     */
    private function downloadToTemporaryFile(
        Document $document,
        string $extension
    ): string {
        $temporaryBasePath = tempnam(
            sys_get_temp_dir(),
            'data-engine-'
        );

        if ($temporaryBasePath === false) {
            throw new RuntimeException(
                'Unable to create a temporary file.'
            );
        }

        // OpenSpout receives a path with the original file extension.
        $localFilePath = $temporaryBasePath.'.'.$extension;

        if (! rename($temporaryBasePath, $localFilePath)) {
            @unlink($temporaryBasePath);

            throw new RuntimeException(
                'Unable to prepare the temporary dataset file.'
            );
        }

        $remoteStream = null;
        $localStream = null;

        try {
            $remoteStream = Storage::disk('filebase')->readStream(
                $document->file_path
            );

            if (! is_resource($remoteStream)) {
                throw new RuntimeException(
                    'Unable to read the document from Filebase.'
                );
            }

            $localStream = fopen($localFilePath, 'wb');

            if (! is_resource($localStream)) {
                throw new RuntimeException(
                    'Unable to open the temporary dataset file.'
                );
            }

            $copiedBytes = stream_copy_to_stream(
                $remoteStream,
                $localStream
            );

            if ($copiedBytes === false) {
                throw new RuntimeException(
                    'Failed to download the document from Filebase.'
                );
            }

            if (! fflush($localStream)) {
                throw new RuntimeException(
                    'Failed to flush the temporary dataset file.'
                );
            }
        } catch (Throwable $exception) {
            @unlink($localFilePath);

            throw $exception;
        } finally {
            if (is_resource($remoteStream)) {
                fclose($remoteStream);
            }

            if (is_resource($localStream)) {
                fclose($localStream);
            }
        }

        return $localFilePath;
    }

   private function sanitizeHeaders(array $cells): array
{
    $headers = [];

    foreach ($cells as $index => $cell) {
        if ($cell instanceof \DateTimeInterface) {
            $cleanHeader = $cell->format('Y-m-d H:i:s');
        } elseif ($cell instanceof \DateInterval) {
            $cleanHeader = $cell->format('%rPT%hH%iM%sS');
        } elseif (is_scalar($cell)) {
            $cleanHeader = trim((string) $cell);
        } else {
            $cleanHeader = '';
        }

        if ($cleanHeader === '') {
            $cleanHeader = 'column_'.($index + 1);
        }

        $originalHeader = $cleanHeader;
        $counter = 1;

        while (in_array($cleanHeader, $headers, true)) {
            $cleanHeader = $originalHeader.'_'.$counter;
            $counter++;
        }

        $headers[] = $cleanHeader;
    }

    return $headers;
}
}
