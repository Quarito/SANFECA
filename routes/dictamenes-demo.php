<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Coordinacion\DictamenesDemoController;
Route::middleware(['auth','coordinacion'])->prefix('coordinacion')->name('coordinacion.')->group(function(){
    Route::get('/dictamenes-demo',[DictamenesDemoController::class,'index'])->name('dictamenes-demo');
    Route::get('/dictamenes-demo/{formato}/pdf',[DictamenesDemoController::class,'pdf'])->where('formato','DIC-0[1-6]')->middleware('throttle:30,1')->name('dictamenes-demo.pdf');
});
