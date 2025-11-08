<?php

namespace App\Transformers;

use App\Models\FileUpload;
use Carbon\Carbon;

class FileUploadTransformer
{
    /**
     * Transform a single file upload instance
     */
    public static function transform(FileUpload $fileUpload): array
    {
        return [
            'id' => $fileUpload->id,
            'filename' => $fileUpload->original_filename,
            'status' => $fileUpload->status,
            'time' => self::formatTime($fileUpload->created_at),
            'time_ago' => $fileUpload->created_at->diffForHumans(),
            'total_rows' => $fileUpload->total_rows,
            'processed_rows' => $fileUpload->processed_rows,
            'error_message' => $fileUpload->error_message,
            'created_at' => $fileUpload->created_at->toISOString(),
            'updated_at' => $fileUpload->updated_at->toISOString(),
        ];
    }

    /**
     * Transform a collection of file uploads
     */
    public static function collection($fileUploads): array
    {
        return array_map(function ($fileUpload) {
            return self::transform($fileUpload);
        }, $fileUploads->all());
    }

    /**
     * Format time in a readable format
     */
    private static function formatTime(Carbon $date): string
    {
        return $date->format('m-d-Y g:ia');
    }
}

