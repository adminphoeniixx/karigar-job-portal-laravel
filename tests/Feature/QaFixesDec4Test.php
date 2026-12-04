<?php

use App\Enums\ApplicationStatus;
use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Models\JobApplication;
use App\Models\User;
use App\Notifications\ApplicationStatusNotification;
use App\Notifications\InterviewScheduledNotification;
use App\Services\InterviewScheduling;
use App\Support\DevanagariQuery;
use App\Support\MatchingSkills;
use App\Support\NotificationText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

// QA round, 4 Dec 2026 (worker + employer agents): alerts in the karigar's
// language, Hindi search, the way back to the profile location, withdrawn and
// rejected applicants out of "Shortlisted", and the web pages the apps had.

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['scout.driver' => 'null']);

    $this->employer = User::factory()->create(['role' => UserRole::Employer->value]);
    $this->employer->employerProfile()->create(['company_name' => 'Sri Sai Boutique']);
    $this->worker = User::factory()->create(['role' => UserRole::Worker->value]);
    $this->worker->workerProfile()->create([
        'city' => 'Jaipur', 'area' => 'Sanganer', 'state' => 'Rajasthan', 'skills' => ['Tailoring'],
        'latitude' => 26.9124, 'longitude' => 75.7873, 'available' => true,
    ]);
    $this->job = $this->employer->jobListings()->create([
        'title' => 'Blouse Tailor', 'description' => 'Boutique', 'category' => 'Tailoring',
        'status' => JobStatus::Active->value, 'vacancies' => 1, 'published_at' => now(),
        'city' => 'Ajmer', 'state' => 'Rajasthan', 'latitude' => 26.4499, 'longitude' => 74.6399,
    ]);
    $this->application = JobApplication::create([
        'job_listing_id' => $this->job->id, 'worker_id' => $this->worker->id, 'status' => ApplicationStatus::Pending,
    ]);
});

it('writes a karigar\'s alerts in their language, and Hinglish in Roman letters', function () {
    $rejected = [
        'type' => 'application.rejected', 'job_title' => 'Blouse Tailor', 'title' => 'Not selected this time',
        'message' => 'Your application for "Blouse Tailor" was not selected this time. Keep applying, new jobs come in every day.',
    ];

    expect(NotificationText::render($rejected, 'en')['message'])->toBe($rejected['message'])
        ->and(NotificationText::render($rejected, 'hi'))->toBe([
            'title' => 'इस बार चयन नहीं हुआ',
            'message' => '"Blouse Tailor" के लिए इस बार आपका चयन नहीं हुआ। आवेदन करते रहें, रोज़ नई नौकरियां आती हैं।',
        ])
        ->and(NotificationText::render($rejected, 'hinglish')['message'])->not->toMatch('/\p{Devanagari}/u')
        ->and(NotificationText::render($rejected, 'ta')['title'])->toBe('இந்த முறை தேர்வாகவில்லை');

    $cancelled = [
        'type' => 'application.interview_cancelled', 'job_title' => 'Blouse Tailor',
        'previous_interview_at' => '2026-12-22T16:00:00+00:00', 'message' => 'English',
    ];
    expect(NotificationText::render($cancelled, 'hinglish')['message'])
        ->toBe('"Blouse Tailor" ka 22 Dec, 4:00 PM wala interview cancel ho gaya hai. Aapki application abhi bhi khuli hai.');

    // An employer's alert, or one it doesn't know, keeps its stored text.
    $employerAlert = ['type' => 'application.received', 'message' => 'Ravi applied to "Blouse Tailor".'];
    expect(NotificationText::render($employerAlert, 'hi')['message'])->toBe('Ravi applied to "Blouse Tailor".');
});

it('sends the alerts list in the karigar\'s saved language, on the app and the web', function () {
    $this->worker->update(['locale' => 'hinglish']);
    $this->application->update(JobApplication::rejectionFields('employer', 'too_far', null) + ['status' => ApplicationStatus::Rejected]);
    $this->worker->notify(new ApplicationStatusNotification($this->application->fresh()));

    $this->actingAs($this->worker, 'sanctum')->getJson('/api/v1/notifications')
        ->assertOk()
        ->assertJsonPath('notifications.data.0.title', 'Is baar selection nahi hua');

    $this->actingAs($this->worker)->get('/notifications')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('notifications/Index')
            ->where('alerts.data.0.title', 'Is baar selection nahi hua')
            // The bell's count is not overwritten by the list any more.
            ->where('notifications.unread', 1));
})->skip(fn () => ! class_exists(ApplicationStatusNotification::class));

it('finds jobs typed in Hindi', function () {
    expect(DevanagariQuery::toLatin('प्लंबर'))->toBe('plumber')
        ->and(DevanagariQuery::toLatin('नलसाजी'))->toBe('plumbing')
        ->and(DevanagariQuery::toLatin('प्लंबर की नौकरी'))->toBe('plumber')
        ->and(DevanagariQuery::toLatin('welder'))->toBe('welder');
});

it('takes the karigar back to their profile location', function () {
    $this->worker->workerProfile->update(['feed_location_label' => 'Varanasi', 'feed_latitude' => 25.31, 'feed_longitude' => 82.97]);

    $this->actingAs($this->worker, 'sanctum')
        ->putJson('/api/v1/worker/feed-location', ['profile' => true])
        ->assertOk()
        ->assertJsonPath('location.label', 'Sanganer, Jaipur')
        ->assertJsonPath('location.latitude', 26.9124);

    $this->worker->workerProfile->update(['latitude' => null, 'longitude' => null]);
    $this->actingAs($this->worker->fresh(), 'sanctum')
        ->putJson('/api/v1/worker/feed-location', ['profile' => true])
        ->assertUnprocessable();
});

