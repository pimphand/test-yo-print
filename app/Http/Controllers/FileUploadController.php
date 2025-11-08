<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessCsvFile;
use App\Models\FileUpload;
use App\Models\Product;
use App\Transformers\FileUploadTransformer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class FileUploadController extends Controller
{
    /**
     * Display the upload page
     */
    public function index()
    {
        return view('upload');
    }

    /**
     * Upload a CSV file
     */
    public function upload(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:csv,txt|max:51200', // 50MB max (36MB + buffer)
        ]);

        try {
            $file = $request->file('file');
            $originalFilename = $file->getClientOriginalName();
            $filename = Str::uuid() . '.' . $file->getClientOriginalExtension();
            $filePath = $file->storeAs('uploads', $filename, 'local');

            // Create file upload record
            $fileUpload = FileUpload::create([
                'filename' => $filename,
                'original_filename' => $originalFilename,
                'file_path' => $filePath,
                'status' => 'pending',
            ]);

            // Dispatch job to process the file
            ProcessCsvFile::dispatch($fileUpload);

            Log::channel('single')->info("File uploaded successfully", [
                'file_upload_id' => $fileUpload->id,
                'filename' => $originalFilename,
                'file_path' => $filePath,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'File uploaded successfully',
                'data' => FileUploadTransformer::transform($fileUpload),
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            Log::channel('single')->error("File upload validation failed", [
                'errors' => $e->errors(),
            ]);

            $message = 'Validation failed: ';
            if ($e->errors()) {
                $message .= implode(', ', array_map(function ($errors) {
                    return implode(', ', $errors);
                }, $e->errors()));
            }

            return response()->json([
                'success' => false,
                'message' => $message,
            ], 422);
        } catch (\Exception $e) {
            Log::channel('single')->error("File upload failed", [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            // Check for common PHP upload errors
            $errorMessage = $e->getMessage();
            if (
                strpos($errorMessage, 'upload_max_filesize') !== false ||
                strpos($errorMessage, 'post_max_size') !== false
            ) {
                $errorMessage = 'File too large. Maximum file size is 50MB. Please check PHP configuration (upload_max_filesize and post_max_size).';
            } elseif (strpos($errorMessage, 'memory') !== false) {
                $errorMessage = 'Insufficient memory. Please increase memory_limit in PHP configuration.';
            } elseif (
                strpos($errorMessage, 'timeout') !== false ||
                strpos($errorMessage, 'execution time') !== false
            ) {
                $errorMessage = 'Upload timeout. Please increase max_execution_time in PHP configuration.';
            }

            return response()->json([
                'success' => false,
                'message' => $errorMessage,
            ], 500);
        }
    }

    /**
     * Get list of file uploads
     */
    public function list(Request $request)
    {
        $sortBy = $request->get('sort_by', 'created_at');
        $sortOrder = $request->get('sort_order', 'desc');

        $validSortColumns = ['created_at', 'filename', 'status'];
        $sortBy = in_array($sortBy, $validSortColumns) ? $sortBy : 'created_at';
        $sortOrder = in_array($sortOrder, ['asc', 'desc']) ? $sortOrder : 'desc';

        $fileUploads = FileUpload::orderBy($sortBy, $sortOrder)->get();

        return response()->json([
            'success' => true,
            'data' => FileUploadTransformer::collection($fileUploads),
        ]);
    }

    /**
     * Get single file upload status
     */
    public function show($id)
    {
        $fileUpload = FileUpload::findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => FileUploadTransformer::transform($fileUpload),
        ]);
    }

    /**
     * total products
     */
    public function totalProducts()
    {
        $totalProducts = Product::count();
        return response()->json([
            'success' => true,
            'data' => $totalProducts,
        ]);
    }
}
