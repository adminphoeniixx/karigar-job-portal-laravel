<?php

use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\AppStatusController;
use App\Http\Controllers\Api\Auth\OtpAuthController;
use App\Http\Controllers\Api\CallController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\DeviceTokenController;
use App\Http\Controllers\Api\Employer\AiCallSettingsController;
use App\Http\Controllers\Api\Employer\AiCreditController;
use App\Http\Controllers\Api\Employer\AiInterviewController;
use App\Http\Controllers\Api\Employer\AiShortlistController;
use App\Http\Controllers\Api\Employer\ApplicantController as EmployerApplicantController;
use App\Http\Controllers\Api\Employer\BillingController;
use App\Http\Controllers\Api\Employer\ContactEmailController;
use App\Http\Controllers\Api\Employer\ContactListController;
use App\Http\Controllers\Api\Employer\DashboardController as EmployerDashboardController;
use App\Http\Controllers\Api\Employer\InvoiceController as EmployerInvoiceController;
use App\Http\Controllers\Api\Employer\JobController as EmployerJobController;
use App\Http\Controllers\Api\Employer\KycController as EmployerKycController;
use App\Http\Controllers\Api\Employer\ProfileController as EmployerProfileController;
use App\Http\Controllers\Api\Employer\ResumeController as EmployerResumeController;
use App\Http\Controllers\Api\Employer\ReviewController as EmployerReviewController;
use App\Http\Controllers\Api\Employer\ScreeningController;
use App\Http\Controllers\Api\Employer\TeamController as EmployerTeamController;
use App\Http\Controllers\Api\Employer\WorkerDirectoryController;
use App\Http\Controllers\Api\KycDigilockerController;
use App\Http\Controllers\Api\LegalController;
use App\Http\Controllers\Api\LocaleController;
use App\Http\Controllers\Api\PreferenceController;
use App\Http\Controllers\Api\ReferenceController;
use App\Http\Controllers\Api\ScreeningRecordingController;
use App\Http\Controllers\Api\ScreeningWebhookController;
use App\Http\Controllers\Api\SessionController;
use App\Http\Controllers\Api\SupportController;
use App\Http\Controllers\Api\Worker\ApplicationController;
use App\Http\Controllers\Api\Worker\CompanyController;
use App\Http\Controllers\Api\Worker\DashboardController;
use App\Http\Controllers\Api\Worker\FeedLocationController;
use App\Http\Controllers\Api\Worker\JobController;
use App\Http\Controllers\Api\Worker\KycController;
use App\Http\Controllers\Api\Worker\NotificationController;
use App\Http\Controllers\Api\Worker\ProfileController;
use App\Http\Controllers\Api\Worker\ResumeBuilderController as WorkerResumeBuilderController;
use App\Http\Controllers\Api\Worker\ResumeController as WorkerResumeController;
use App\Http\Controllers\Api\Worker\ReviewController;
use App\Http\Controllers\Api\Worker\SavedJobController;
use App\Http\Middleware\BlockAppsDuringMaintenance;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Worker mobile app API (v1)
|--------------------------------------------------------------------------
| Token-based (Sanctum). All authenticated worker routes require
| `auth:sanctum` + `role:worker`. OTP + reference data are public.
*/

