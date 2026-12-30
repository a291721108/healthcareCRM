<?php
// Included in the existing health.* route group.
use App\Health\Http\Controllers\{CustomerProjectController,AppointmentController};
use Illuminate\Support\Facades\Route;

Route::get('/projects',[CustomerProjectController::class,'index'])->name('projects.index');
Route::get('/appointments',[AppointmentController::class,'index'])->name('appointments.index');
Route::prefix('customers/{customer}/projects')->name('projects.')->group(function(){
    Route::get('/',[CustomerProjectController::class,'customerIndex'])->name('customer');
    Route::get('/create',[CustomerProjectController::class,'create'])->name('create');
    Route::post('/',[CustomerProjectController::class,'store'])->name('store');
    Route::get('/{project}',[CustomerProjectController::class,'show'])->whereNumber('project')->name('show');
    Route::get('/{project}/edit',[CustomerProjectController::class,'edit'])->whereNumber('project')->name('edit');
    Route::put('/{project}',[CustomerProjectController::class,'update'])->whereNumber('project')->name('update');
    Route::get('/{project}/status',[CustomerProjectController::class,'statusForm'])->whereNumber('project')->name('status');
    Route::put('/{project}/status',[CustomerProjectController::class,'changeStatus'])->whereNumber('project')->name('status.update');
    Route::get('/{project}/append',[CustomerProjectController::class,'appendForm'])->whereNumber('project')->name('append');
    Route::post('/{project}/append',[CustomerProjectController::class,'append'])->whereNumber('project')->name('append.store');
    Route::get('/{project}/plans/{plan}/{action}',[CustomerProjectController::class,'actionForm'])->whereNumber('project')->whereNumber('plan')->where('action','reschedule|complete|correct|cancel')->name('plans.action');
    Route::put('/{project}/plans/{plan}/{action}',[CustomerProjectController::class,'planAction'])->whereNumber('project')->whereNumber('plan')->where('action','reschedule|complete|correct|cancel')->name('plans.action.update');
    Route::post('/{project}/attachments',[CustomerProjectController::class,'upload'])->whereNumber('project')->name('attachments.store');
    Route::get('/{project}/attachments/{attachment}',[CustomerProjectController::class,'download'])->whereNumber('project')->whereNumber('attachment')->name('attachments.download');
});
