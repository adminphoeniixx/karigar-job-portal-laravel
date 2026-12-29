<?php

use App\Http\Controllers\Admin\AdminProfileController;
use App\Http\Controllers\Admin\AdminRoleController;
use App\Http\Controllers\Admin\AdminTeamController;
use App\Http\Controllers\Admin\AiCreditController as AdminAiCreditController;
use App\Http\Controllers\Admin\ApiHitController as AdminApiHitController;
use App\Http\Controllers\Admin\BillingController as AdminBillingController;
use App\Http\Controllers\Admin\CategoryController as AdminCategoryController;
use App\Http\Controllers\Admin\CityGrowthController as AdminCityGrowthController;
use App\Http\Controllers\Admin\CouponController as AdminCouponController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\DirectoryController as AdminDirectoryController;
use App\Http\Controllers\Admin\EmailTemplateController as AdminEmailTemplateController;
use App\Http\Controllers\Admin\EmployerProfileController as AdminEmployerProfileController;
use App\Http\Controllers\Admin\EscrowController as AdminEscrowController;
use App\Http\Controllers\Admin\JobModerationController as AdminJobModerationController;
use App\Http\Controllers\Admin\KycController as AdminKycController;
use App\Http\Controllers\Admin\PlanController as AdminPlanController;
use App\Http\Controllers\Admin\PushNotificationController as AdminPushNotificationController;
use App\Http\Controllers\Admin\ReportController as AdminReportController;
use App\Http\Controllers\Admin\SecurityController as AdminSecurityController;
use App\Http\Controllers\Admin\SettingController as AdminSettingController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Admin\VerificationCallController as AdminVerificationCallController;
use App\Http\Controllers\Auth\PhoneOtpController;
use App\Http\Controllers\Auth\RoleAuthController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeleteAccountController;
use App\Http\Controllers\Employer\AiCallSettingsController;
use App\Http\Controllers\Employer\AiCreditController;
use App\Http\Controllers\Employer\AiInterviewController;
use App\Http\Controllers\Employer\AiShortlistController;
use App\Http\Controllers\Employer\ApplicantController;
use App\Http\Controllers\Employer\ContactEmailController;
use App\Http\Controllers\Employer\ContactListController;
use App\Http\Controllers\Employer\EscrowController;
use App\Http\Controllers\Employer\JobInviteController as EmployerJobInviteController;
use App\Http\Controllers\Employer\ScreeningController;
use App\Http\Controllers\Employer\SetupController as EmployerSetupController;
use App\Http\Controllers\Employer\TeamController;
use App\Http\Controllers\Employer\WorkerDirectoryController;
use App\Http\Controllers\EmployerProfileController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\JobApplicationController;
use App\Http\Controllers\JobBrowseController;
use App\Http\Controllers\JobListingController;
use App\Http\Controllers\KycController;
use App\Http\Controllers\KycDigilockerController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\MapPinController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PricingController;
use App\Http\Controllers\PrivacyController;
use App\Http\Controllers\RazorpayWebhookController;
use App\Http\Controllers\ResumeBuilderController;
use App\Http\Controllers\ResumeController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\ReviewsReceivedController;
use App\Http\Controllers\SavedJobController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\TermsController;
use App\Http\Controllers\Worker\FeedLocationController as WorkerFeedLocationController;
use App\Http\Controllers\Worker\JobController as WorkerJobController;
use App\Http\Controllers\Worker\SetupController as WorkerSetupController;
use App\Http\Controllers\WorkerProfileController;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

// Legal. Public and unauthenticated on purpose — someone deciding whether to
// sign up must be able to read this first.
Route::get('privacy', PrivacyController::class)->name('privacy');
Route::get('terms', TermsController::class)->name('terms');
// Help & Support: FAQs and contact channels, as in the apps.
Route::get('help', HelpController::class)->name('help');

// The employer price list, public so a visitor can see what it costs before signing up.
Route::get('pricing', PricingController::class)->name('pricing');

