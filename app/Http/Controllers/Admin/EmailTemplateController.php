<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SendTemplatedEmails;
use App\Mail\TemplatedMail;
use App\Models\Category;
use App\Models\EmailTemplate;
use App\Models\EmployerProfile;
use App\Models\WorkerProfile;
use App\Support\AdminAccess;
use App\Support\BroadcastAudience;
use App\Support\TemplatedMailer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Two kinds of email. The system sends most of them when something happens (a job
 * is posted, a payment lands), and only their wording can be changed. The ones an
 * admin adds here are sent by hand to a chosen group.
 */
class EmailTemplateController extends Controller
{
    /** What an added template may use; {@see SendTemplatedEmails} fills them in. */
    private const HAND_SENT_PLACEHOLDERS = ['name', 'app_name', 'action_url'];

    public function index(): Response
    {
        return Inertia::render('admin/EmailTemplates', [
            // The ones an admin added come first, newest on top.
            'templates' => EmailTemplate::query()->orderByDesc('is_custom')->orderByRaw('CASE WHEN is_custom THEN -id ELSE id END')->get()
                ->map(fn (EmailTemplate $t) => [
                    ...$t->only(['id', 'key', 'name', 'description', 'subject', 'body_html', 'placeholders', 'is_active', 'is_custom', 'last_sent_count']),
                    'last_sent_at' => $t->last_sent_at?->timezone(config('app.display_timezone'))->format('d M Y, h:i A'),
                ]),
            'cities' => [
                'worker' => WorkerProfile::whereNotNull('city')->distinct()->orderBy('city')->pluck('city'),
                'employer' => EmployerProfile::whereNotNull('city')->distinct()->orderBy('city')->pluck('city'),
            ],
            'categories' => Category::activeNames(),
            'kycStates' => BroadcastAudience::KYC,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:255'],
            'subject' => ['required', 'string', 'max:255'],
            'body_html' => ['required', 'string', 'max:20000'],
        ]);

        EmailTemplate::create([
            ...$data,
            'key' => 'custom_'.Str::lower((string) Str::ulid()),
            'placeholders' => self::HAND_SENT_PLACEHOLDERS,
            'is_active' => true,
            'is_custom' => true,
        ]);

        return back()->with('toast', ['type' => 'success', 'message' => __('Template added. Press Send on its row when you want it to go out.')]);
    }

    public function update(Request $request, EmailTemplate $emailTemplate): RedirectResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:255'],
            'body_html' => ['required', 'string', 'max:20000'],
            'is_active' => ['required', 'boolean'],
            // The name of an automatic email says when it is sent, so it stays.
            ...($emailTemplate->is_custom ? [
                'name' => ['sometimes', 'required', 'string', 'max:80'],
                'description' => ['nullable', 'string', 'max:255'],
            ] : []),
        ]);

        $emailTemplate->update($data);
        TemplatedMailer::forget($emailTemplate->key);

        return back()->with('toast', ['type' => 'success', 'message' => __('Template saved.')]);
    }

    public function destroy(EmailTemplate $emailTemplate): RedirectResponse
    {
        // The code looks the automatic ones up by key; without the row that mail stops.
        if (! $emailTemplate->is_custom) {
            return back()->with('toast', ['type' => 'error', 'message' => __('The system sends this email, so it cannot be deleted. Pause it instead.')]);
        }

        $emailTemplate->delete();
        TemplatedMailer::forget($emailTemplate->key);

        return back()->with('toast', ['type' => 'success', 'message' => __('Template deleted.')]);
    }

    /**
     * Live search for the one person an email goes to; only people with an address. It
     * shows names and phone numbers, so only a role that can send may use it.
     */
    public function people(Request $request): JsonResponse
    {
        abort_unless($request->user()->adminCan('email_templates', AdminAccess::MANAGE), 403);

        return response()->json(['people' => BroadcastAudience::search($request->query('role'), (string) $request->query('q', ''), withEmail: true)]);
    }

    /**
     * How many people a choice covers, and how many of them have an email address:
     * shown before anything is sent. Read by fetch(), so errors go back as JSON.
     */
    public function recipients(Request $request): JsonResponse
    {
        $validator = Validator::make($request->query(), BroadcastAudience::rules());

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $people = BroadcastAudience::query($validator->validated());

        return response()->json([
            'people' => (clone $people)->count(),
            'with_email' => $people->withRealEmail()->count(),
        ]);
    }

    /**
     * Send an added template to the people picked. Queued, one mail each.
     */
    public function send(Request $request, EmailTemplate $emailTemplate): RedirectResponse
    {
        $audience = $request->validate(BroadcastAudience::rules());

        if (! $emailTemplate->is_custom) {
            return back()->with('toast', ['type' => 'error', 'message' => __('The system sends this email by itself.')]);
        }

        if (! $emailTemplate->is_active) {
            return back()->with('toast', ['type' => 'error', 'message' => __('This template is paused. Activate it first.')]);
        }

        $count = BroadcastAudience::query($audience)->withRealEmail()->count();

        if ($count === 0) {
            return back()->with('toast', ['type' => 'warning', 'message' => __('Nobody in this choice has an email address, so nothing was sent.')]);
        }

        SendTemplatedEmails::dispatch($emailTemplate->key, $audience);
        $emailTemplate->update(['last_sent_at' => now(), 'last_sent_count' => $count]);

        return back()->with('toast', ['type' => 'success', 'message' => trans_choice(
            '{1} Sending the email to 1 person.|[2,*] Sending the email to :count people.', $count, ['count' => $count],
        )]);
    }

    /**
     * Send a preview of the template to the admin, using sample placeholder data.
     */
    public function test(Request $request, EmailTemplate $emailTemplate): RedirectResponse
    {
        $email = $request->validate([
            'email' => ['required', 'email'],
        ])['email'];

        $sample = [
            'app_name' => config('app.name'),
            'name' => 'Ramesh Kumar',
            'worker_name' => 'Ramesh Kumar',
            'employer_name' => 'Acme Constructions',
            'job_title' => 'Site Electrician',
            'job_location' => 'Jaipur, Rajasthan',
            'expected_wage' => '₹18,000',
            'cover_note' => 'I have 6 years of experience in residential wiring.',
            'reason' => 'The photo of the PAN card is not clear.',
            'action_url' => url('/dashboard'),
        ];

        // A placeholder with no sample value shows as [name] rather than a blank gap.
        $sample = array_merge(
            collect($emailTemplate->placeholders ?? [])->mapWithKeys(fn (string $key) => [$key => "[{$key}]"])->all(),
            $sample,
        );

        $rendered = $emailTemplate->render($sample);

        try {
            Mail::to($email)->send(new TemplatedMail('[Preview] '.$rendered['subject'], $rendered['body']));
        } catch (Throwable $e) {
            report($e);

            return back()->with('toast', ['type' => 'error', 'message' => __('Could not send preview: ').$e->getMessage()]);
        }

        return back()->with('toast', ['type' => 'success', 'message' => __('Preview sent to :email.', ['email' => $email])]);
    }
}
