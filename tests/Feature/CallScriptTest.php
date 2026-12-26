<?php

use App\Enums\JobStatus;
use App\Enums\UserRole;
use App\Models\JobApplication;
use App\Models\User;
use App\Services\Screening\CallScript;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * The script is read aloud, not displayed, so the writing system is part of
 * the behaviour rather than a formatting detail. A Hindi voice handed Roman
 * text has to transliterate before it can speak and gets it wrong often enough
 * to sound foreign — which is what a listener reports as "the pronunciation is
 * off". None of that is visible in a diff, so it is pinned here.
 */
uses(RefreshDatabase::class);

function scriptFor(array $spokenLanguages, ?string $name = null): CallScript
{
    $employer = User::factory()->create(['role' => UserRole::Employer->value]);
    $employer->employerProfile()->create(['company_name' => 'Sri Sai Constructions', 'city' => 'Chennai']);

    $worker = User::factory()->create(array_filter(['role' => UserRole::Worker->value, 'phone' => '9876500011', 'name' => $name]));
    $worker->workerProfile()->create([
        'skills' => ['Plumbing'],
        'city' => 'Chennai',
        'available' => true,
        'spoken_languages' => $spokenLanguages,
    ]);

    $job = $employer->jobListings()->create([
        'title' => 'Plumber for apartment project',
        'description' => 'Site work',
        'category' => 'Plumbing',
        'skills' => ['Plumbing'],
        'city' => 'Chennai',
        'state' => 'Tamil Nadu',
        'vacancies' => 1,
        'wage_min' => 800,
        'wage_max' => 1000,
        'status' => JobStatus::Active,
    ]);

    return CallScript::for(JobApplication::create([
        'job_listing_id' => $job->id,
        'worker_id' => $worker->id,
    ])->load('job.employer.employerProfile', 'worker.workerProfile'));
}

it('writes the Hindi greeting in Devanagari, not in Roman letters', function () {
    $greeting = scriptFor(['Hindi'])->greeting;

    expect($greeting)->toMatch('/[\x{0900}-\x{097F}]/u')
        ->and($greeting)->toContain('नमस्ते')
        // The Roman spellings this replaced. A voice reads these with an
        // English mouth, which is the whole reason for the change.
        ->and($greeting)->not->toContain('Namaste')
        ->and($greeting)->not->toContain('kar rahi hoon')
        ->and($greeting)->not->toContain('baat kar sakte hain');
});

it('opens by checking who answered, without announcing an AI call', function () {
    // Nothing about the job is said until the right person is on the line, so
    // the greeting is the identity question and nothing else. A test
    // account's bracketed tag is not read out as part of the name.
    $greeting = scriptFor(['Hindi'], 'Ramesh Kumar (Test)')->greeting;

    expect($greeting)->toContain('Super Karigar')
        ->toContain('क्या मेरी बात Ramesh Kumar से हो रही है?')
        // Told the call is recorded before anything is asked.
        ->toContain('यह कॉल रिकॉर्ड हो रही है।')
        ->not->toContain('AI')
        ->not->toContain('(Test)')
        ->not->toContain('Plumber');
});

it('still never lets the agent claim to be a person', function () {
    expect(scriptFor(['Hindi'])->instructions)->toContain('Never claim to be a human');
});

it('asks when the karigar could interview, as a preference the employer confirms', function () {
    $script = scriptFor(['Hindi']);

    // The trade comes from the category, not the listing's headline. The
    // interview time is asked for (2026-11-13: the owner wants the slot on
    // the call) but never agreed: the employer confirms it.
    expect($script->instructions)->toContain('"Plumbing का काम आप कितने साल से कर रहे हैं?"')
        ->not->toContain('Plumber for apartment project का काम')
        ->toContain('कौन सा दिन और कितने बजे आना ठीक रहेगा?')
        ->toContain('THE INTERVIEW TIME IS A PREFERENCE, NOT A BOOKING')
        ->not->toContain('This call does not schedule anything')
        ->and(CallScript::extractionSchema())->toHaveKeys(['proposed_interview_at', 'proposed_mode']);
});

it('tells the model to reply in Devanagari, with English words left in English', function () {
    $instructions = scriptFor(['Hindi'])->instructions;

    expect($instructions)->toContain('Devanagari')
        ->and($instructions)->toContain('not in Roman transliteration');
});

it('writes its worked examples in Devanagari too', function () {
    // The model copies the shape of these, so a Roman example would quietly
    // undo the rule above.
    $instructions = scriptFor(['Hindi'])->instructions;

    expect($instructions)->toContain('amount employer ही तय करेगा')
        ->and($instructions)->not->toContain('amount employer hi tay karega');
});

it('does not impose Devanagari on a language that does not use it', function () {
    $script = scriptFor(['Tamil']);

    expect($script->language)->toBe('ta')
        ->and($script->instructions)->not->toContain('Devanagari');
});

it('does not read out the name the system made up for a phone-only sign-up', function (string $name) {
    $script = scriptFor(['Hindi'], $name);

    expect($script->greeting)->not->toContain($name)
        ->toContain('क्या मेरी बात उन्हीं से हो रही है जिन्होंने हमारे यहाँ job के लिए apply किया था?')
        ->and($script->instructions)->not->toContain($name);
})->with(['Karigar 0873', 'Worker 9077']);