// App-store requirement: a deletion route reachable without signing in, for
// someone who has lost access to the number their account is tied to.
Route::get('delete-account', DeleteAccountController::class)->name('delete-account');

// Public job browsing
Route::get('jobs', [JobBrowseController::class, 'index'])->name('jobs.browse');
Route::get('jobs/{job}', [JobBrowseController::class, 'show'])->name('jobs.show');

// A company's public page: its profile and open jobs.
Route::get('companies/{company}', [CompanyController::class, 'show'])->name('companies.show');

// Language switch (works for guests and authenticated users)
Route::post('locale', [LocaleController::class, 'update'])->name('locale.update');

// Where DigiLocker sends the user back after sharing their Aadhaar. Public:
// the apps' in-app browser carries no session; the reference finds the attempt.
// `callback` is our own MeriPehchaan sign-in (must match the Call Back URL on
// API Setu); it finishes the sign-in and moves on to `return`.
Route::get('kyc/digilocker/callback', [KycDigilockerController::class, 'callback'])
    ->middleware('throttle:30,1,kyc.digilocker.callback')->name('kyc.digilocker.callback');
Route::get('kyc/digilocker/return/{reference}', [KycDigilockerController::class, 'return'])
    ->middleware('throttle:30,1,kyc.digilocker.return')->name('kyc.digilocker.return');

// Separate, role-specific login & register URLs (post to shared Fortify endpoints)
Route::middleware('guest')->group(function () {
    Route::get('{role}/login', [RoleAuthController::class, 'login'])
        ->whereIn('role', ['worker', 'employer', 'admin'])
        ->name('role.login');
    Route::get('{role}/register', [RoleAuthController::class, 'register'])
        ->whereIn('role', ['worker', 'employer'])
        ->name('role.register');

    // Mobile-number + OTP login/registration (MSG91)
    Route::get('{role}/otp-login', [PhoneOtpController::class, 'show'])
        ->whereIn('role', ['worker', 'employer'])
        ->name('otp.show');
    Route::post('otp/send', [PhoneOtpController::class, 'send'])->name('otp.send');
    Route::post('{role}/otp/verify', [PhoneOtpController::class, 'verify'])
        ->whereIn('role', ['worker', 'employer'])
        ->name('otp.verify');
});

Route::middleware(['auth', 'verified', 'admin.two_factor'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
});

