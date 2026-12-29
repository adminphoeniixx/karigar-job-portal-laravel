<?php

use App\Enums\ScreeningCallStatus;
use App\Jobs\CheckJobSafety;
use App\Models\JobListing;
use App\Models\PersonalAccessToken;
use App\Models\ScreeningCall;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WorkerProfile;
use App\Services\Billing\PlanReminders;
use App\Services\Geocoder;
use App\Services\Screening\CallLine;
use App\Services\Screening\InterviewReminders;
use App\Services\Screening\ScreeningService;
use App\Services\Verification\VerificationCalls;
use App\Support\ApiHits;
use App\Support\CityGrowth;
use App\Support\JobModeration;
use App\Support\LocateByCity;
use App\Support\SecurityLog;
use App\Support\WageConversion;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// A job plan runs out on a date, with no event to react to, so the jobs of
// employers whose plan lapsed are taken out of search here (and put back once
// they renew, if the payment hook missed it). Search already hides them in
// the meantime; this keeps the index and its counts honest.
Artisan::command('jobs:sync-hiring', function () {
    $employers = User::whereHas('jobListings', fn ($q) => $q->active())->get();

    $employers->each(fn (User $employer) => JobListing::syncSearchFor($employer));

    $this->info("Synced the live jobs of {$employers->count()} employers with their plans.");
})->purpose('Take paused jobs out of search and put renewed ones back');

Schedule::command('jobs:sync-hiring')->hourly();

// New karigars who typed a city but dropped no pin get the city centre, so
// Find Workers can show how far away they are.
Schedule::command('karigars:locate --sync')->hourly()->withoutOverlapping();

// AI screening calls booked for a time (by the employer, or asked for outside
// calling hours) are dialled here once that time comes.
Artisan::command('screening:place-due', function (ScreeningService $screening) {
    $screening->closeLost();

    $due = ScreeningCall::where('status', ScreeningCallStatus::Scheduled)
        ->where('scheduled_at', '<=', now())
        ->orderBy('scheduled_at')
        ->limit(50)
        ->get();

    $placed = 0;

    foreach ($due as $call) {
        // One number, one call at a time: the rest wait for the next minute.
        if (CallLine::closed() || CallLine::busy()) {
            break;
        }

        $placed += in_array($screening->placeScheduled($call)->status, [ScreeningCallStatus::Cancelled, ScreeningCallStatus::Scheduled], true) ? 0 : 1;
    }

    $this->info("Placed {$placed} scheduled screening calls.");
})->purpose('Dial the AI screening calls whose booked time has come');

// The three call sweeps let go of their lock after ten minutes: a run that was
// killed half way would hold every call up for Laravel's default of a day.
Schedule::command('screening:place-due')->everyMinute()->withoutOverlapping(10);

// AI calls that explain KYC: books one for accounts made after the admin
// switch went on that are still not verified a day later (or were turned
// down a day ago), then dials the next booked call whose time has come, one
// at a time, including the admin's and the retries.
Artisan::command('verification-calls:run', function (VerificationCalls $calls) {
    $counts = $calls->run();

    $this->info("Booked {$counts['booked']} verification calls, dialled {$counts['placed']} booked ones.");
})->purpose('Book and dial the AI calls that explain KYC to unverified accounts');

Schedule::command('verification-calls:run')->everyMinute()->withoutOverlapping(10);

// Interview day: from 07:30 IST, remind the karigar and the employer about
// every interview booked for today (once per interview time), book the AI
// reminder call where the employer's settings allow it, and dial the booked
// reminder calls whose time has come.
Artisan::command('interviews:remind', function (InterviewReminders $reminders) {
    $counts = $reminders->run();

    $this->info("Reminded {$counts['reminded']} interviews, booked {$counts['booked']} reminder calls, dialled {$counts['placed']}.");
})->purpose('Send the interview-day reminders and dial the AI reminder calls');

Schedule::command('interviews:remind')->everyMinute()->withoutOverlapping(10);

// A job safety check that never ran (the queue was down, or the dispatch was
// lost) leaves the job on "Checking…" for good: queue it again. One still
// waiting in the queue is not doubled (CheckJobSafety is unique per job).
Artisan::command('jobs:recheck-stuck {--minutes=15 : Checking for longer than this}', function () {
    $stuck = JobListing::where('moderation_status', JobModeration::CHECKING)
        ->where('updated_at', '<=', now()->subMinutes((int) $this->option('minutes')))
        ->pluck('id');

    $stuck->each(fn (int $id) => CheckJobSafety::dispatch($id));

    $this->info("Queued {$stuck->count()} job safety checks again.");
})->purpose('Queue again the job safety checks stuck on "checking"');

Schedule::command('jobs:recheck-stuck')->everyTenMinutes()->withoutOverlapping();

