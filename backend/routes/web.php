<?php

use App\Http\Controllers\Api\ActivityLogController;
use App\Http\Controllers\Api\AdminAnnouncementController;
use App\Http\Controllers\Api\AdminAuditController;
use App\Http\Controllers\Api\AdminDashboardController;
use App\Http\Controllers\Api\AdminSystemController;
use App\Http\Controllers\Api\AdminUserController;
use App\Http\Controllers\Api\AnnouncementController;
use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CalendarController;
use App\Http\Controllers\Api\CalendarOverrideController;
use App\Http\Controllers\Api\ClientErrorController;
use App\Http\Controllers\Api\ConfigController;
use App\Http\Controllers\Api\CorrectionController;
use App\Http\Controllers\Api\CsrfCookieController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DtrVerificationController;
use App\Http\Controllers\Api\GoogleAuthController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\PublicDtrVerificationController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\TermController;
use App\Http\Controllers\Api\TwoFactorController;
use App\Http\Middleware\EnsureEmailIsVerifiedWhenRequired;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\EnsureUserIsNotSuspended;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/*
|--------------------------------------------------------------------------
| JSON API (session-authenticated; same-origin or CORS with credentials)
|--------------------------------------------------------------------------
| Session + CSRF middleware group is required, so these routes live in web.php.
| The Vue SPA is a separate application in ../frontend.
*/

