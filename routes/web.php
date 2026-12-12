<?php

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AttendanceStampController;
use App\Http\Controllers\AdminAttendanceController;
use App\Http\Controllers\CorrectionApplicationController;
use App\Http\Controllers\StaffController;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/attendance/report', [\App\Http\Controllers\AttendanceReportController::class, 'index'])
        ->name('attendance.report');

    Route::get('/attendance', [AttendanceStampController::class, 'index']);
    Route::post('/attendance', [AttendanceStampController::class, 'store']);

    Route::get('/attendance/list', [AttendanceController::class, 'monthlyList']);

    Route::get('/attendance/detail/{id}', [AttendanceController::class, 'show'])
        ->whereNumber('id');

    Route::post('/attendance/detail/{id}', [AttendanceController::class, 'submitCorrection'])
        ->whereNumber('id');

    Route::get('/stamp_correction_request/list', [CorrectionApplicationController::class, 'index'])
        ->name('correction-applications.index');
});

Route::view('/admin/login', 'admin.admin-login')
    ->name('admin.login');

Route::post('/admin/login', [AuthenticatedSessionController::class, 'store'])
    ->middleware(['guest', 'throttle:login'])
    ->name('admin.login.store');

Route::middleware(['auth', 'can:access-admin'])->group(function () {
    Route::post('/admin/logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('admin.logout');

    Route::get('/admin/attendance/list', [AdminAttendanceController::class, 'dailyList']);

    Route::get('/admin/attendance/{id}', [AdminAttendanceController::class, 'adminShow'])
        ->whereNumber('id')
        ->name('admin.attendance.show');

    Route::post('/admin/attendance/{id}', [AdminAttendanceController::class, 'adminUpdate'])
        ->whereNumber('id')
        ->name('admin.attendance.update');

    Route::get('/admin/staff/list', [StaffController::class, 'index'])
        ->name('admin.staff.index');

    Route::get('/admin/attendance/staff/{id}', [StaffController::class, 'attendance'])
        ->whereNumber('id')
        ->name('admin.staff.attendance');

    Route::post('/export', [StaffController::class, 'exportAttendance'])
        ->name('admin.staff.attendance.export');

    Route::get(
        '/stamp_correction_request/approve/{attendance_correct_request_id}',
        [CorrectionApplicationController::class, 'show'],
    )->whereNumber('attendance_correct_request_id')
        ->name('correction-applications.show');

    Route::post(
        '/stamp_correction_request/approve/{attendance_correct_request_id}',
        [CorrectionApplicationController::class, 'approve'],
    )->whereNumber('attendance_correct_request_id')
        ->name('correction-applications.approve');
});