<?php

use App\Http\Controllers\Api\V1\AttendanceRecordController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->get('/user', function (Request $request): mixed {
    return $request->user();
});

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::apiResource('attendance-records', AttendanceRecordController::class)
        ->parameters(['attendance-records' => 'attendanceRecord'])
        ->only(['index', 'show']);

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::apiResource('attendance-records', AttendanceRecordController::class)
            ->parameters(['attendance-records' => 'attendanceRecord'])
            ->only(['store', 'update', 'destroy']);
    });
});