// Employers hear about their plan before it renews or ends, and once it has
// ended; each notice goes once a billing cycle. The webhook announces a halted
// or cancelled plan itself; this also catches plans that simply ran out.
Artisan::command('plans:remind {--dry-run : List who would be told, send nothing}', function (PlanReminders $reminders) {
    $upcoming = $reminders->upcoming();
    $lapses = $reminders->lapses();

    if ($this->option('dry-run')) {
        $upcoming->each(fn (Subscription $s) => $this->line("remind #{$s->id} {$s->employer->name} ({$s->plan->name}) ends {$s->ends_at}".($s->willRenew() ? ', renews' : '')));
        $lapses->each(fn (Subscription $s) => $this->line("ended #{$s->id} {$s->employer->name} ({$s->plan->name}) {$s->status->value}, ended {$s->ends_at}"));
        $this->info("{$upcoming->count()} reminders and {$lapses->count()} ended notices would go.");

        return;
    }

    $upcoming->each(fn (Subscription $s) => $reminders->remind($s));
    $ended = $lapses->filter(fn (Subscription $s) => $reminders->lapsed($s))->count();

    $this->info("Sent {$upcoming->count()} plan reminders and {$ended} ended notices.");
})->purpose('Tell employers their plan renews, ends or has ended');

Schedule::command('plans:remind')->hourly()->withoutOverlapping();

// "Recently active" in the Karigar Database sorts by when a karigar last used
// the app, which only reaches search when their profile is synced: re-sync
// the ones who were active in the last hour (QA 7 Dec 2026).
Artisan::command('karigars:sync-active {--hours=1 : How far back to look}', function () {
    $userIds = PersonalAccessToken::where('tokenable_type', User::class)
        ->where('last_used_at', '>=', now()->subHours((int) $this->option('hours')))
        ->distinct()
        ->pluck('tokenable_id');

    $profiles = WorkerProfile::whereIn('user_id', $userIds)->with('user')->get()->filter->shouldBeSearchable();
    $profiles->searchable();

    $this->info("Re-synced {$profiles->count()} recently active karigars.");
})->purpose('Refresh when karigars were last active, for the Recently active sort');

Schedule::command('karigars:sync-active')->hourly()->withoutOverlapping();

// After a change to the karigar search fields (config/scout.php): rebuild the
// collection with the new schema, then put the real karigars back.
Artisan::command('karigars:reindex', function () {
    $this->call('scout:delete-index', ['name' => (new WorkerProfile)->searchableAs()]);
    $synced = WageConversion::syncSearch();
    $synced === null
        ? $this->warn('Search could not be reached; nothing was re-synced.')
        : $this->info("Re-indexed {$synced} karigars.");
})->purpose('Rebuild the karigar search collection with its current fields');

// Wages are monthly (App\Support\Wage). The migration converted what was
// there; run this after deploying to catch rows older code wrote in between,
// with --sync on the server to refresh the karigar search index.
Artisan::command('wages:to-monthly {--sync : Also re-sync real karigars in search}', function () {
    $counts = WageConversion::run();
    $this->info("Converted to monthly: {$counts['jobs']} jobs, {$counts['applications']} applications, {$counts['profiles']} karigar profiles.");

    if ($this->option('sync')) {
        $synced = WageConversion::syncSearch();
        $synced === null
            ? $this->warn('Search could not be reached; nothing was re-synced.')
            : $this->info("Re-synced {$synced} karigars in search.");
    }
})->purpose('Turn daily and hourly wages into monthly ones');

// Karigars and employers with a city but no map pin: place them at the city
// centre so distances, "nearest" and the radius filter work for them.
Artisan::command('karigars:locate {--sync : Also re-sync the placed karigars in search} {--all : With --sync, re-sync every real karigar, for rows placed before search could be reached}', function (Geocoder $geocoder) {
    $counts = LocateByCity::run($geocoder, (bool) $this->option('sync'));

    if ($this->option('sync') && $this->option('all')) {
        $counts['synced'] = WageConversion::syncSearch();
    }
    $this->info("Placed {$counts['workers']} karigars and {$counts['employers']} employers in {$counts['cities']} cities.");

    if ($counts['unmatched'] !== []) {
        $this->warn('No match for: '.implode('; ', $counts['unmatched']));
    }

    if ($this->option('sync')) {
        $counts['synced'] === null
            ? $this->warn('Search could not be reached; nothing was re-synced.')
            : $this->info("Re-synced {$counts['synced']} karigars in search.");
    }
})->purpose('Give karigars and employers without a map pin their city centre');

// Cities that now have karigars enough for job post ads: tell the admins, once
// per city (Admin → City Growth). In the morning, Indian time.
Artisan::command('cities:recommend', function () {
    $told = CityGrowth::announce();
    $this->info($told === [] ? 'No new city is ready.' : 'Ready for job post ads: '.implode(', ', $told).'.');
})->purpose('Tell the admins which cities are ready for job post ads');

Schedule::command('cities:recommend')->dailyAt('10:00')->timezone(config('app.display_timezone'))->withoutOverlapping();

// API call counts (Admin → API Hits) are only for spotting recent trouble.
Artisan::command('api-hits:prune', function () {
    $this->info('Deleted '.ApiHits::prune().' old API hit rows.');
})->purpose('Delete API call counts older than a week');

Schedule::command('api-hits:prune')->daily();

// Admin → Security keeps 90 days of blocked uploads, OTP blocks and 429s.
Artisan::command('security-events:prune', function () {
    $this->info('Deleted '.SecurityLog::prune().' old security events.');
})->purpose('Delete security events older than 90 days');
Schedule::command('security-events:prune')->daily();