Route::prefix('v1')->middleware(BlockAppsDuringMaintenance::class)->group(function () {

    // ---- Public: launch checks, answered even during maintenance ----
    Route::get('app/update', [AppStatusController::class, 'update'])->name('api.app.update');
    Route::get('app/maintenance', [AppStatusController::class, 'maintenance'])->name('api.app.maintenance');

    // ---- Public: OTP auth ----
    Route::prefix('auth')->group(function () {
        Route::post('otp/send', [OtpAuthController::class, 'send'])
            ->middleware('throttle:6,1,api.otp.send')->name('api.otp.send');
        Route::post('otp/verify', [OtpAuthController::class, 'verify'])
            ->middleware('throttle:10,1,api.otp.verify')->name('api.otp.verify');
    });

    // ---- Public: voice provider callback for automated screening calls ----
    // Guarded by a shared secret, not a session — the provider has none.
    Route::post('webhooks/screening-call', ScreeningWebhookController::class)
        ->name('api.webhooks.screening');
    Route::post('webhooks/screening-call/recording', [ScreeningWebhookController::class, 'recording'])
        ->name('api.webhooks.screening.recording');

    // ---- Public, signed: an AI call's recording, for the audio player ----
    Route::get('screening-calls/{call}/recording', ScreeningRecordingController::class)
        ->middleware('signed')->name('api.screening.recording');

    // ---- Public: Terms & Privacy and Help & Support ----
    // Readable without an account: the OTP screen links to the legal documents
    // before one exists, and someone who cannot sign in still needs help.
    Route::get('legal', [LegalController::class, 'index'])->name('api.legal');
    Route::get('legal/{document}', [LegalController::class, 'show'])->name('api.legal.show');
    Route::get('support', SupportController::class)->name('api.support');

    // ---- Public: reference data (dropdowns / chips) ----
    Route::prefix('reference')->group(function () {
        Route::get('/', [ReferenceController::class, 'index'])->name('api.reference');
        Route::get('cities', [ReferenceController::class, 'cities'])->name('api.reference.cities');
        // Any state's cities matching ?q= ("Get karigars from → From a city").
        Route::get('cities/search', [ReferenceController::class, 'citySearch'])->name('api.reference.cities.search');
        // The areas of one city, for "State → City → Area".
        Route::get('areas', [ReferenceController::class, 'areas'])->name('api.reference.areas');
        Route::get('job-categories', [ReferenceController::class, 'jobCategories'])->name('api.reference.categories');
    });

    // ---- Authenticated ----
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('auth/me', [OtpAuthController::class, 'me'])->name('api.me');
        Route::post('auth/logout', [OtpAuthController::class, 'logout'])->name('api.logout');
        // Settings → Delete account: what goes (for the confirm sheet), then the delete.
        Route::get('account/deletion', [AccountController::class, 'deletion'])->name('api.account.deletion');
        Route::delete('account', [AccountController::class, 'destroy'])->name('api.account.destroy');
        Route::post('locale', [LocaleController::class, 'update'])->name('api.locale');

        // Settings → app preferences (theme, alert toggles)
        Route::get('preferences', [PreferenceController::class, 'show'])->name('api.preferences.show');
        Route::match(['put', 'patch'], 'preferences', [PreferenceController::class, 'update'])->name('api.preferences.update');

        // Settings → login & security (signed-in devices)
        Route::get('auth/sessions', [SessionController::class, 'index'])->name('api.sessions');
        Route::delete('auth/sessions/{token}', [SessionController::class, 'destroy'])->name('api.sessions.destroy');

        // Messages — employer ↔ worker chat (both roles share these)
        Route::get('conversations', [ChatController::class, 'index'])->name('api.conversations');
        Route::post('conversations', [ChatController::class, 'store'])->name('api.conversations.store');
        Route::get('conversations/{conversation}', [ChatController::class, 'show'])->name('api.conversations.show');
        Route::post('conversations/{conversation}/messages', [ChatController::class, 'send'])->name('api.conversations.send');
        Route::post('conversations/{conversation}/read', [ChatController::class, 'read'])->name('api.conversations.read');

        // In-app voice calls (both roles). Numbers are never exchanged — each
        // side joins a single-use audio channel with a short-lived token.
        Route::get('calls', [CallController::class, 'index'])->name('api.calls');
        Route::post('calls', [CallController::class, 'initiate'])
            ->middleware('throttle:20,1,api.calls.initiate')->name('api.calls.initiate');
        Route::post('calls/{call}/answer', [CallController::class, 'answer'])->name('api.calls.answer');
        Route::post('calls/{call}/reject', [CallController::class, 'reject'])->name('api.calls.reject');
        Route::post('calls/{call}/end', [CallController::class, 'end'])->name('api.calls.end');
        Route::post('calls/{call}/refresh', [CallController::class, 'refresh'])->name('api.calls.refresh');

        // Push notification device tokens (any authenticated user)
        Route::post('device-tokens', [DeviceTokenController::class, 'store'])->name('api.device-tokens.store');
        Route::delete('device-tokens', [DeviceTokenController::class, 'destroy'])->name('api.device-tokens.destroy');

        // Notifications (any authenticated user)
        Route::get('notifications', [NotificationController::class, 'index'])->name('api.notifications');
        Route::post('notifications/{id}/read', [NotificationController::class, 'markRead'])->name('api.notifications.read');
        Route::post('notifications/read-all', [NotificationController::class, 'markAllRead'])->name('api.notifications.readAll');

        // ---- Worker-only ----
        Route::middleware('role:worker')->group(function () {
            Route::get('worker/dashboard', [DashboardController::class, 'index'])->name('api.worker.dashboard');

            // Profile / registration
            Route::get('worker/profile', [ProfileController::class, 'show'])->name('api.worker.profile.show');
            Route::match(['put', 'patch'], 'worker/profile', [ProfileController::class, 'update'])->name('api.worker.profile.update');
            Route::post('worker/profile/avatar', [ProfileController::class, 'avatar'])->name('api.worker.profile.avatar');

            // Resume: the AI matcher reads it when scoring new applications.
            Route::get('worker/resume', [WorkerResumeController::class, 'show'])->name('api.worker.resume.show');
            Route::post('worker/resume', [WorkerResumeController::class, 'store'])->name('api.worker.resume.store');
            Route::delete('worker/resume', [WorkerResumeController::class, 'destroy'])->name('api.worker.resume.destroy');
            Route::get('worker/resume/file', [WorkerResumeController::class, 'file'])->name('api.worker.resume.file');

            // AI resume builder: form → AI draft → save as the resume PDF.
            Route::get('worker/resume/builder', [WorkerResumeBuilderController::class, 'show'])->name('api.worker.resume.builder.show');
            Route::post('worker/resume/builder/draft', [WorkerResumeBuilderController::class, 'draft'])
                ->middleware('throttle:10,1,api.worker.resume.builder.draft')->name('api.worker.resume.builder.draft');
            Route::post('worker/resume/builder/preview', [WorkerResumeBuilderController::class, 'preview'])
                ->middleware('throttle:60,1,api.worker.resume.builder.preview')->name('api.worker.resume.builder.preview');
            Route::post('worker/resume/builder', [WorkerResumeBuilderController::class, 'store'])->name('api.worker.resume.builder.store');
            Route::patch('worker/availability', [ProfileController::class, 'availability'])->name('api.worker.availability');

            // Where the job feed looks around: current location, or a place picked.
            Route::get('worker/feed-location', [FeedLocationController::class, 'show'])->name('api.worker.feedLocation.show');
            Route::put('worker/feed-location', [FeedLocationController::class, 'update'])->name('api.worker.feedLocation.update');
            Route::delete('worker/feed-location', [FeedLocationController::class, 'destroy'])->name('api.worker.feedLocation.destroy');
            Route::get('places', [FeedLocationController::class, 'places'])
                ->middleware('throttle:30,1,api.places')->name('api.places');

            // Jobs
            Route::get('jobs', [JobController::class, 'index'])->name('api.jobs');
            Route::get('jobs/{job}', [JobController::class, 'show'])->name('api.jobs.show');
            // The company behind a job: profile + open jobs.
            Route::get('companies/{company}', [CompanyController::class, 'show'])->name('api.companies.show');

            // Applications
            Route::get('worker/applications', [ApplicationController::class, 'index'])->name('api.applications');
            Route::post('jobs/{job}/apply', [ApplicationController::class, 'store'])->name('api.applications.store');
            Route::delete('applications/{application}', [ApplicationController::class, 'withdraw'])->name('api.applications.withdraw');

            // Saved jobs
            Route::get('worker/saved', [SavedJobController::class, 'index'])->name('api.saved');
            Route::post('jobs/{job}/save', [SavedJobController::class, 'toggle'])->name('api.saved.toggle');

            // KYC (optional; 404s while verification is switched off in admin)
            Route::middleware('kyc.enabled')->group(function () {
                Route::get('kyc', [KycController::class, 'show'])->name('api.kyc.show');
                Route::post('kyc', [KycController::class, 'store'])->middleware('throttle:20,60,api.kyc.store')->name('api.kyc.store');
                Route::post('kyc/digilocker', [KycDigilockerController::class, 'start'])
                    ->middleware('throttle:10,60,api.kyc.digilocker.start')->name('api.kyc.digilocker.start');
                Route::get('kyc/digilocker/{reference}', [KycDigilockerController::class, 'status'])->name('api.kyc.digilocker.status');
            });

            // Reviews
            Route::get('worker/reviews', [ReviewController::class, 'received'])->name('api.reviews.received');
            Route::post('applications/{application}/review', [ReviewController::class, 'store'])->name('api.reviews.store');
        });

        // ---- Employer-only ----
        // An {application} route only opens applicants the plan shows (ApplicantAccess).
        Route::middleware(['role:employer', 'applicant.visible'])->group(function () {
            Route::get('employer/dashboard', [EmployerDashboardController::class, 'index'])->name('api.employer.dashboard');

            // Business profile / registration
            Route::get('employer/profile', [EmployerProfileController::class, 'show'])->name('api.employer.profile.show');
            Route::match(['put', 'patch'], 'employer/profile', [EmployerProfileController::class, 'update'])->name('api.employer.profile.update');
            Route::post('employer/profile/logo', [EmployerProfileController::class, 'logo'])->name('api.employer.profile.logo');

            // Jobs
            // The contact email shown on a job is proved with a code.
            Route::post('employer/contact-email/send-code', [ContactEmailController::class, 'send'])
                ->middleware('throttle:6,10,api.employer.contact-email.send')->name('api.employer.contact-email.send');
            Route::post('employer/contact-email/verify', [ContactEmailController::class, 'verify'])
                ->middleware('throttle:20,10,api.employer.contact-email.verify')->name('api.employer.contact-email.verify');

            Route::get('employer/jobs', [EmployerJobController::class, 'index'])->name('api.employer.jobs');
            Route::post('employer/jobs', [EmployerJobController::class, 'store'])->name('api.employer.jobs.store');
            // AI description drafts for the Post Job form. Declared before the
            // {job} route so the literal path is not swallowed by it.
            Route::get('employer/jobs/form-options', [EmployerJobController::class, 'formOptions'])->name('api.employer.jobs.formOptions');
            Route::get('employer/jobs/suggest-description', [EmployerJobController::class, 'suggestDescription'])
                ->middleware('throttle:20,1,api.employer.jobs.suggestDescription')->name('api.employer.jobs.suggestDescription');
            Route::get('employer/jobs/suggest-category', [EmployerJobController::class, 'suggestCategory'])
                ->middleware('throttle:60,1,api.employer.jobs.suggestCategory')->name('api.employer.jobs.suggestCategory');
            // Karigars who fit a job before it is posted: a count and the top five.
            Route::get('employer/jobs/matching-karigars', [EmployerJobController::class, 'matchingKarigars'])
                ->middleware('throttle:30,1,api.employer.jobs.matchingKarigars')->name('api.employer.jobs.matchingKarigars');
            Route::get('employer/jobs/{job}', [EmployerJobController::class, 'show'])->name('api.employer.jobs.show');
            Route::match(['put', 'patch'], 'employer/jobs/{job}', [EmployerJobController::class, 'update'])->name('api.employer.jobs.update');
            Route::post('employer/jobs/{job}/close', [EmployerJobController::class, 'close'])->name('api.employer.jobs.close');
            Route::post('employer/jobs/{job}/repost', [EmployerJobController::class, 'repost'])->name('api.employer.jobs.repost');
            Route::delete('employer/jobs/{job}', [EmployerJobController::class, 'destroy'])->name('api.employer.jobs.destroy');

            // Matched workers for a job + inviting them to apply
            Route::get('employer/jobs/{job}/matches', [EmployerJobController::class, 'matches'])->name('api.employer.jobs.matches');
            Route::post('employer/jobs/{job}/invite', [EmployerJobController::class, 'invite'])->name('api.employer.jobs.invite');

            // Applicants
            // Shortlist across every job (the app's own screen); the per-job
            // tab is the applicants list with stage=shortlisted.
            Route::get('employer/shortlisted', [EmployerApplicantController::class, 'shortlisted'])->name('api.employer.shortlisted');
            Route::get('employer/jobs/{job}/applicants', [EmployerApplicantController::class, 'index'])->name('api.employer.applicants');
            Route::get('employer/applicants/{application}', [EmployerApplicantController::class, 'show'])->name('api.employer.applicants.show');
            Route::get('employer/applicants/{application}/resume', [EmployerResumeController::class, 'download'])->name('api.employer.applicants.resume');
            Route::patch('employer/applicants/{application}/status', [EmployerApplicantController::class, 'updateStatus'])->name('api.employer.applicants.status');
            Route::post('employer/applicants/{application}/shortlist', [EmployerApplicantController::class, 'toggleShortlist'])->name('api.employer.applicants.shortlist');
            Route::post('employer/applicants/{application}/unlock', [EmployerApplicantController::class, 'unlockContact'])->name('api.employer.applicants.unlock');
            Route::post('employer/applicants/{application}/interview', [EmployerApplicantController::class, 'scheduleInterview'])->name('api.employer.applicants.interview');

            // Automated AI screening calls — ring the applicant, ask if they
            // are still interested, collect an interview time to confirm.
            Route::get('employer/applicants/{application}/screening-calls', [ScreeningController::class, 'index'])->name('api.employer.screening.index');
            Route::post('employer/applicants/{application}/screening-calls', [ScreeningController::class, 'store'])->name('api.employer.screening.store');
            Route::get('employer/screening-calls/{call}', [ScreeningController::class, 'show'])->name('api.employer.screening.show');
            Route::post('employer/screening-calls/{call}/confirm', [ScreeningController::class, 'confirm'])->name('api.employer.screening.confirm');
            Route::delete('employer/screening-calls/{call}', [ScreeningController::class, 'destroy'])->name('api.employer.screening.destroy');
            // AI call credits: balance + packs, ledger, recharge via Razorpay.
            Route::get('employer/ai-credits', [AiCreditController::class, 'index'])->name('api.employer.ai-credits');
            Route::get('employer/ai-credits/ledger', [AiCreditController::class, 'ledger'])->name('api.employer.ai-credits.ledger');
            Route::post('employer/ai-credits/packs/{pack}/checkout', [AiCreditController::class, 'checkout'])->name('api.employer.ai-credits.checkout');
            Route::post('employer/ai-credits/callback', [AiCreditController::class, 'callback'])->name('api.employer.ai-credits.callback');
            // Every AI call across the account's jobs: ?filter=upcoming|done|all
            Route::get('employer/ai-interviews', [AiInterviewController::class, 'index'])->name('api.employer.ai-interviews');
            // The account's rules for AI calls: trigger, delay, hours, days, who, daily cap, reminder call.
            Route::get('employer/ai-call-settings', [AiCallSettingsController::class, 'show'])->name('api.employer.ai-call-settings');
            Route::match(['put', 'patch'], 'employer/ai-call-settings', [AiCallSettingsController::class, 'update'])->name('api.employer.ai-call-settings.update');
            // AI picks karigars from the database for a job and invites them.
            Route::post('employer/jobs/{job}/ai-shortlist', [AiShortlistController::class, 'store'])
                ->middleware('throttle:10,60,api.employer.jobs.ai-shortlist')->name('api.employer.jobs.ai-shortlist');
            Route::delete('employer/applicants/{application}/interview', [EmployerApplicantController::class, 'cancelInterview'])->name('api.employer.applicants.interview.cancel');
            Route::post('employer/jobs/{job}/rescore', [EmployerApplicantController::class, 'rescore'])->name('api.employer.applicants.rescore');

            // Find workers
            Route::get('employer/workers', [WorkerDirectoryController::class, 'index'])->name('api.employer.workers');
            Route::get('employer/workers/{worker}', [WorkerDirectoryController::class, 'show'])->name('api.employer.workers.show');
            Route::post('employer/workers/{worker}/unlock', [WorkerDirectoryController::class, 'unlock'])->name('api.employer.workers.unlock');
            // Not interested: free, no unlock spent; undo with DELETE.
            Route::post('employer/workers/{worker}/reject', [WorkerDirectoryController::class, 'reject'])->name('api.employer.workers.reject');
            Route::delete('employer/workers/{worker}/reject', [WorkerDirectoryController::class, 'restore'])->name('api.employer.workers.restore');

            // My contacts: karigars unlocked from the database, and applicants.
            Route::get('employer/contacts/database', [ContactListController::class, 'database'])->name('api.employer.contacts.database');
            Route::get('employer/contacts/applicants', [ContactListController::class, 'applicants'])->name('api.employer.contacts.applicants');

            // Business verification (GST / PAN) — same admin toggle as worker KYC.
            Route::middleware('kyc.enabled')->group(function () {
                Route::get('employer/kyc', [EmployerKycController::class, 'show'])->name('api.employer.kyc.show');
                Route::post('employer/kyc', [EmployerKycController::class, 'store'])->middleware('throttle:20,60,api.employer.kyc.store')->name('api.employer.kyc.store');
                Route::post('employer/kyc/digilocker/gst', [KycDigilockerController::class, 'startGst'])
                    ->middleware('throttle:10,60,api.employer.kyc.digilocker.gst')->name('api.employer.kyc.digilocker.gst');
                Route::post('employer/kyc/digilocker', [KycDigilockerController::class, 'start'])
                    ->middleware('throttle:10,60,api.employer.kyc.digilocker.start')->name('api.employer.kyc.digilocker.start');
                Route::get('employer/kyc/digilocker/{reference}', [KycDigilockerController::class, 'status'])->name('api.employer.kyc.digilocker.status');
            });

            // Reviews — received from workers + rate a hired worker
            Route::get('employer/reviews', [EmployerReviewController::class, 'received'])->name('api.employer.reviews');
            Route::post('employer/applicants/{application}/review', [EmployerReviewController::class, 'store'])->name('api.employer.reviews.store');

            // Plans — catalogue (job + database plans), Razorpay checkout hand-off
            Route::get('employer/plans', [BillingController::class, 'index'])->name('api.employer.plans');
            Route::get('employer/orders', [BillingController::class, 'orders'])->name('api.employer.orders');
            Route::post('employer/plans/callback', [BillingController::class, 'callback'])->name('api.employer.plans.callback');
            Route::post('employer/plans/{plan}/subscribe', [BillingController::class, 'subscribe'])->name('api.employer.plans.subscribe');
            Route::get('employer/invoices/{invoice}', [EmployerInvoiceController::class, 'show'])->name('api.employer.invoices.show');
            Route::get('employer/invoices/{invoice}/pdf', [EmployerInvoiceController::class, 'pdf'])->name('api.employer.invoices.pdf');

            // Team members (owner only)
            Route::get('employer/team', [EmployerTeamController::class, 'index'])->name('api.employer.team');
            Route::post('employer/team', [EmployerTeamController::class, 'store'])->name('api.employer.team.store');
            Route::patch('employer/team/{member}', [EmployerTeamController::class, 'update'])->name('api.employer.team.update');
            Route::delete('employer/team/{member}', [EmployerTeamController::class, 'destroy'])->name('api.employer.team.destroy');
        });
    });
});
