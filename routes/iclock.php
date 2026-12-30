<?php

use App\Http\Controllers\Api\IclockController;
use Illuminate\Support\Facades\Route;

// Fixed paths built into ZKTeco machines. No session, login or CSRF.
Route::prefix('iclock')->middleware('throttle:600,1')->group(function () {
    Route::match(['GET', 'POST'], 'cdata', [IclockController::class, 'cdata']);
    Route::match(['GET', 'POST'], 'getrequest', [IclockController::class, 'getRequest']);
    Route::post('devicecmd', [IclockController::class, 'deviceCmd']);
});
