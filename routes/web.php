<?php

use App\Http\Controllers\FileUploadController;
use Illuminate\Support\Facades\Route;

Route::get('/', [FileUploadController::class, 'index'])->name('upload.index');
Route::post('/api/upload', [FileUploadController::class, 'upload'])->name('upload.store');
Route::get('/api/uploads', [FileUploadController::class, 'list'])->name('upload.list');
Route::get('/api/uploads/{id}', [FileUploadController::class, 'show'])->name('upload.show');
Route::get('/api/total-products', [FileUploadController::class, 'totalProducts'])->name('upload.totalProducts');
Route::get('/php-info', function () {
    phpinfo();
});