Route::prefix('api')->group(function () {
    Route::get('/health', HealthController::class)->withoutMiddleware([
        EncryptCookies::class,
        AddQueuedCookiesToResponse::class,
        StartSession::class,
        ShareErrorsFromSession::class,
        PreventRequestForgery::class,
    ]);
    Route::get('/reviews', [ReviewController::class, 'publicIndex'])->withoutMiddleware([
        EncryptCookies::class,
        AddQueuedCookiesToResponse::class,
        StartSession::class,
        ShareErrorsFromSession::class,
        PreventRequestForgery::class,
    ]);
    Route::get('/reviews/{review}/avatar', [ReviewController::class, 'publicAvatar'])
        ->middleware('throttle:120,1')
        ->withoutMiddleware([
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            PreventRequestForgery::class,
        ]);
    Route::get('/announcements/active', [AnnouncementController::class, 'active'])->withoutMiddleware([
        EncryptCookies::class,
        AddQueuedCookiesToResponse::class,
        StartSession::class,
        ShareErrorsFromSession::class,
        PreventRequestForgery::class,
    ]);
    Route::get('/verify-dtr/{token}', [PublicDtrVerificationController::class, 'show'])
        ->middleware('throttle:30,1')
        ->withoutMiddleware([
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            PreventRequestForgery::class,
        ]);
    Route::post('/verify-dtr/{token}/decision', [PublicDtrVerificationController::class, 'decide'])
        ->middleware('throttle:10,1');
    Route::get('/reviews/moderate/{review}/{decision}', [ReviewController::class, 'moderate'])
        ->middleware(['signed:relative', 'throttle:20,1'])
        ->name('reviews.moderate');
    Route::get('/config', ConfigController::class);
    Route::post('/client-errors', ClientErrorController::class)->middleware('throttle:15,1');

    // Primes the XSRF-TOKEN cookie for the SPA before guest auth requests.
    Route::get('/csrf-cookie', CsrfCookieController::class);

    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:6,1');
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/two-factor-challenge', [AuthController::class, 'twoFactorChallenge'])->middleware('throttle:10,1');
    Route::get('/auth/google/redirect', [GoogleAuthController::class, 'redirect'])->middleware('throttle:20,1');
    Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->middleware('throttle:20,1');
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:6,1');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:6,1');
    Route::get('/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
        ->middleware(['signed:relative', 'throttle:10,1'])
        ->name('verification.verify');

    Route::middleware(['auth', EnsureUserIsNotSuspended::class])->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);
        Route::put('/profile', [ProfileController::class, 'update']);
        Route::delete('/profile', [ProfileController::class, 'destroy'])->middleware('throttle:5,1');
        Route::post('/email/verification-notification', [AuthController::class, 'resendVerification'])
            ->middleware('throttle:6,1');

        Route::middleware(EnsureEmailIsVerifiedWhenRequired::class)->group(function () {
            Route::put('/profile/password', [ProfileController::class, 'updatePassword']);
            Route::post('/profile/two-factor/setup', [TwoFactorController::class, 'setup'])->middleware('throttle:10,1');
            Route::post('/profile/two-factor/confirm', [TwoFactorController::class, 'confirm'])->middleware('throttle:10,1');
            Route::post('/profile/two-factor/recovery-codes', [TwoFactorController::class, 'regenerateRecoveryCodes'])->middleware('throttle:6,1');
            Route::delete('/profile/two-factor', [TwoFactorController::class, 'destroy'])->middleware('throttle:10,1');
            Route::put('/profile/student', [ProfileController::class, 'updateStudentProfile']);
            Route::put('/profile/reminders', [ProfileController::class, 'updateReminders']);
            Route::post('/profile/onboarding/complete', [ProfileController::class, 'completeOnboarding']);
            Route::get('/profile/review', [ReviewController::class, 'showMine']);
            Route::put('/profile/review', [ReviewController::class, 'upsert'])->middleware('throttle:10,1');
            Route::delete('/profile/review', [ReviewController::class, 'destroy']);
            Route::get('/profile/export', [ProfileController::class, 'export'])->middleware('throttle:6,1');
            Route::get('/profile/avatar', [ProfileController::class, 'showAvatar']);
            Route::post('/profile/avatar', [ProfileController::class, 'updateAvatar'])->middleware('throttle:20,1');
            Route::delete('/profile/avatar', [ProfileController::class, 'destroyAvatar'])->middleware('throttle:20,1');

            Route::get('/terms', [TermController::class, 'index']);
            Route::post('/terms', [TermController::class, 'store']);
            Route::put('/terms/{term}', [TermController::class, 'update']);
            Route::post('/terms/{term}/activate', [TermController::class, 'activate']);
            Route::post('/terms/{term}/archive', [TermController::class, 'archive']);
            Route::post('/terms/{term}/reopen', [TermController::class, 'reopen']);

            Route::get('/settings', [SettingsController::class, 'show']);
            Route::put('/settings', [SettingsController::class, 'update']);
            Route::get('/settings/history', [SettingsController::class, 'history']);

            Route::get('/dashboard', [DashboardController::class, 'index']);

            Route::get('/attendance/active', [AttendanceController::class, 'active']);
            Route::post('/attendance/time-in', [AttendanceController::class, 'timeIn'])->middleware('throttle:30,1');
            Route::post('/attendance/time-out', [AttendanceController::class, 'timeOut'])->middleware('throttle:30,1');
            Route::get('/attendance', [AttendanceController::class, 'index']);
            Route::patch('/attendance/breaks/{break}/end', [AttendanceController::class, 'endBreak'])->middleware('throttle:60,1');
            Route::get('/attendance/{attendance}', [AttendanceController::class, 'show']);
            Route::patch('/attendance/{attendance}/remarks', [AttendanceController::class, 'updateRemarks']);
            Route::post('/attendance/{attendance}/breaks', [AttendanceController::class, 'startBreak'])->middleware('throttle:60,1');
            Route::post('/attendance/{attendance}/corrections', [CorrectionController::class, 'store'])->middleware('throttle:20,1');

            Route::get('/corrections', [CorrectionController::class, 'index']);
            Route::post('/corrections/{correction}/apply', [CorrectionController::class, 'apply']);
            Route::post('/corrections/{correction}/reject', [CorrectionController::class, 'reject']);

            Route::get('/activities', [ActivityLogController::class, 'index']);
            Route::post('/activities', [ActivityLogController::class, 'store']);
            Route::put('/activities/{activity}', [ActivityLogController::class, 'update']);
            Route::delete('/activities/{activity}', [ActivityLogController::class, 'destroy']);

            Route::get('/calendar', [CalendarController::class, 'index']);
            Route::put('/calendar/overrides', [CalendarOverrideController::class, 'upsert']);
            Route::delete('/calendar/overrides/{override}', [CalendarOverrideController::class, 'destroy']);
            Route::get('/reports/summary', [ReportController::class, 'summary']);
            Route::get('/reports/export', [ReportController::class, 'export']);
            Route::get('/verifications', [DtrVerificationController::class, 'index']);
            Route::post('/verifications', [DtrVerificationController::class, 'store'])->middleware('throttle:15,1');
            Route::post('/verifications/{verification}/revoke', [DtrVerificationController::class, 'revoke'])->middleware('throttle:20,1');
            Route::get('/audit-logs', [AuditLogController::class, 'index']);

            Route::prefix('admin')->middleware(EnsureUserIsAdmin::class)->group(function () {
                Route::get('/overview', [AdminDashboardController::class, 'overview']);
                Route::get('/reviews', [AdminDashboardController::class, 'reviews']);
                Route::post('/reviews/{review}/moderate', [AdminDashboardController::class, 'moderate'])
                    ->middleware('throttle:60,1');
                Route::patch('/reviews/{review}/meta', [AdminDashboardController::class, 'updateMeta'])
                    ->middleware('throttle:60,1');
                Route::delete('/reviews/{review}', [AdminDashboardController::class, 'destroy'])
                    ->middleware('throttle:30,1');

                Route::get('/users', [AdminUserController::class, 'index']);
                Route::post('/users/{user}/verify-email', [AdminUserController::class, 'verifyEmail'])
                    ->middleware('throttle:30,1');
                Route::post('/users/{user}/resend-verification', [AdminUserController::class, 'resendVerification'])
                    ->middleware('throttle:20,1');
                Route::post('/users/{user}/reset-two-factor', [AdminUserController::class, 'resetTwoFactor'])
                    ->middleware('throttle:20,1');
                Route::post('/users/{user}/suspend', [AdminUserController::class, 'suspend'])
                    ->middleware('throttle:30,1');
                Route::post('/users/{user}/reactivate', [AdminUserController::class, 'reactivate'])
                    ->middleware('throttle:30,1');
                Route::post('/users/{user}/role', [AdminUserController::class, 'updateRole'])
                    ->middleware('throttle:20,1');
                Route::delete('/users/{user}', [AdminUserController::class, 'destroy'])
                    ->middleware('throttle:15,1');

                Route::get('/system', [AdminSystemController::class, 'show']);
                Route::post('/failed-jobs/retry-all', [AdminSystemController::class, 'retryAll'])
                    ->middleware('throttle:10,1');
                Route::post('/failed-jobs/{uuid}/retry', [AdminSystemController::class, 'retryJob'])
                    ->middleware('throttle:30,1');
                Route::delete('/failed-jobs', [AdminSystemController::class, 'flushJobs'])
                    ->middleware('throttle:10,1');
                Route::delete('/failed-jobs/{uuid}', [AdminSystemController::class, 'deleteJob'])
                    ->middleware('throttle:30,1');

                Route::get('/announcements', [AdminAnnouncementController::class, 'index']);
                Route::post('/announcements', [AdminAnnouncementController::class, 'store'])
                    ->middleware('throttle:30,1');
                Route::put('/announcements/{announcement}', [AdminAnnouncementController::class, 'update'])
                    ->middleware('throttle:30,1');
                Route::delete('/announcements/{announcement}', [AdminAnnouncementController::class, 'destroy'])
                    ->middleware('throttle:30,1');

                Route::get('/audit-logs', [AdminAuditController::class, 'index']);
            });
        });
    });
});
