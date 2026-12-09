<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\ZktecoController;
use App\Http\Controllers\DeviceSettingController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

// ZKTeco Device API Routes
Route::prefix('zkteco')->group(function () {
    Route::get('/teachers', [ZktecoController::class, 'getTeachers']);
    Route::get('/students', [ZktecoController::class, 'getStudents']);
    Route::get('/other-staff', [ZktecoController::class, 'getOtherStaff']);

    // Main sync endpoint (used by ZKTeco Agent)
    Route::post('/sync', [ZktecoController::class, 'syncAttendance']);

    // Old format (batch with type)
    Route::post('/attendance/store', [ZktecoController::class, 'storeAttendance']);

    // New format (separate endpoints)
    Route::post('/attendance/teacher', [ZktecoController::class, 'storeTeacherAttendance']);
    Route::post('/attendance/student', [ZktecoController::class, 'storeStudentAttendance']);

    // Device Status & Settings
    Route::get('/status', [DeviceSettingController::class, 'getStatus']);
    Route::get('/holidays', [DeviceSettingController::class, 'getHolidays']);
    Route::post('/check-working-day', [DeviceSettingController::class, 'checkWorkingDay']);
});

// PWA Web Push Subscription API Routes
Route::prefix('pwa')->group(function () {
    Route::get('/vapid-public-key', [\App\Http\Controllers\Pwa\PwaSubscriptionController::class, 'vapidPublicKey']);
    Route::post('/subscribe', [\App\Http\Controllers\Pwa\PwaSubscriptionController::class, 'subscribe']);
    Route::post('/unsubscribe', [\App\Http\Controllers\Pwa\PwaSubscriptionController::class, 'unsubscribe']);
});

// Mobile App API v1 Routes
Route::prefix('v1')->group(function () {
    Route::get('/institute', [\App\Http\Controllers\Api\V1\InstituteController::class, 'show']);

    Route::post('/auth/login', [\App\Http\Controllers\Api\V1\AuthController::class, 'login']);
    Route::post('/auth/activate', [\App\Http\Controllers\Api\V1\AuthController::class, 'activate']);
    Route::post('/auth/recovery', [\App\Http\Controllers\Api\V1\AuthController::class, 'recovery']);
    Route::post('/auth/reset', [\App\Http\Controllers\Api\V1\AuthController::class, 'reset']);

    Route::middleware(['auth:sanctum', \App\Http\Middleware\EnsureMobileApiSession::class])->group(function () {
        Route::get('/me', [\App\Http\Controllers\Api\V1\AuthController::class, 'me']);
        Route::post('/auth/role', [\App\Http\Controllers\Api\V1\AuthController::class, 'switchRole']);
        Route::delete('/auth/session', [\App\Http\Controllers\Api\V1\AuthController::class, 'logout']);
        Route::delete('/auth/sessions', [\App\Http\Controllers\Api\V1\AuthController::class, 'logoutAll']);

        Route::get('/me/students', [\App\Http\Controllers\Api\V1\StudentPortalController::class, 'students']);

        Route::get('/notifications', [\App\Http\Controllers\Api\V1\NotificationController::class, 'index']);
        Route::post('/notifications/{id}/read', [\App\Http\Controllers\Api\V1\NotificationController::class, 'markRead'])->whereNumber('id');
        Route::post('/notifications/read-all', [\App\Http\Controllers\Api\V1\NotificationController::class, 'markAllRead']);
        Route::post('/devices/push-token', [\App\Http\Controllers\Api\V1\NotificationController::class, 'registerPushToken']);
        Route::delete('/devices/push-token', [\App\Http\Controllers\Api\V1\NotificationController::class, 'unregisterPushToken']);

        Route::prefix('/students/{studentId}')->whereNumber('studentId')->group(function () {
            Route::get('/dashboard', [\App\Http\Controllers\Api\V1\StudentPortalController::class, 'dashboard']);
            Route::get('/profile', [\App\Http\Controllers\Api\V1\StudentPortalController::class, 'profile']);
            Route::get('/attendance', [\App\Http\Controllers\Api\V1\StudentPortalController::class, 'attendance']);
            Route::get('/calendar', [\App\Http\Controllers\Api\V1\StudentPortalController::class, 'calendar']);
            Route::get('/library', [\App\Http\Controllers\Api\V1\StudentPortalController::class, 'library']);
            Route::get('/exams', [\App\Http\Controllers\Api\V1\StudentPortalController::class, 'exams']);
            Route::get('/results', [\App\Http\Controllers\Api\V1\StudentPortalController::class, 'results']);
            Route::get('/results/{resultId}', [\App\Http\Controllers\Api\V1\StudentPortalController::class, 'resultDetail'])->whereNumber('resultId');
            Route::get('/fees', [\App\Http\Controllers\Api\V1\StudentPortalController::class, 'fees']);
            Route::get('/fees/{feeId}/receipt', [\App\Http\Controllers\Api\V1\StudentPortalController::class, 'receipt'])->whereNumber('feeId');
            Route::get('/notices', [\App\Http\Controllers\Api\V1\StudentPortalController::class, 'notices']);
            Route::get('/notices/{noticeId}', [\App\Http\Controllers\Api\V1\StudentPortalController::class, 'noticeDetail'])->whereNumber('noticeId');
            Route::get('/notices/{noticeId}/attachments/{fileId}', [\App\Http\Controllers\Api\V1\StudentPortalController::class, 'noticeAttachment'])->whereNumber('noticeId');
        });
    });
});