Route::middleware(['auth'])->group(function () {
    // Worker profile
    Route::middleware('role:worker')->group(function () {
        // Sign-up wizard, as in the karigar app (QA 17 Dec 2026).
        Route::get('worker/setup', [WorkerSetupController::class, 'show'])->name('worker.setup');
        Route::post('worker/setup', [WorkerSetupController::class, 'store'])->name('worker.setup.store');
        // Where the job feed looks around: a picked place, or back to the profile.
        Route::get('worker/places', [WorkerFeedLocationController::class, 'places'])->middleware('throttle:30,1,webPlaces')->name('worker.places');
        Route::put('worker/feed-location', [WorkerFeedLocationController::class, 'update'])->name('worker.feed-location.update');
        Route::delete('worker/feed-location', [WorkerFeedLocationController::class, 'destroy'])->name('worker.feed-location.destroy');
        Route::get('worker/profile', [WorkerProfileController::class, 'edit'])->name('worker.profile.edit');
        Route::patch('worker/profile', [WorkerProfileController::class, 'update'])->name('worker.profile.update');
        Route::patch('worker/availability', [WorkerProfileController::class, 'availability'])->name('worker.availability');
    });

    // Employer profile
    Route::middleware('role:employer')->group(function () {
        // Sign-up's "Set up your profile", as in the app (QA 17 Dec 2026).
        Route::get('employer/setup', [EmployerSetupController::class, 'show'])->name('employer.setup');
        Route::post('employer/setup', [EmployerSetupController::class, 'store'])->name('employer.setup.store');
        Route::get('employer/profile', [EmployerProfileController::class, 'edit'])->name('employer.profile.edit');
        Route::patch('employer/profile', [EmployerProfileController::class, 'update'])->name('employer.profile.update');
    });

    // Where a form's map pin goes for the city and address typed (job form,
    // both profiles).
    Route::get('map-pin', MapPinController::class)->middleware('throttle:60,1,mapPin')->name('mapPin');

    // KYC (any authenticated user) — hidden entirely when admin turns
    // verification off in Settings.
    Route::middleware('kyc.enabled')->group(function () {
        Route::get('kyc', [KycController::class, 'show'])->name('kyc.show');
        Route::post('kyc', [KycController::class, 'store'])->middleware('throttle:20,60,kyc.store')->name('kyc.store');
        Route::post('kyc/digilocker/gst', [KycDigilockerController::class, 'startGst'])
            ->middleware('throttle:10,60,kyc.digilocker.gst')->name('kyc.digilocker.gst');
        Route::post('kyc/digilocker', [KycDigilockerController::class, 'start'])
            ->middleware('throttle:10,60,kyc.digilocker.start')->name('kyc.digilocker.start');
    });

    // Notifications (any authenticated user)
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/{id}/read', [NotificationController::class, 'markRead'])->name('notifications.read');
    Route::post('notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.readAll');

    // Messages — employer ↔ worker chat threads (same rules as the app API)
    Route::get('messages', [MessageController::class, 'index'])->name('messages.index');
    Route::post('messages', [MessageController::class, 'store'])->name('messages.store');
    Route::get('messages/{conversation}', [MessageController::class, 'show'])->name('messages.show');
    Route::post('messages/{conversation}', [MessageController::class, 'send'])->name('messages.send');

    // Reviews (either party of an accepted application)
    Route::post('applications/{application}/review', [ReviewController::class, 'store'])->name('reviews.store');
    // Reviews this account received, as the apps list them.
    Route::get('reviews', ReviewsReceivedController::class)->name('reviews.received');

    // Worker: applying to jobs, saved jobs
    Route::middleware('role:worker')->group(function () {
        // In-app (sidebar) job browsing for logged-in workers.
        Route::get('worker/jobs', [WorkerJobController::class, 'index'])->name('worker.jobs.index');
        Route::get('worker/jobs/{job}', [WorkerJobController::class, 'show'])->name('worker.jobs.show');

        Route::get('worker/applications', [JobApplicationController::class, 'index'])->name('applications.index');
        Route::post('jobs/{job}/apply', [JobApplicationController::class, 'store'])->name('applications.store');
        Route::delete('applications/{application}', [JobApplicationController::class, 'withdraw'])->name('applications.withdraw');

        Route::get('worker/saved', [SavedJobController::class, 'index'])->name('saved.index');
        Route::post('jobs/{job}/save', [SavedJobController::class, 'toggle'])->name('saved.toggle');

        // Resume: the AI matcher reads it when scoring new applications.
        Route::get('worker/resume', [ResumeController::class, 'show'])->name('worker.resume.show');
        Route::post('worker/resume', [ResumeController::class, 'store'])->name('worker.resume.store');
        Route::delete('worker/resume', [ResumeController::class, 'destroy'])->name('worker.resume.destroy');

        // AI resume builder: fill a form, get an AI draft, save it as the resume PDF.
        Route::get('worker/resume/builder', [ResumeBuilderController::class, 'edit'])->name('worker.resume.builder');
        Route::post('worker/resume/builder/draft', [ResumeBuilderController::class, 'draft'])
            ->middleware('throttle:10,1,worker.resume.builder.draft')->name('worker.resume.builder.draft');
        Route::post('worker/resume/builder/preview', [ResumeBuilderController::class, 'preview'])
            ->middleware('throttle:60,1,worker.resume.builder.preview')->name('worker.resume.builder.preview');
        Route::post('worker/resume/builder', [ResumeBuilderController::class, 'store'])->name('worker.resume.builder.store');
    });

    // Employer job management. An {application} route only opens applicants
    // the employer's plan shows it (ApplicantAccess).
    Route::middleware(['role:employer', 'applicant.visible'])->group(function () {
        Route::get('employer/jobs', [JobListingController::class, 'index'])->name('jobs.index');
        // The form is open to every employer, as in the app: a draft is always
        // saved, and store() asks JobPostingGate (plan, post limit, the free
        // first post) only when the job goes live.
        Route::get('employer/jobs/create', [JobListingController::class, 'create'])->name('jobs.create');
        Route::post('employer/jobs', [JobListingController::class, 'store'])->name('jobs.store');
        // AI description drafts for the job form (create + edit). Throttled
        // because every call reaches the LLM the first time it is asked.
        Route::get('employer/jobs/suggest-description', [JobListingController::class, 'suggestDescription'])
            ->middleware('throttle:20,1,jobs.suggestDescription')
            ->name('jobs.suggestDescription');
        // The category and skills a job title suggests.
        Route::get('employer/jobs/suggest-category', [JobListingController::class, 'suggestCategory'])
            ->middleware('throttle:60,1,jobs.suggestCategory')
            ->name('jobs.suggestCategory');
        // Karigars who fit the job so far: the job form's review step.
        Route::get('employer/jobs/matching-karigars', [JobListingController::class, 'matchingKarigars'])
            ->middleware('throttle:30,1,jobs.matchingKarigars')
            ->name('jobs.matchingKarigars');

        // The job form's contact email, proved with a code (as in the app).
        Route::post('employer/contact-email/send-code', [ContactEmailController::class, 'send'])
            ->middleware('throttle:6,10,employer.contact-email.send')
            ->name('employer.contact-email.send');
        Route::post('employer/contact-email/verify', [ContactEmailController::class, 'verify'])
            ->middleware('throttle:20,10,employer.contact-email.verify')
            ->name('employer.contact-email.verify');

        Route::get('employer/jobs/{job}/edit', [JobListingController::class, 'edit'])->name('jobs.edit');
        Route::patch('employer/jobs/{job}', [JobListingController::class, 'update'])->name('jobs.update');
        Route::delete('employer/jobs/{job}', [JobListingController::class, 'destroy'])->name('jobs.destroy');
        Route::post('employer/jobs/{job}/repost', [JobListingController::class, 'repost'])->name('jobs.repost');
        Route::post('employer/jobs/{job}/close', [JobListingController::class, 'close'])->name('jobs.close');
        // Matched karigars for a job, and "Invite to apply" (also from a karigar's profile).
        Route::get('employer/jobs/{job}/matches', [EmployerJobInviteController::class, 'matches'])->name('jobs.matches');
        Route::post('employer/jobs/{job}/invite', [EmployerJobInviteController::class, 'store'])->name('jobs.invite');

        // Applicants for a job
        Route::get('employer/jobs/{job}/applicants', [ApplicantController::class, 'index'])->name('applicants.index');
        Route::get('employer/applications/{application}/resume', [ResumeController::class, 'download'])->name('applicants.resume');
        Route::post('employer/jobs/{job}/rescore', [ApplicantController::class, 'rescore'])->name('applicants.rescore');
        Route::patch('employer/applications/{application}', [ApplicantController::class, 'updateStatus'])->name('applicants.status');

        // Automated AI screening calls — ring the applicant, then confirm the
        // interview slot they offered.
        Route::post('employer/applications/{application}/screening-call', [ScreeningController::class, 'store'])->name('screening.store');
        Route::post('employer/screening-calls/{call}/confirm', [ScreeningController::class, 'confirm'])->name('screening.confirm');
        Route::delete('employer/screening-calls/{call}', [ScreeningController::class, 'destroy'])->name('screening.destroy');
        Route::get('employer/screening-calls/{call}/conversation', [ScreeningController::class, 'conversation'])->name('screening.conversation');
        Route::get('employer/ai-interviews', [AiInterviewController::class, 'index'])->name('employer.ai-interviews');
        Route::get('employer/ai-call-settings', [AiCallSettingsController::class, 'edit'])->name('employer.ai-call-settings');
        Route::patch('employer/ai-call-settings', [AiCallSettingsController::class, 'update'])->name('employer.ai-call-settings.update');
        Route::post('employer/jobs/{job}/ai-shortlist', [AiShortlistController::class, 'store'])
            ->middleware('throttle:10,60,employer.jobs.ai-shortlist')->name('employer.jobs.ai-shortlist');

        // Shortlist
        Route::get('employer/shortlisted', [ApplicantController::class, 'shortlisted'])->name('applicants.shortlisted');
        Route::post('employer/applications/{application}/shortlist', [ApplicantController::class, 'toggleShortlist'])->name('applicants.shortlist');
        Route::post('employer/applications/{application}/interview', [ApplicantController::class, 'scheduleInterview'])->name('applicants.interview');
        Route::delete('employer/applications/{application}/interview', [ApplicantController::class, 'cancelInterview'])->name('applicants.interview.cancel');

        // Escrow payments (employer funds → holds → releases to worker)
        Route::post('employer/applications/{application}/escrow', [EscrowController::class, 'fund'])->name('escrow.fund');
        Route::post('employer/escrows/{escrow}/callback', [EscrowController::class, 'callback'])->name('escrow.callback');
        Route::post('employer/escrows/{escrow}/release', [EscrowController::class, 'release'])->name('escrow.release');

        // Team role management (owner only)
        Route::get('employer/team', [TeamController::class, 'index'])->name('team.index');
        Route::post('employer/team', [TeamController::class, 'store'])->name('team.store');
        Route::patch('employer/team/{member}', [TeamController::class, 'update'])->name('team.update');
        Route::delete('employer/team/{member}', [TeamController::class, 'destroy'])->name('team.destroy');

        // Worker directory (Typesense)
        Route::get('employer/workers', [WorkerDirectoryController::class, 'index'])->name('workers.index');
        // My contacts: karigars unlocked from the database, and applicants (before {worker}).
        Route::get('employer/workers/contacts', [ContactListController::class, 'database'])->name('workers.contacts');
        Route::get('employer/workers/contacts/applicants', [ContactListController::class, 'applicants'])->name('workers.contacts.applicants');
        Route::get('employer/workers/{worker}', [WorkerDirectoryController::class, 'show'])->name('workers.show');
        Route::post('employer/workers/{worker}/unlock', [WorkerDirectoryController::class, 'unlock'])->name('workers.unlock');
        Route::post('employer/workers/{worker}/reject', [WorkerDirectoryController::class, 'reject'])->name('workers.reject');
        Route::delete('employer/workers/{worker}/reject', [WorkerDirectoryController::class, 'restore'])->name('workers.restore');

        // AI call credits: balance, recharge packs and the ledger.
        Route::get('employer/ai-credits', [AiCreditController::class, 'index'])->name('employer.ai-credits');
        Route::post('employer/ai-credits/packs/{pack}/checkout', [AiCreditController::class, 'checkout'])->name('employer.ai-credits.checkout');
        Route::post('employer/ai-credits/callback', [AiCreditController::class, 'callback'])->name('employer.ai-credits.callback');

        // Subscriptions
        Route::get('subscription', [SubscriptionController::class, 'pricing'])->name('subscription.pricing');
        Route::post('subscription/{plan}/subscribe', [SubscriptionController::class, 'subscribe'])->name('subscription.subscribe');
        Route::post('subscription/callback', [SubscriptionController::class, 'callback'])->name('subscription.callback');
        Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
        Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');
        // Links in invoice emails sent before invoices had their own table.
        Route::get('subscription/{subscription}/invoice', [InvoiceController::class, 'legacy'])->name('subscription.invoice');
        Route::get('subscription/{subscription}/invoice.pdf', [InvoiceController::class, 'legacy'])->name('subscription.invoice.pdf');
    });
});

