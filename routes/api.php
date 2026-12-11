<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\JobController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\StudentController;
use App\Http\Controllers\Api\VerificationController;
use App\Http\Controllers\Api\JobMatchingController;
use App\Http\Controllers\Api\JobApplicationController;
use App\Http\Controllers\Api\EmployerController;
use App\Http\Controllers\Api\CertificateController;
use App\Http\Controllers\Api\ContractReviewController;


Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// ==========================================
// Hiwalay na API routes para sa Registration
// ==========================================
Route::post('/register/check-email', [AuthController::class, 'checkRegistrationEmail'])->middleware('throttle:15,1,registration-email-check:');
Route::post('/register/student', [AuthController::class, 'registerStudent']);
Route::post('/register/employer', [AuthController::class, 'registerEmployer']);
Route::post('/register/household', [AuthController::class, 'registerHousehold']);

// Login Route
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:mobile-login');
Route::post('/google-login', [AuthController::class, 'googleLogin'])->middleware('throttle:mobile-google-login');

// Account recovery does not require an existing login token.
Route::post('/password/forgot', [\App\Http\Controllers\Api\PasswordResetController::class, 'sendCode'])->middleware('throttle:10,1,password-reset-send:');
Route::post('/password/verify-code', [\App\Http\Controllers\Api\PasswordResetController::class, 'verifyCode'])->middleware('throttle:10,1,password-reset-verify:');
Route::post('/password/reset', [\App\Http\Controllers\Api\PasswordResetController::class, 'reset'])->middleware('throttle:10,1,password-reset-submit:');

