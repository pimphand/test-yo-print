<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FileUpload extends Model
{
    protected $fillable = [
        'filename',
        'original_filename',
        'file_path',
        'status',
        'error_message',
        'total_rows',
        'processed_rows',
    ];

    protected $casts = [
        'total_rows' => 'integer',
        'processed_rows' => 'integer',
    ];

    /**
     * Get the products for the file upload.
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