// Razorpay webhook (no auth, CSRF-excluded)
Route::post('razorpay/webhook', [RazorpayWebhookController::class, 'handle'])->name('razorpay.webhook');

// Admin area
Route::middleware(['auth', 'role:admin', 'admin.two_factor', 'admin.access'])->prefix('admin')->name('admin.')->group(function () {
    // Overview / analytics
    Route::get('overview', [AdminDashboardController::class, 'index'])->name('overview');

    // Separate employer / karigar directories (location-filterable)
    Route::get('employers', [AdminDirectoryController::class, 'employers'])->name('employers.index');
    // The admin edits an employer's business profile (QA 17 Dec 2026).
    Route::post('employers/{user}/profile', [AdminEmployerProfileController::class, 'update'])->name('employers.profile.update');
    Route::get('karigars', [AdminDirectoryController::class, 'karigars'])->name('karigars.index');
    // The full profile of one karigar or employer, for admins (26 Dec 2026).
    Route::get('karigars/{user}/resume', [AdminDirectoryController::class, 'resume'])->name('karigars.resume');
    Route::get('karigars/{user}', [AdminProfileController::class, 'karigar'])->name('karigars.show');
    Route::get('employers/{user}', [AdminProfileController::class, 'employer'])->name('employers.show');

    // Reports with data filters + CSV export
    Route::get('reports', [AdminReportController::class, 'index'])->name('reports.index');
    Route::get('reports/export', [AdminReportController::class, 'export'])->name('reports.export');

    // Cities with karigars enough to run job post ads (29 Dec 2026).
    Route::get('city-growth', [AdminCityGrowthController::class, 'index'])->name('city-growth.index');
    Route::post('city-growth/target', [AdminCityGrowthController::class, 'target'])->name('city-growth.target');
    Route::post('city-growth/ad', [AdminCityGrowthController::class, 'ad'])->name('city-growth.ad');

    // How often each API is called, and callers stuck in a loop.
    Route::get('api-hits', [AdminApiHitController::class, 'index'])->name('api-hits.index');

    // What the security checks stopped: unsafe uploads, OTP blocks, 429s.
    Route::get('security', [AdminSecurityController::class, 'index'])->name('security.index');

    // User management (suspend / reinstate)
    Route::get('users', [AdminUserController::class, 'index'])->name('users.index');
    Route::post('users/{user}/suspend', [AdminUserController::class, 'suspend'])->name('users.suspend');
    Route::post('users/{user}/unsuspend', [AdminUserController::class, 'unsuspend'])->name('users.unsuspend');
    Route::post('users/{user}/quota', [AdminUserController::class, 'updateQuota'])->name('users.quota');
    Route::delete('users/{user}', [AdminUserController::class, 'destroy'])->name('users.destroy');

    // AI call credits: rate, packs, every employer's ledger, manual adjust.
    Route::get('ai-credits', [AdminAiCreditController::class, 'index'])->name('ai-credits.index');
    Route::patch('ai-credits/settings', [AdminAiCreditController::class, 'updateSettings'])->name('ai-credits.settings');
    Route::post('ai-credits/packs', [AdminAiCreditController::class, 'storePack'])->name('ai-credits.packs.store');
    Route::patch('ai-credits/packs/{pack}', [AdminAiCreditController::class, 'updatePack'])->name('ai-credits.packs.update');
    Route::delete('ai-credits/packs/{pack}', [AdminAiCreditController::class, 'destroyPack'])->name('ai-credits.packs.destroy');
    Route::post('ai-credits/adjust', [AdminAiCreditController::class, 'adjust'])->name('ai-credits.adjust');
    // AI calls that explain KYC to accounts that have not done it.
    Route::get('verification-calls', [AdminVerificationCallController::class, 'index'])->name('verification-calls.index');
    Route::get('verification-calls/calls/{call}/recording', [AdminVerificationCallController::class, 'recording'])->name('verification-calls.recording');
    Route::get('verification-calls/board', [AdminVerificationCallController::class, 'board'])->name('verification-calls.board');
    Route::get('verification-calls/{user}/history', [AdminVerificationCallController::class, 'history'])->whereNumber('user')->name('verification-calls.history');
    Route::post('verification-calls/report', [AdminVerificationCallController::class, 'report'])->middleware('throttle:6,1,kyc-call-report')->name('verification-calls.report');
    Route::post('verification-calls/{user}', [AdminVerificationCallController::class, 'store'])->name('verification-calls.store');
    // Timing and retries for the automatic calls, and cancelling a call that is still booked.
    Route::patch('verification-calls/settings', [AdminVerificationCallController::class, 'updateSettings'])->name('verification-calls.settings');
    Route::post('verification-calls/calls/{call}/cancel', [AdminVerificationCallController::class, 'cancel'])->name('verification-calls.cancel');

    // Subscription plans & limits (incl. worker-database contact quota)
    Route::get('plans', [AdminPlanController::class, 'index'])->name('plans.index');
    Route::post('plans', [AdminPlanController::class, 'store'])->name('plans.store');
    Route::put('plans/page', [AdminPlanController::class, 'updatePage'])->name('plans.page');
    Route::patch('plans/{plan}', [AdminPlanController::class, 'update'])->name('plans.update');
    Route::delete('plans/{plan}', [AdminPlanController::class, 'destroy'])->name('plans.destroy');

    // Billing (26 Dec 2026): every subscription, every payment and its invoice, and the GST list.
    Route::get('subscriptions', [AdminBillingController::class, 'subscriptions'])->name('subscriptions.index');
    Route::get('transactions', [AdminBillingController::class, 'transactions'])->name('transactions.index');
    Route::get('transactions/{invoice}/pdf', [AdminBillingController::class, 'invoicePdf'])->name('transactions.pdf');
    Route::post('transactions/{invoice}/send', [AdminBillingController::class, 'sendInvoice'])->name('transactions.send');
    Route::get('tax', [AdminBillingController::class, 'tax'])->name('tax.index');
    Route::get('tax/export', [AdminBillingController::class, 'exportTax'])->name('tax.export');

    // Job moderation
    Route::get('jobs', [AdminJobModerationController::class, 'index'])->name('jobs.index');
    Route::post('jobs/{job}/toggle', [AdminJobModerationController::class, 'toggle'])->name('jobs.toggle');
    Route::post('jobs/{job}/approve', [AdminJobModerationController::class, 'approve'])->name('jobs.approve');
    Route::post('jobs/{job}/reject', [AdminJobModerationController::class, 'reject'])->name('jobs.reject');

    // Escrow oversight & payouts
    Route::get('escrows', [AdminEscrowController::class, 'index'])->name('escrows.index');
    Route::post('escrows/{escrow}/release', [AdminEscrowController::class, 'release'])->name('escrows.release');
    Route::post('escrows/{escrow}/refund', [AdminEscrowController::class, 'refund'])->name('escrows.refund');

    Route::get('kyc', [AdminKycController::class, 'index'])->name('kyc.index');
    Route::post('kyc/{kyc}/approve', [AdminKycController::class, 'approve'])->name('kyc.approve');
    Route::post('kyc/{kyc}/reject', [AdminKycController::class, 'reject'])->name('kyc.reject');
    Route::get('kyc/{kyc}/document/{type}', [AdminKycController::class, 'document'])->name('kyc.document');

    // Discount coupons for subscriptions
    Route::get('coupons', [AdminCouponController::class, 'index'])->name('coupons.index');
    Route::post('coupons', [AdminCouponController::class, 'store'])->name('coupons.store');
    Route::patch('coupons/{coupon}', [AdminCouponController::class, 'update'])->name('coupons.update');
    Route::delete('coupons/{coupon}', [AdminCouponController::class, 'destroy'])->name('coupons.destroy');

    // Email templates: the wording of automatic emails, and emails an admin adds and sends by hand.
    Route::get('email-templates', [AdminEmailTemplateController::class, 'index'])->name('email-templates.index');
    Route::post('email-templates', [AdminEmailTemplateController::class, 'store'])->name('email-templates.store');
    Route::get('email-templates/people', [AdminEmailTemplateController::class, 'people'])->name('email-templates.people');
    Route::get('email-templates/recipients', [AdminEmailTemplateController::class, 'recipients'])->name('email-templates.recipients');
    Route::patch('email-templates/{emailTemplate}', [AdminEmailTemplateController::class, 'update'])->name('email-templates.update');
    Route::delete('email-templates/{emailTemplate}', [AdminEmailTemplateController::class, 'destroy'])->name('email-templates.destroy');
    Route::post('email-templates/{emailTemplate}/send', [AdminEmailTemplateController::class, 'send'])->name('email-templates.send');
    Route::post('email-templates/{emailTemplate}/test', [AdminEmailTemplateController::class, 'test'])->name('email-templates.test');

    // Job categories (master list)
    Route::get('categories', [AdminCategoryController::class, 'index'])->name('categories.index');
    Route::post('categories', [AdminCategoryController::class, 'store'])->name('categories.store');
    Route::patch('categories/{category}', [AdminCategoryController::class, 'update'])->name('categories.update');
    Route::delete('categories/{category}', [AdminCategoryController::class, 'destroy'])->name('categories.destroy');
    // Job titles employers typed that no category lists: add one to a category, or hide it.
    Route::post('categories/custom-titles/{customJobTitle}/add', [AdminCategoryController::class, 'addCustomTitle'])->name('categories.custom-titles.add');
    Route::post('categories/custom-titles/{customJobTitle}/hide', [AdminCategoryController::class, 'hideCustomTitle'])->name('categories.custom-titles.hide');

    // Push notifications: templates, and pushes sent by hand to karigars or employers.
    Route::get('push-notifications', [AdminPushNotificationController::class, 'index'])->name('push-notifications.index');
    Route::get('push-notifications/people', [AdminPushNotificationController::class, 'people'])->name('push-notifications.people');
    Route::post('push-notifications/suggest', [AdminPushNotificationController::class, 'suggest'])->name('push-notifications.suggest');
    Route::post('push-notifications', [AdminPushNotificationController::class, 'store'])->name('push-notifications.store');
    Route::post('push-notifications/templates', [AdminPushNotificationController::class, 'storeTemplate'])->name('push-notifications.templates.store');
    Route::patch('push-notifications/templates/{template}', [AdminPushNotificationController::class, 'updateTemplate'])->name('push-notifications.templates.update');
    Route::delete('push-notifications/templates/{template}', [AdminPushNotificationController::class, 'destroyTemplate'])->name('push-notifications.templates.destroy');

    // App-wide settings (feature toggles)
    Route::get('settings', [AdminSettingController::class, 'index'])->name('settings.index');
    Route::patch('settings', [AdminSettingController::class, 'update'])->name('settings.update');
    Route::patch('settings/website', [AdminSettingController::class, 'updateWebsite'])->name('settings.website');
    Route::patch('settings/billing', [AdminSettingController::class, 'updateBilling'])->name('settings.billing');
    Route::patch('settings/apps', [AdminSettingController::class, 'updateApps'])->name('settings.apps');

    // Admin team: admin accounts, their roles and passwords (26 Dec 2026).
    Route::get('team', [AdminTeamController::class, 'index'])->name('team.index');
    Route::post('team', [AdminTeamController::class, 'store'])->name('team.store');
    Route::patch('team/{user}/role', [AdminTeamController::class, 'updateRole'])->name('team.role');
    Route::post('team/{user}/reset-link', [AdminTeamController::class, 'resetLink'])->name('team.reset-link');
    Route::post('team/{user}/reset-two-factor', [AdminTeamController::class, 'resetTwoFactor'])->name('team.reset-two-factor');
    Route::post('team/{user}/suspend', [AdminTeamController::class, 'suspend'])->name('team.suspend');
    Route::post('team/{user}/unsuspend', [AdminTeamController::class, 'unsuspend'])->name('team.unsuspend');

    // Roles and what each may view or manage.
    Route::get('roles', [AdminRoleController::class, 'index'])->name('roles.index');
    Route::post('roles', [AdminRoleController::class, 'store'])->name('roles.store');
    Route::patch('roles/{role}', [AdminRoleController::class, 'update'])->name('roles.update');
    Route::delete('roles/{role}', [AdminRoleController::class, 'destroy'])->name('roles.destroy');
});

require __DIR__.'/settings.php';