// Mga Routes na nangangailangan ng Sanctum Authentication
Route::post('/payments/paymongo/webhook', [\App\Http\Controllers\Api\SubscriptionController::class, 'webhook'])->middleware('throttle:120,1,paymongo-webhook:');

Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('/announcements', [\App\Http\Controllers\Api\AnnouncementController::class, 'index']);
    Route::match(['post', 'delete'], '/push-devices', [\App\Http\Controllers\Api\AnnouncementController::class, 'device'])->middleware('throttle:30,1');
    Route::get('/realtime/versions', function (\Illuminate\Http\Request $request) {
        try {
            return response()->json(['enabled' => (bool) config('broadcasting.application_updates'),
                'versions' => app(\App\Services\ResourceUpdateVersions::class)->snapshot($request->user())])
                ->header('Cache-Control', 'no-store, private');
        } catch (\Throwable $error) {
            return response()->json(['message' => 'Update check unavailable.'], 503)->header('Cache-Control', 'no-store, private');
        }
    });
    Route::get('/realtime/config', function (\Illuminate\Http\Request $request) {
        return response()->json([
            'enabled' => (bool) config('broadcasting.application_updates'),
            'key' => config('broadcasting.connections.reverb.key'),
            'host' => $request->getHost(),
            'port' => $request->isSecure() ? 443 : $request->getPort(),
            'tls' => $request->isSecure(),
            'path' => '/realtime',
            'topics' => ['applications', 'jobs', 'profile', 'announcements'],
        ])->header('Cache-Control', 'no-store, private');
    });

    Route::post('/broadcasting/auth', function (\Illuminate\Http\Request $request) {
        abort_unless(config('broadcasting.application_updates'), 403);
        $request->validate([
            'socket_id' => ['required', 'string', 'regex:/^\d+\.\d+$/'],
            'channel_name' => ['required', 'string', 'regex:/^(private-application-updates\.\d+|private-job-feed|private-announcements)$/'],
        ]);
        \Illuminate\Support\Facades\Broadcast::connection('reverb')->channel('application-updates.{userId}', function ($user, $userId) {
            return in_array($user->role, ['student', 'employer', 'household'], true)
                && (string) $user->id === (string) $userId;
        }, ['guards' => ['sanctum']]);
        \Illuminate\Support\Facades\Broadcast::connection('reverb')->channel('job-feed', fn ($user) => $user->role === 'student', ['guards' => ['sanctum']]);
        \Illuminate\Support\Facades\Broadcast::connection('reverb')->channel('announcements', fn ($user) => in_array($user->role, ['student', 'employer', 'household'], true), ['guards' => ['sanctum']]);
        return \Illuminate\Support\Facades\Broadcast::connection('reverb')->auth($request);
    })->middleware('throttle:60,1');

    Route::get('/employer/subscription', [\App\Http\Controllers\Api\SubscriptionController::class, 'show']);
    Route::post('/employer/subscription/checkout', [\App\Http\Controllers\Api\SubscriptionController::class, 'store'])->middleware('throttle:10,1,subscription-checkout:');
    Route::post('/employer/subscription/payments/{payment}/verify', [\App\Http\Controllers\Api\SubscriptionController::class, 'verify'])->whereUuid('payment')->middleware('throttle:30,1,subscription-verify:');
    Route::post('/chats/{chatId}/attachments', [\App\Http\Controllers\Api\ChatAttachmentController::class, 'store'])->middleware('throttle:10,1,chat-attachments-upload:');
    Route::get('/chats/{chatId}/attachments/{attachment}', [\App\Http\Controllers\Api\ChatAttachmentController::class, 'show'])->whereUuid('attachment')->middleware('throttle:120,1,chat-attachments-view:');
    Route::get('/applications/{id}/interview-call', [\App\Http\Controllers\Api\InterviewCallController::class, 'show'])
        ->whereNumber('id');
    Route::post('/applications/{id}/interview-call/end', [\App\Http\Controllers\Api\InterviewCallController::class, 'end'])
        ->whereNumber('id')->middleware('throttle:20,1');
    Route::post('/applications/{id}/interview-call/token', [\App\Http\Controllers\Api\InterviewCallController::class, 'token'])
        ->whereNumber('id')->middleware('throttle:20,1');
    // Dashboard Data
    Route::get('/dashboard-data', [DashboardController::class, 'getDashboardData']);

    // Job Posting (Naka-protect na para makuha ang user/employer location)
    Route::post('/jobs', [JobController::class, 'store']);
    Route::get('/schedule-capabilities', [JobController::class, 'scheduleCapabilities']);
    Route::get('/jobs/{id}', [JobController::class, 'show']);
    Route::put('/jobs/{id}', [JobController::class, 'update']);
    Route::delete('/jobs/{id}', [JobController::class, 'destroy']);

    // Employer Management Routes (Pinag-isa na sa EmployerController)
    Route::post('/employer/add-profile', [EmployerController::class, 'addAvatar'])->middleware('throttle:profile-uploads');
    Route::get('/employer/jobs', [EmployerController::class, 'postedJobs']);
    Route::get('/employer/job-quota', [EmployerController::class, 'jobQuota']);
    Route::get('/employer/jobs/{jobId}/applicants', [EmployerController::class, 'getJobApplicants']);
    Route::patch('/employer/jobs/{jobId}/status', [EmployerController::class, 'updateJobStatus']);
    Route::get('/employer/applicants', [EmployerController::class, 'getAllApplicants']);
    Route::get('/employer/applications/{applicationId}', [EmployerController::class, 'getApplicationDetails']);
    Route::put('/employer/applications/{applicationId}/status', [EmployerController::class, 'updateApplicationStatus']);
    Route::delete('/employer/applications/{applicationId}', [EmployerController::class, 'deleteApplication']);

    // User Profile para sa Verification Status at Profile Updating
    Route::get('/user/profile', [AuthController::class, 'getUserProfile']);
    Route::get('/users/verification-statuses', [AuthController::class, 'getVerificationStatuses']);
    Route::get('/user/{id}/public-profile', [AuthController::class, 'getPublicUserProfile']);
    Route::post('/user/update-profile', [AuthController::class, 'updateUserProfile']);
    Route::get('/user/account', [\App\Http\Controllers\Api\AccountController::class, 'show']);
    Route::put('/user/password', [\App\Http\Controllers\Api\AccountController::class, 'updatePassword'])->middleware('throttle:5,1');
    Route::post('/user/deletion-code', [\App\Http\Controllers\Api\AccountDeletionController::class, 'sendCode'])->middleware('throttle:10,1,account-deletion-send:');
    Route::delete('/user/account', [\App\Http\Controllers\Api\AccountDeletionController::class, 'destroy'])->middleware('throttle:10,1,account-deletion-confirm:');

    // ==========================================
    // OTP Email Verification Routes (Nasa loob ng Sanctum)
    // ==========================================
    Route::post('/email/send-otp', [AuthController::class, 'sendOtp'])->middleware(['throttle:6,1']);
    Route::post('/email/verify-otp', [AuthController::class, 'verifyOtp'])->middleware(['throttle:10,1,otp-verify']);

    // Student Specific Routes (Profile, Availability, at Nearby Jobs)
    Route::get('/student/profile', [StudentController::class, 'getProfile']);
    Route::post('/student/update-push-token', [StudentController::class, 'updatePushToken']);
    Route::post('/student/update-availability', [StudentController::class, 'updateAvailability']);
    Route::post('/student/update-skills', [StudentController::class, 'updateSkills']);
    Route::post('/student/upload-doc', [StudentController::class, 'uploadStudentDoc'])->middleware('throttle:profile-uploads');
    Route::get('/student/nearby-jobs', [JobMatchingController::class, 'getNearbyJobs']);
    Route::post('/student/nearby-jobs', [JobMatchingController::class, 'getNearbyJobs']);
    Route::get('/student/all-jobs', [StudentController::class, 'getAllJobs']);
    Route::get('/student/applications', [StudentController::class, 'myApplications']);
    Route::get('/student/applications/{id}', [JobApplicationController::class, 'getApplicationDetails']);
    Route::get('/student/ai-matched-jobs', [JobMatchingController::class, 'getMatchedJobs']);
    Route::post('/student/apply-job', [JobApplicationController::class, 'applyJob']);
    Route::post('/student/applications/{id}/cancel', [JobApplicationController::class, 'cancelApplication']);
    Route::delete('/student/applications/{id}', [JobApplicationController::class, 'deleteApplication']);
    Route::post('/student/applications/{id}/delete', [JobApplicationController::class, 'deleteApplication']);
    Route::get('/student/saved-jobs', [StudentController::class, 'getSavedJobs']);
    Route::post('/student/toggle-save-job', [StudentController::class, 'toggleSaveJob']);

    // Working Student Certificate of Employment (COE) Routes
    Route::post('/student/applications/{id}/request-certificate', [CertificateController::class, 'requestCertificate']);
    Route::post('/employer/applications/{id}/approve-certificate', [CertificateController::class, 'approveCertificate']);
    Route::get('/applications/{id}/certificate-data', [CertificateController::class, 'getCertificateData']);

    // Contract Performance Rating & Review Routes
    Route::get('/applications/{id}/reviews', [ContractReviewController::class, 'getReviews']);
    Route::post('/applications/{id}/reviews', [ContractReviewController::class, 'submitReview']);

    // Incident & Safety Report Submission & History
    Route::post('/reports', [\App\Http\Controllers\Api\ReportApiController::class, 'store']);
    Route::get('/reports/my-reports', [\App\Http\Controllers\Api\ReportApiController::class, 'myReports']);

    // DiskarTech AI Support Chat
    Route::post('/support/ai-chat', [\App\Http\Controllers\Api\SupportAiController::class, 'chat']);

    // Logout Route
    Route::post('/logout', [AuthController::class, 'logout']);

    // Verification Document Upload
    Route::post('/upload-verification-doc', [VerificationController::class, 'uploadVerificationDoc'])->middleware('throttle:profile-uploads');
});
