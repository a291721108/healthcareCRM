<?php

use Illuminate\Support\Facades\Route;
use App\Health\Http\Controllers\{DashboardController,CustomerController,DirectoryController};

Route::prefix('health')->name('health.')->middleware(\App\Health\Http\Middleware\OfficeAccess::class)->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::resource('customers',CustomerController::class)->only(['index','create','store','show','edit','update']);
    Route::get('/customers/{customer}/service-status',[CustomerController::class,'editStatus'])->name('customers.status.edit');
    Route::put('/customers/{customer}/service-status',[CustomerController::class,'updateStatus'])->name('customers.status.update');

    Route::get('/base',fn()=>redirect()->route('health.base.index','centers'))->name('base.home');
    Route::prefix('base/{kind}')->where(['kind'=>'centers|staff|tests|services'])->group(function(){
        Route::get('/',[DirectoryController::class,'index'])->name('base.index');
        Route::get('/create',[DirectoryController::class,'create'])->name('base.create');
        Route::post('/',[DirectoryController::class,'store'])->name('base.store');
        Route::get('/{id}/edit',[DirectoryController::class,'edit'])->whereNumber('id')->name('base.edit');
        Route::put('/{id}',[DirectoryController::class,'update'])->whereNumber('id')->name('base.update');
    });
    require __DIR__.'/health_records.php';
    require __DIR__.'/health_projects.php';
    require __DIR__.'/health_followups.php';
    require __DIR__.'/health_sms.php';

    Route::get('/stage/{module}',function(string $module){
        if($module==='health') return redirect()->route('health.records.index');
        if($module==='plans') return redirect()->route('health.projects.index');
        if($module==='followups') return redirect()->route('health.followups.index');
        $modules=[
            'reports'=>['统计报表','第六批','月度及年度细胞出库统计、Excel导入导出。'],
        ];
        abort_unless(isset($modules[$module]),404);
        return view('rui-health.stage',['module'=>$module,'content'=>$modules[$module]]);
    })->where('module','health|plans|followups|reports')->name('stage');
});
