<?php

namespace App\Jobs;

use App\Models\FileUpload;
use App\Models\Product;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class ProcessCsvFile implements ShouldQueue
{
    use Queueable;

    /**
     * The number of times the job may be attempted.
     */
    public $tries = 3;

    /**
     * The number of seconds the job can run before timing out.
     */
    public $timeout = 3600; // 1 hour timeout for large CSV files

    /**
     * Create a new job instance.
     */
    public function __construct(
        public FileUpload $fileUpload
    ) {
        //
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        try {
            // Update status to processing
            $this->fileUpload->update(['status' => 'processing']);

            Log::channel('single')->info("Processing CSV file: {$this->fileUpload->filename}", [
                'file_upload_id' => $this->fileUpload->id,
                'filename' => $this->fileUpload->filename,
            ]);

            // Read the CSV file
            $filePath = Storage::path($this->fileUpload->file_path);

            if (!file_exists($filePath)) {
                throw new \Exception("File not found: {$filePath}");
            }

            $file = fopen($filePath, 'r');
            if ($file === false) {
                throw new \Exception("Could not open file: {$filePath}");
            }

            $totalRows = 0;
            $processedRows = 0;
            $skippedRows = 0;
            $duplicateRows = 0;
            $emptyRowsCount = 0;

            // Track unique keys within this file to detect duplicates
            $uniqueKeysInFile = [];
            $duplicateRowsList = [];

            // Helper function to check if a row is empty (all columns are empty/null)
            $isEmptyRow = function ($row) {
                if ($row === false || !is_array($row) || count($row) === 0) {
                    return true;
                }
                // Check if all columns are empty (after trimming)
                foreach ($row as $column) {
                    if (trim((string)$column) !== '') {
                        return false;
                    }
                }
                return true;
            };

            // Read header first
            $header = fgetcsv($file, 0, ',', '"', '\\');
            if ($header === false || $isEmptyRow($header)) {
                throw new \Exception("CSV file is empty or invalid");
            }

            // Map CSV header columns to database field names
            $columnMapping = $this->mapCsvColumns($header);

            if (empty($columnMapping)) {
                throw new \Exception("No valid columns found in CSV header. Please check CSV format.");
            }

            // Validate that UNIQUE_KEY column exists
            $uniqueKeyIndex = null;
            foreach ($columnMapping as $index => $fieldName) {
                if ($fieldName === 'unique_key') {
                    $uniqueKeyIndex = $index;
                    break;
                }
            }

            if ($uniqueKeyIndex === null) {
                throw new \Exception("UNIQUE_KEY column not found in CSV file. This column is required.");
            }

            // Count total rows by checking unique_key column value (more accurate)
            // Use a fresh file handle to avoid any read position issues
            fclose($file);
            $file = fopen($filePath, 'r');
            if ($file === false) {
                throw new \Exception("Could not open file: {$filePath}");
            }

            // Skip header
            $header = fgetcsv($file, 0, ',', '"', '\\');
            if ($header === false || $isEmptyRow($header)) {
                throw new \Exception("CSV file is empty or invalid");
            }

            $uniqueKeysFound = [];
            $rawRowCount = 0;
            $rowsWithoutUniqueKey = 0;

            // Count rows with valid unique_key
            while (($row = fgetcsv($file, 0, ',', '"', '\\')) !== false) {
                $rawRowCount++;

                // Skip completely empty rows
                if ($isEmptyRow($row)) {
                    $emptyRowsCount++;
                    continue;
                }

                // Check if row has valid unique_key column
                if (isset($row[$uniqueKeyIndex])) {
                    $uniqueKey = trim((string)$row[$uniqueKeyIndex]);
                    // Only count if unique_key is not empty (this is a valid data row)
                    if (!empty($uniqueKey)) {
                        $totalRows++; // Count all rows with valid unique_key
                        // Track unique keys separately for duplicate detection
                        if (!isset($uniqueKeysFound[$uniqueKey])) {
                            $uniqueKeysFound[$uniqueKey] = 0;
                        }
                        $uniqueKeysFound[$uniqueKey]++;
                    } else {
                        $rowsWithoutUniqueKey++;
                    }
                } else {
                    $rowsWithoutUniqueKey++;
                }

                // Log progress every 5000 rows for debugging
                if ($rawRowCount % 5000 === 0) {
                    Log::channel('single')->debug("Row counting progress", [
                        'file_upload_id' => $this->fileUpload->id,
                        'raw_row_count' => $rawRowCount,
                        'total_rows_counted' => $totalRows,
                        'empty_rows' => $emptyRowsCount,
                        'rows_without_unique_key' => $rowsWithoutUniqueKey,
                    ]);
                }
            }

            // Close and reopen file for actual processing
            fclose($file);
            $file = fopen($filePath, 'r');
            if ($file === false) {
                throw new \Exception("Could not open file: {$filePath}");
            }

            // Skip header for processing and validate column mapping is still valid
            $header = fgetcsv($file, 0, ',', '"', '\\');
            if ($header === false || $isEmptyRow($header)) {
                throw new \Exception("CSV file is empty or invalid");
            }

            // Verify column mapping is still valid (should be the same)
            $verifyColumnMapping = $this->mapCsvColumns($header);
            if (empty($verifyColumnMapping) || !isset($verifyColumnMapping[$uniqueKeyIndex]) || $verifyColumnMapping[$uniqueKeyIndex] !== 'unique_key') {
                throw new \Exception("Column mapping validation failed. File may have changed.");
            }

            // Log row counting information
            $uniqueKeysCount = count($uniqueKeysFound);
            $duplicateKeysCount = 0;
            foreach ($uniqueKeysFound as $count) {
                if ($count > 1) {
                    $duplicateKeysCount += ($count - 1);
                }
            }

            Log::channel('single')->info("CSV file row counting completed", [
                'file_upload_id' => $this->fileUpload->id,
                'filename' => $this->fileUpload->filename,
                'total_rows' => $totalRows,
                'raw_row_count' => $rawRowCount,
                'empty_rows_skipped' => $emptyRowsCount,
                'rows_without_unique_key' => $rowsWithoutUniqueKey,
                'unique_keys_count' => $uniqueKeysCount,
                'duplicate_keys_in_file' => $duplicateKeysCount,
                'unique_key_index' => $uniqueKeyIndex,
            ]);

            $this->fileUpload->update([
                'total_rows' => $totalRows,
            ]);

            // Process each row
            $fileSize = filesize($filePath);
            $updateInterval = max(1, (int)($totalRows / 100)); // Update progress every 1% or at least every row
            $currentRowNumber = 0;

            while (($row = fgetcsv($file, 0, ',', '"', '\\')) !== false) {
                $currentRowNumber++;

                // Skip empty rows during processing
                if ($isEmptyRow($row)) {
                    continue;
                }

                try {
                    // Map CSV row data to product array
                    $productData = $this->mapRowToProductData($row, $columnMapping);

                    // Clean UTF-8 characters (clean all non-UTF-8 characters as per requirements)
                    $productData = $this->cleanUtf8Characters($productData);

                    // Get unique_key from row data
                    $uniqueKey = isset($productData['unique_key']) ? trim((string) $productData['unique_key']) : null;

                    // Validate that unique_key exists (required for UPSERT and idempotency)
                    if (empty($uniqueKey)) {
                        $skippedRows++;
                        Log::channel('single')->warning("Skipped row: unique_key is required for UPSERT", [
                            'file_upload_id' => $this->fileUpload->id,
                            'row_number' => $currentRowNumber,
                            'total_rows' => $totalRows,
                        ]);
                        continue;
                    }

                    // Validate required fields format
                    if (!is_string($uniqueKey) || strlen($uniqueKey) === 0) {
                        $skippedRows++;
                        Log::channel('single')->warning("Skipped row: unique_key must be a non-empty string", [
                            'file_upload_id' => $this->fileUpload->id,
                            'row_number' => $currentRowNumber,
                            'total_rows' => $totalRows,
                        ]);
                        continue;
                    }

                    // Check for duplicate unique_key within the same file
                    if (isset($uniqueKeysInFile[$uniqueKey])) {
                        $duplicateRows++;
                        $duplicateRowsList[] = [
                            'row_number' => $currentRowNumber,
                            'unique_key' => $uniqueKey,
                            'first_seen_at_row' => $uniqueKeysInFile[$uniqueKey],
                        ];
                        Log::channel('single')->warning("Duplicate row detected in CSV file", [
                            'file_upload_id' => $this->fileUpload->id,
                            'row_number' => $currentRowNumber,
                            'unique_key' => $uniqueKey,
                            'first_seen_at_row' => $uniqueKeysInFile[$uniqueKey],
                        ]);
                        // Continue to process (will update the existing record in database)
                        // But we track it as duplicate for reporting
                    } else {
                        // Track this unique_key as seen
                        $uniqueKeysInFile[$uniqueKey] = $currentRowNumber;
                    }

                    // Add file_upload_id for tracking
                    $productData['file_upload_id'] = $this->fileUpload->id;

                    // UPSERT: Update existing record or create new one based on unique_key
                    // This ensures idempotency - same file can be uploaded multiple times without duplicates
                    // Note: If duplicate in file, the last occurrence will be saved

                    // Use Eloquent updateOrCreate for better timestamp handling and validation
                    Product::updateOrCreate(
                        ['unique_key' => $uniqueKey],
                        $productData
                    );

                    $processedRows++;
                } catch (\Exception $e) {
                    $skippedRows++;
                    Log::channel('single')->error("Failed to process row: " . $e->getMessage(), [
                        'file_upload_id' => $this->fileUpload->id,
                        'row_number' => $currentRowNumber,
                        'total_rows' => $totalRows,
                        'error' => $e->getMessage(),
                        'trace' => $e->getTraceAsString(),
                    ]);
                    // Continue processing other rows
                    continue;
                }

                // Update progress periodically (more frequent updates for better visibility)
                $currentProgress = $processedRows + $skippedRows;
                if ($currentProgress % $updateInterval === 0 || $currentProgress === $totalRows) {
                    try {
                        $this->fileUpload->update([
                            'processed_rows' => $currentProgress,
                        ]);
                    } catch (\Exception $e) {
                        // Log but don't fail the job if progress update fails
                        Log::channel('single')->warning("Failed to update progress: " . $e->getMessage(), [
                            'file_upload_id' => $this->fileUpload->id,
                            'progress' => $currentProgress,
                        ]);
                    }
                }

                // Small optimization: release memory periodically for large files
                if ($currentProgress % 1000 === 0) {
                    gc_collect_cycles();
                }
            }

            fclose($file);

            // Update final status
            $this->fileUpload->update([
                'status' => 'completed',
                'processed_rows' => $processedRows + $skippedRows,
            ]);

            Log::channel('single')->info("CSV file processing completed", [
                'file_upload_id' => $this->fileUpload->id,
                'filename' => $this->fileUpload->filename,
                'total_rows' => $totalRows,
                'processed_rows' => $processedRows,
                'skipped_rows' => $skippedRows,
                'duplicate_rows_in_file' => $duplicateRows,
                'unique_keys_count' => count($uniqueKeysInFile),
                'empty_rows_skipped' => $emptyRowsCount,
                'current_row_number' => $currentRowNumber,
            ]);

            // Log duplicate rows summary if any
            if ($duplicateRows > 0) {
                Log::channel('single')->warning("Duplicate rows found in CSV file", [
                    'file_upload_id' => $this->fileUpload->id,
                    'filename' => $this->fileUpload->filename,
                    'duplicate_count' => $duplicateRows,
                    'duplicates' => array_slice($duplicateRowsList, 0, 10), // Log first 10 duplicates
                ]);
            }
        } catch (\Exception $e) {
            // Close file if still open
            if (isset($file) && is_resource($file)) {
                @fclose($file);
            }

            // Update status to failed
            try {
                $this->fileUpload->update([
                    'status' => 'failed',
                    'error_message' => substr($e->getMessage(), 0, 500), // Limit error message length
                ]);
            } catch (\Exception $updateException) {
                // Log if update fails but don't throw
                Log::channel('single')->error("Failed to update file upload status", [
                    'file_upload_id' => $this->fileUpload->id,
                    'error' => $updateException->getMessage(),
                ]);
            }

            Log::channel('single')->error("CSV file processing failed", [
                'file_upload_id' => $this->fileUpload->id,
                'filename' => $this->fileUpload->filename,
                'error' => $e->getMessage(),
                'error_class' => get_class($e),
                'error_code' => $e->getCode(),
                'trace' => $e->getTraceAsString(),
            ]);

            // Re-throw to mark job as failed in queue
            throw $e;
        }
    }

    /**
     * Map CSV column headers to database field names
     * Based on CSV Upload / Parsing Requirements:
     * - UNIQUE_KEY (required)
     * - PRODUCT_TITLE
     * - PRODUCT_DESCRIPTION
     * - STYLE#
     * - SANMAR_MAINFRAME_COLOR
     * - SIZE
     * - COLOR_NAME
     * - PIECE_PRICE
     */
    private function mapCsvColumns(array $headers): array
    {
        $mapping = [];

        // Required fields based on CSV requirements
        $requiredColumns = [
            'UNIQUE_KEY' => 'unique_key',
            'PRODUCT_TITLE' => 'product_title',
            'PRODUCT_DESCRIPTION' => 'product_description',
            'STYLE#' => 'style_number',
            'SANMAR_MAINFRAME_COLOR' => 'sanmar_mainframe_color',
            'SIZE' => 'size',
            'COLOR_NAME' => 'color_name',
            'PIECE_PRICE' => 'piece_price',
        ];

        // Optional additional fields (for backward compatibility)
        $optionalColumns = [
            'STYLE' => 'style_number',
            'AVAILABLE_SIZES' => 'available_sizes',
            'BRAND_LOGO_IMAGE' => 'brand_logo_image',
            'THUMBNAIL_IMAGE' => 'thumbnail_image',
            'COLOR_SWATCH_IMAGE' => 'color_swatch_image',
            'PRODUCT_IMAGE' => 'product_image',
            'SPEC_SHEET' => 'spec_sheet',
            'PRICE_TEXT' => 'price_text',
            'SUGGESTED_PRICE' => 'suggested_price',
            'CATEGORY_NAME' => 'category_name',
            'SUBCATEGORY_NAME' => 'subcategory_name',
            'COLOR_SQUARE_IMAGE' => 'color_square_image',
            'COLOR_PRODUCT_IMAGE' => 'color_product_image',
            'COLOR_PRODUCT_IMAGE_THUMBNAIL' => 'color_product_image_thumbnail',
            'QTY' => 'qty',
            'PIECE_WEIGHT' => 'piece_weight',
            'DOZENS_PRICE' => 'dozens_price',
            'CASE_PRICE' => 'case_price',
            'PRICE_GROUP' => 'price_group',
            'CASE_SIZE' => 'case_size',
            'INVENTORY_KEY' => 'inventory_key',
            'SIZE_INDEX' => 'size_index',
            'MILL' => 'mill',
            'PRODUCT_STATUS' => 'product_status',
            'COMPANION_STYLES' => 'companion_styles',
            'MSRP' => 'msrp',
            'MAP_PRICING' => 'map_pricing',
            'FRONT_MODEL_IMAGE_URL' => 'front_model_image_url',
            'BACK_MODEL_IMAGE' => 'back_model_image',
            'FRONT_FLAT_IMAGE' => 'front_flat_image',
            'BACK_FLAT_IMAGE' => 'back_flat_image',
            'PRODUCT_MEASUREMENTS' => 'product_measurements',
            'PMS_COLOR' => 'pms_color',
            'GTIN' => 'gtin',
        ];

        // Merge required and optional columns
        $columnMap = array_merge($requiredColumns, $optionalColumns);

        // Build mapping array with column index
        foreach ($headers as $index => $header) {
            $header = trim($header);
            // Normalize header: remove extra spaces, convert to uppercase for comparison
            $normalizedHeader = strtoupper(trim($header));

            // Check exact match first
            if (isset($columnMap[$header])) {
                $mapping[$index] = $columnMap[$header];
            }
            // Check normalized match for case-insensitive comparison
            elseif (isset($columnMap[$normalizedHeader])) {
                $mapping[$index] = $columnMap[$normalizedHeader];
            }
        }

        return $mapping;
    }

    /**
     * Map CSV row data to product data array
     * Format produk sesuai dengan CSV Upload / Parsing Requirements
     */
    private function mapRowToProductData(array $row, array $columnMapping): array
    {
        $productData = [];

        // Define field types for proper formatting
        $decimalFields = ['suggested_price', 'piece_price', 'dozens_price', 'case_price', 'msrp', 'piece_weight'];
        $integerFields = ['qty', 'size_index'];
        $textFields = ['product_description', 'companion_styles', 'product_measurements'];
        $stringFields = [
            'unique_key',
            'product_title',
            'style_number',
            'available_sizes',
            'brand_logo_image',
            'thumbnail_image',
            'color_swatch_image',
            'product_image',
            'spec_sheet',
            'price_text',
            'category_name',
            'subcategory_name',
            'color_name',
            'color_square_image',
            'color_product_image',
            'color_product_image_thumbnail',
            'size',
            'price_group',
            'case_size',
            'inventory_key',
            'sanmar_mainframe_color',
            'mill',
            'product_status',
            'map_pricing',
            'front_model_image_url',
            'back_model_image',
            'front_flat_image',
            'back_flat_image',
            'pms_color',
            'gtin'
        ];

        foreach ($columnMapping as $columnIndex => $fieldName) {
            $value = isset($row[$columnIndex]) ? $row[$columnIndex] : null;

            // Convert to string and trim
            if ($value !== null) {
                $value = trim((string) $value);
            }

            // Convert empty strings to null
            if ($value === '') {
                $value = null;
            }

            // Format decimal fields (PIECE_PRICE, etc.)
            if (in_array($fieldName, $decimalFields)) {
                if ($value !== null && $value !== '') {
                    // Remove currency symbols, commas, and whitespace
                    $value = preg_replace('/[^\d.-]/', '', $value);
                    $value = str_replace(',', '', $value);
                    $value = (float) $value;
                    // Round to 2 decimal places
                    $value = round($value, 2);
                } else {
                    $value = null;
                }
            }

            // Format integer fields
            if (in_array($fieldName, $integerFields)) {
                if ($value !== null && $value !== '') {
                    $value = (int) preg_replace('/[^\d]/', '', $value);
                } else {
                    $value = null;
                }
            }

            // Format string fields - ensure proper encoding and trimming
            if (in_array($fieldName, $stringFields) && $value !== null) {
                // Limit string length based on database constraints
                $maxLength = 255;
                if (in_array($fieldName, ['unique_key', 'product_title'])) {
                    $maxLength = 255;
                }
                if (mb_strlen($value) > $maxLength) {
                    $value = mb_substr($value, 0, $maxLength);
                }
            }

            // Format text fields - allow longer content
            if (in_array($fieldName, $textFields) && $value !== null) {
                // Text fields can be longer, but we still clean them
                // Max length handled by database TEXT type
            }

            $productData[$fieldName] = $value;
        }

        return $productData;
    }

    /**
     * Clean non-UTF-8 characters from product data
     *
     * @param array $data
     * @return array
     */
    private function cleanUtf8Characters(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($value) && $value !== null && $value !== '') {
                // Check if the string is valid UTF-8
                if (!mb_check_encoding($value, 'UTF-8')) {
                    // Try to detect and convert from common encodings
                    $detected = mb_detect_encoding($value, ['UTF-8', 'ISO-8859-1', 'Windows-1252', 'ASCII'], true);
                    if ($detected && $detected !== 'UTF-8') {
                        $value = @mb_convert_encoding($value, 'UTF-8', $detected);
                    } else {
                        // If detection fails, try to clean invalid bytes
                        $value = @iconv('UTF-8', 'UTF-8//IGNORE', $value);
                        if ($value === false) {
                            // Fallback: remove invalid bytes
                            $value = preg_replace('/[\x00-\x1F\x7F-\x9F]/u', '', $value);
                        }
                    }
                }

                // Remove control characters (0x00-0x1F) except newlines (0x0A), tabs (0x09), and carriage returns (0x0D)
                $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value);

                // Remove extended ASCII control characters (0x80-0x9F)
                $value = preg_replace('/[\x80-\x9F]/u', '', $value);

                // Normalize multiple whitespace characters to single space (but preserve intentional spacing)
                $value = preg_replace('/[ \t]+/u', ' ', $value);

                // Trim after cleaning
                $value = trim($value);

                // Convert empty strings back to null
                if ($value === '') {
                    $value = null;
                }

                $data[$key] = $value;
            }
        }

        return $data;
    }
}
