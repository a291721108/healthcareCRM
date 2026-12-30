<?php
use App\Health\Http\Controllers\{ServiceRecordController,FollowupController,FollowupRuleController};
use Illuminate\Support\Facades\Route;
Route::get('/executions',[ServiceRecordController::class,'index'])->name('executions.index');
Route::prefix('customers/{customer}/projects/{project}/plans/{plan}/execution')->name('executions.')->group(function(){
    Route::get('/',[ServiceRecordController::class,'show'])->name('show');
    Route::put('/outbound',[ServiceRecordController::class,'outbound'])->name('outbound');
    Route::put('/complete',[ServiceRecordController::class,'complete'])->name('complete');
});
Route::get('/followups',[FollowupController::class,'index'])->name('followups.index');
Route::post('/followups/sync',[FollowupController::class,'sync'])->name('followups.sync');
Route::resource('rules',FollowupRuleController::class)->only(['index','create','store','edit','update']);
Route::get('/rules/{rule}/preview',[FollowupRuleController::class,'preview'])->whereNumber('rule')->name('rules.preview');
Route::post('/rules/{rule}/rebuild',[FollowupRuleController::class,'rebuild'])->whereNumber('rule')->name('rules.rebuild');
Route::prefix('customers/{customer}/followups')->name('followups.')->group(function(){
    Route::get('/',[FollowupController::class,'customerIndex'])->name('customer');
    Route::get('/create',[FollowupController::class,'create'])->name('create');
    Route::post('/',[FollowupController::class,'store'])->name('store');
    Route::post('/resume',[FollowupController::class,'resume'])->name('resume');
    Route::get('/{task}',[FollowupController::class,'show'])->whereNumber('task')->name('show');
    Route::get('/{task}/edit',[FollowupController::class,'edit'])->whereNumber('task')->name('edit');
    Route::put('/{task}',[FollowupController::class,'update'])->whereNumber('task')->name('update');
    Route::post('/{task}/log',[FollowupController::class,'log'])->whereNumber('task')->name('log');
    Route::put('/{task}/cancel',[FollowupController::class,'cancel'])->whereNumber('task')->name('cancel');
});
