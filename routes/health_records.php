<?php
// Included within the existing health.* route group in routes/health.php.
use Illuminate\Support\Facades\Route;
use App\Health\Http\Controllers\{HealthRecordController,HealthIndicatorController};

Route::get('/records',[HealthRecordController::class,'index'])->name('records.index');
Route::resource('indicators',HealthIndicatorController::class)->only(['index','create','store','edit','update']);
Route::prefix('customers/{customer}/records')->name('records.')->group(function(){
    Route::get('/',[HealthRecordController::class,'customerIndex'])->name('customer');
    Route::get('/create',[HealthRecordController::class,'create'])->name('create');
    Route::post('/',[HealthRecordController::class,'store'])->name('store');
    Route::get('/compare',[HealthRecordController::class,'compare'])->name('compare');
    Route::get('/{record}',[HealthRecordController::class,'show'])->whereNumber('record')->name('show');
    Route::get('/{record}/edit',[HealthRecordController::class,'edit'])->whereNumber('record')->name('edit');
    Route::put('/{record}',[HealthRecordController::class,'update'])->whereNumber('record')->name('update');
    Route::get('/{record}/items/create',[HealthRecordController::class,'createItem'])->whereNumber('record')->name('items.create');
    Route::post('/{record}/items',[HealthRecordController::class,'storeItem'])->whereNumber('record')->name('items.store');
    Route::get('/{record}/items/{item}/edit',[HealthRecordController::class,'editItem'])->whereNumber('record')->whereNumber('item')->name('items.edit');
    Route::put('/{record}/items/{item}',[HealthRecordController::class,'updateItem'])->whereNumber('record')->whereNumber('item')->name('items.update');
    Route::post('/{record}/attachments',[HealthRecordController::class,'upload'])->whereNumber('record')->name('attachments.store');
    Route::get('/{record}/attachments/{attachment}',[HealthRecordController::class,'download'])->whereNumber('record')->whereNumber('attachment')->name('attachments.download');
});
