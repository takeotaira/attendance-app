<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AttendanceController;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/attendance', [AttendanceController::class, 'index'])
    ->middleware('auth');
Route::post('/attendance', [AttendanceController::class, 'store'])
    ->middleware('auth');
Route::get('/attendance/list', [AttendanceController::class, 'monthlyList'])
    ->middleware('auth');
Route::get('/attendance/detail/{id}', [AttendanceController::class, 'show'])
    ->middleware('auth')
    ->whereNumber('id');
Route::post('/attendance/detail/{id}', [AttendanceController::class, 'submitCorrection'])
    ->middleware('auth')
    ->whereNumber('id');
Route::get('/stamp_correction_request/list', [AttendanceController::class, 'applicationList'])
    ->middleware('auth');