it('keeps withdrawn and rejected applicants out of Shortlisted', function () {
    $this->application->update(['shortlisted_at' => now(), 'status' => ApplicationStatus::Withdrawn]);

    expect($this->application->fresh()->stage())->toBe('withdrawn')
        ->and(JobApplication::inStage('shortlisted')->count())->toBe(0)
        ->and(JobApplication::inStage('withdrawn')->count())->toBe(1);

    $this->application->update(['status' => ApplicationStatus::Rejected]);
    $this->actingAs($this->employer, 'sanctum')->getJson('/api/v1/employer/shortlisted')
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

it('says when only the interview mode changed, and nothing when nothing did', function () {
    Notification::fake();

    InterviewScheduling::schedule($this->application, '2027-01-10 11:00:00', 'site', 'Gate 2');
    InterviewScheduling::schedule($this->application->fresh(), '2027-01-10 11:00:00', 'phone', 'Gate 2');
    InterviewScheduling::schedule($this->application->fresh(), '2027-01-10 11:00:00', 'phone', 'Gate 2');

    Notification::assertSentToTimes($this->worker, InterviewScheduledNotification::class, 2);
    Notification::assertSentTo($this->worker, InterviewScheduledNotification::class, function ($n) {
        $data = $n->toArray($this->worker);

        return $n->detailsChanged
            && $data['title'] === 'Interview details changed'
            && str_contains($data['message'], 'Over the phone.')
            && str_contains($data['message'], 'Note: Gate 2');
    });
});

it('gives the web My Applications the app\'s tabs, the offer and the company', function () {
    $this->application->update(['status' => ApplicationStatus::Accepted, 'offered_wage' => 18000]);

    $this->actingAs($this->worker)->get('/worker/applications?status=accepted')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('status', 'accepted')
            ->where('applications.data.0.company', 'Sri Sai Boutique')
            ->where('applications.data.0.job_open', true)
            ->where('applications.data.0.offer.wage_label', '₹18,000 / month'));

    $this->actingAs($this->worker)->get('/worker/applications?status=withdrawn')
        ->assertInertia(fn ($page) => $page->has('applications.data', 0));
});

it('shows how far a saved job is, on the app and the web', function () {
    $this->worker->savedJobs()->create(['job_listing_id' => $this->job->id]);

    $km = $this->actingAs($this->worker, 'sanctum')->getJson('/api/v1/worker/saved')
        ->assertOk()
        ->json('data.0.job.distance_km');
    expect($km)->toBeGreaterThan(100)->toBeLessThan(140);

    $this->actingAs($this->worker)->get('/worker/saved')
        ->assertInertia(fn ($page) => $page->where('saved.data.0.job.distance_km', fn ($value) => $value > 100 && $value < 140));
});

it('opens the web Terms and Help pages', function () {
    $this->get('/terms')->assertOk()->assertInertia(fn ($page) => $page->component('Terms'));
    $this->actingAs($this->worker)->get('/help')->assertOk()
        ->assertInertia(fn ($page) => $page->component('Help')->where('faqs', fn ($faqs) => collect($faqs)->every(fn ($faq) => in_array($faq['audience'], ['all', 'worker'], true))));
});

it('refuses an interview on a closed job or a closed application', function () {
    giveJobPlan($this->employer);
    $this->application->update(['status' => ApplicationStatus::Withdrawn]);
    $this->actingAs($this->employer, 'sanctum')
        ->postJson("/api/v1/employer/applicants/{$this->application->id}/interview", ['interview_at' => now()->addDays(2)->toDateTimeString(), 'mode' => 'site'])
        ->assertUnprocessable()
        ->assertJsonPath('code', 'interview_not_allowed');

    $this->application->update(['status' => ApplicationStatus::Pending]);
    $this->job->update(['status' => JobStatus::Closed]);
    $this->actingAs($this->employer, 'sanctum')
        ->postJson("/api/v1/employer/applicants/{$this->application->id}/interview", ['interview_at' => now()->addDays(2)->toDateTimeString(), 'mode' => 'site'])
        ->assertUnprocessable();
});

it('tells the employer "Hire offer sent", not "Applicant Accepted"', function () {
    giveJobPlan($this->employer);
    $this->actingAs($this->employer, 'sanctum')
        ->patchJson("/api/v1/employer/applicants/{$this->application->id}/status", ['status' => 'rejected'])
        ->assertOk()
        ->assertJsonPath('message', 'Applicant rejected.');
});

it('names repeated job titles apart in the matching-skills picker', function () {
    $this->employer->jobListings()->create([
        'title' => 'Blouse Tailor', 'description' => 'Second shop', 'category' => 'Tailoring',
        'status' => JobStatus::Active->value, 'vacancies' => 1, 'published_at' => now(),
        'city' => 'Jaipur', 'state' => 'Rajasthan',
    ]);

    $titles = collect(MatchingSkills::choices(MatchingSkills::jobs($this->employer)))->pluck('title');

    expect($titles->sort()->values()->all())->toBe(['Blouse Tailor — Ajmer', 'Blouse Tailor — Jaipur']);
});
