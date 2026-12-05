<?php

use App\Http\Controllers\Api\V1\AdminActivityLogController;
use App\Http\Controllers\Api\V1\AdminAiReferenceController;
use App\Http\Controllers\Api\V1\AdminSettingController;
use App\Http\Controllers\Api\V1\AdminUserController;
use App\Http\Controllers\Api\V1\AiController;
use App\Http\Controllers\Api\V1\AssistanceRequestController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BusinessCategoryController;
use App\Http\Controllers\Api\V1\BusinessIdeaController;
use App\Http\Controllers\Api\V1\BusinessPlanController;
use App\Http\Controllers\Api\V1\DashboardReportController;
use App\Http\Controllers\Api\V1\GoogleAuthController;
use App\Http\Controllers\Api\V1\MunicipalReviewController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\PublicConfigController;
use App\Http\Controllers\Api\V1\TrainingProgramController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', function () {
        return response()->json([
            'status' => 'ok',
            'app' => config('app.name'),
            'municipality' => config('negosyo.municipality_name'),
            'municipal_review_enabled' => config('negosyo.municipal_review_enabled'),
            'timestamp' => now()->toIso8601String(),
        ]);
    });

    Route::get('/public/config', [PublicConfigController::class, 'show']);
    Route::get('/categories', [BusinessCategoryController::class, 'index']);

    Route::prefix('auth')->middleware('throttle:auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register']);
        Route::post('/login', [AuthController::class, 'login']);
        Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
        Route::post('/reset-password', [AuthController::class, 'resetPassword']);
        Route::get('/google/redirect', [GoogleAuthController::class, 'redirect']);
        Route::get('/google/callback', [GoogleAuthController::class, 'callback']);
        Route::post('/google/exchange', [GoogleAuthController::class, 'exchange']);
    });

    Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->group(function () {
        // Account & Profile
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::put('/auth/account', [AuthController::class, 'updateAccount']);
        Route::put('/auth/password', [AuthController::class, 'updatePassword']);

        Route::get('/profile', [ProfileController::class, 'show']);
        Route::put('/profile', [ProfileController::class, 'update']);

        // Entrepreneur Dashboard
        Route::get('/dashboard/entrepreneur', [DashboardReportController::class, 'entrepreneurDashboard']);

        // Business Ideas
        Route::get('/ideas', [BusinessIdeaController::class, 'index']);
        Route::post('/ideas', [BusinessIdeaController::class, 'store']);
        Route::get('/ideas/{idea}', [BusinessIdeaController::class, 'show']);
        Route::put('/ideas/{idea}', [BusinessIdeaController::class, 'update']);
        Route::post('/ideas/{idea}/archive', [BusinessIdeaController::class, 'archive']);
        Route::delete('/ideas/{idea}', [BusinessIdeaController::class, 'destroy']);

        // AI Evaluation & Business Plan Generator (Gemini backend-only, rate-limited)
        Route::middleware('throttle:ai')->group(function () {
            Route::post('/ideas/{idea}/evaluate', [AiController::class, 'evaluateIdea']);
            Route::post('/ideas/{idea}/generate-plan', [AiController::class, 'generatePlan']);
        });

        // Business Plans, Versions, PDF Export & Optional Guidance Submission
        Route::get('/plans', [BusinessPlanController::class, 'index']);
        Route::post('/plans', [BusinessPlanController::class, 'store']);
        Route::get('/plans/{plan}', [BusinessPlanController::class, 'show']);
        Route::put('/plans/{plan}', [BusinessPlanController::class, 'update']);
        Route::delete('/plans/{plan}', [BusinessPlanController::class, 'destroy']);
        Route::get('/plans/{plan}/versions', [BusinessPlanController::class, 'versions']);
        Route::post('/plans/{plan}/versions/{version}/restore', [BusinessPlanController::class, 'restoreVersion']);
        Route::post('/plans/{plan}/submit-guidance', [BusinessPlanController::class, 'submitForGuidance']);
        Route::get('/plans/{plan}/pdf', [BusinessPlanController::class, 'exportPdf']);

        // Assistance Requests
        Route::get('/assistance-requests', [AssistanceRequestController::class, 'index']);
        Route::post('/assistance-requests', [AssistanceRequestController::class, 'store']);
        Route::put('/assistance-requests/{assistanceRequest}', [AssistanceRequestController::class, 'update']);

        // Training Programs
        Route::get('/trainings', [TrainingProgramController::class, 'index']);
        Route::get('/trainings/my-registrations', [TrainingProgramController::class, 'myRegistrations']);
        Route::post('/trainings/{training}/register', [TrainingProgramController::class, 'register']);
        Route::post('/trainings/{training}/cancel', [TrainingProgramController::class, 'cancelRegistration']);

        // Notifications
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);
        Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead']);

        // Municipal Personnel & Admin Workflows + Reports
        Route::middleware('role:municipal_personnel,admin')->group(function () {
            Route::get('/dashboard/municipal', [DashboardReportController::class, 'municipalDashboard']);
            Route::get('/reports/summary', [DashboardReportController::class, 'reportSummary']);
            Route::get('/reports/export', [DashboardReportController::class, 'exportReport']);

            Route::get('/municipal/reviews', [MunicipalReviewController::class, 'index']);
            Route::get('/municipal/reviews/{plan}', [MunicipalReviewController::class, 'show']);
            Route::post('/municipal/reviews/{plan}', [MunicipalReviewController::class, 'storeReview']);

            Route::post('/trainings', [TrainingProgramController::class, 'store']);
            Route::put('/trainings/{training}', [TrainingProgramController::class, 'update']);
            Route::delete('/trainings/{training}', [TrainingProgramController::class, 'destroy']);
            Route::get('/trainings/{training}/registrations', [TrainingProgramController::class, 'registrations']);
            Route::put('/trainings/{training}/registrations/{registration}', [TrainingProgramController::class, 'updateAttendance']);
        });

        // Administrator Only
        Route::middleware('role:admin')->prefix('admin')->group(function () {
            Route::get('/dashboard', [DashboardReportController::class, 'adminDashboard']);

            Route::get('/users', [AdminUserController::class, 'index']);
            Route::post('/users', [AdminUserController::class, 'store']);
            Route::put('/users/{user}', [AdminUserController::class, 'update']);

            Route::post('/categories', [BusinessCategoryController::class, 'store']);
            Route::put('/categories/{category}', [BusinessCategoryController::class, 'update']);
            Route::delete('/categories/{category}', [BusinessCategoryController::class, 'destroy']);

            Route::get('/ai-references', [AdminAiReferenceController::class, 'index']);
            Route::post('/ai-references', [AdminAiReferenceController::class, 'store']);
            Route::put('/ai-references/{reference}', [AdminAiReferenceController::class, 'update']);
            Route::delete('/ai-references/{reference}', [AdminAiReferenceController::class, 'destroy']);

            Route::get('/settings', [AdminSettingController::class, 'index']);
            Route::put('/settings', [AdminSettingController::class, 'update']);

            Route::get('/activity-logs', [AdminActivityLogController::class, 'index']);
        });
    });
});
