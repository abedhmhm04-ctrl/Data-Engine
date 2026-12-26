<?php

namespace App\Services;

use App\Jobs\ProcessDatasetJob;
use App\Models\Document;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class DocumentService
{
    public function uploadAndProcess(UploadedFile $file, int $userId): Document
    {
        $path = $file->store('documents/' . $userId, 'filebase');

        if (! is_string($path) || $path === '') {
            throw new RuntimeException(
                'Failed to upload the document to Filebase.'
            );
        }

        try {
            $document = Document::create([
                'user_id' => $userId,
                'file_name' => $file->getClientOriginalName(),
                'file_path' => $path,
                'status' => 'pending',
            ]);
        } catch (Throwable $exception) {
            try {
                Storage::disk('filebase')->delete($path);
            } catch (Throwable $cleanupException) {
                report($cleanupException);
            }

            throw $exception;
        }

        ProcessDatasetJob::dispatch($document);

        return $document;
    }
}