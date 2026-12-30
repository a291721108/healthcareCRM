<?php
use App\Health\Http\Controllers\{HealthStatisticsController,CustomerImportController,OperationLogController};
use Illuminate\Support\Facades\Route;

Route::get('/reports',[HealthStatisticsController::class,'index'])->name('reports.index');
Route::get('/reports/export',[HealthStatisticsController::class,'export'])->name('reports.export');
Route::get('/data/import',[CustomerImportController::class,'index'])->name('imports.index');
Route::get('/data/import/template',[CustomerImportController::class,'template'])->name('imports.template');
Route::post('/data/import/preview',[CustomerImportController::class,'preview'])->name('imports.preview');
Route::get('/data/import/{token}',[CustomerImportController::class,'previewShow'])->whereUuid('token')->name('imports.preview.show');
Route::post('/data/import/{token}/commit',[CustomerImportController::class,'commit'])->whereUuid('token')->name('imports.commit');
Route::get('/data/customers/export',[CustomerImportController::class,'export'])->name('customers.export');
Route::get('/operation-logs',[OperationLogController::class,'index'])->name('logs.index');
