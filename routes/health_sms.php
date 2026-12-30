<?php
use App\Health\Http\Controllers\SmsController;
use Illuminate\Support\Facades\Route;
Route::prefix('sms')->name('sms.')->group(function(){
    Route::get('/',[SmsController::class,'index'])->name('index');
    Route::get('/settings',[SmsController::class,'settings'])->name('settings');
    Route::put('/settings',[SmsController::class,'saveSettings'])->name('settings.update');
    Route::post('/sync',[SmsController::class,'sync'])->name('sync');
    Route::get('/{notice}',[SmsController::class,'show'])->whereNumber('notice')->name('show');
    Route::post('/{notice}/send',[SmsController::class,'send'])->whereNumber('notice')->name('send');
    Route::post('/{notice}/report',[SmsController::class,'report'])->whereNumber('notice')->name('report');
    Route::put('/{notice}/cancel',[SmsController::class,'cancel'])->whereNumber('notice')->name('cancel');
    Route::put('/{notice}/bind-task',[SmsController::class,'bindTask'])->whereNumber('notice')->name('bind');
});
