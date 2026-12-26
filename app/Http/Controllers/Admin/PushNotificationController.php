<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\DeviceToken;
use App\Models\EmployerProfile;
use App\Models\PushCampaign;
use App\Models\PushTemplate;
use App\Models\WorkerProfile;
use App\Services\PushMessageWriter;
use App\Support\AdminAccess;
use App\Support\AdminList;
use App\Support\BroadcastAudience;
use App\Support\PushSender;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

class PushNotificationController extends Controller
{
    /**
     * Two lists on one page: the templates (`tab=templates`, the default), and every
     * push sent so far (`tab=sent`). "New push" opens the form.
     */
    public function index(Request $request): Response
    {
        return Inertia::render('admin/PushNotifications', [
            'tab' => $request->query('tab') === 'sent' ? 'sent' : 'templates',
            'templates' => PushTemplate::with('creator:id,name')
                // The ones sent by hand first, newest on top, then the automatic ones.
                ->orderByRaw('CASE WHEN key IS NULL THEN 0 ELSE 1 END')->orderByDesc('id')->get()->map(fn (PushTemplate $t) => $this->templateRow($t)),
            'campaigns' => PushCampaign::with('creator:id,name')
                ->latest()
                ->paginate(AdminList::perPage())
                ->withQueryString()
                ->through(fn (PushCampaign $c) => [
                    'id' => $c->id,
                    'title' => $c->title,
                    'body' => $c->body,
                    'audience' => $c->audience,
                    'audience_label' => BroadcastAudience::label($c->audience, $c->target),
                    'recipients_count' => $c->recipients_count,
                    'sent_count' => $c->sent_count,
                    'failed_count' => $c->failed_count,
                    'created_by' => $c->creator?->name,
                    'created_at' => $c->created_at?->toIso8601String(),
                ]),
            // Filter options for the targeting UI.
            'cities' => [
                'worker' => WorkerProfile::whereNotNull('city')->distinct()->orderBy('city')->pluck('city'),
                'employer' => EmployerProfile::whereNotNull('city')->distinct()->orderBy('city')->pluck('city'),
            ],
            'categories' => Category::activeNames(),
            'kycStates' => BroadcastAudience::KYC,
        ]);
    }

    /**
     * One template as the list shows it. An automatic push still on its built-in
     * wording shows that wording, so the admin sees what people get today.
     *
     * @return array<string, mixed>
     */
    private function templateRow(PushTemplate $template): array
    {
        $built = PushTemplate::AUTOMATIC[$template->key] ?? null;

        return [
            'id' => $template->id,
            'name' => $template->name,
            'title' => $template->title ?? $built['title'] ?? '',
            'body' => $template->body ?? $built['body'] ?? '',
            'url' => $template->url,
            'audience' => $template->audience,
            'audience_label' => $template->audience === null ? null : BroadcastAudience::label(
                (string) ($template->audience['audience'] ?? 'all'), $template->audience,
            ),
            'automatic' => $template->isAutomatic(),
            'when' => $built['when'] ?? null,
            'placeholders' => $built['placeholders'] ?? [],
            // Changed by an admin: the built-in wording can be brought back.
            'edited' => $template->isAutomatic() && filled($template->title),
            'created_by' => $template->creator?->name,
        ];
    }

    public function storeTemplate(Request $request): RedirectResponse
    {
        PushTemplate::create([...$this->validateTemplate($request), 'created_by' => $request->user()->id]);

        return back()->with('toast', ['type' => 'success', 'message' => __('Template added.')]);
    }

    public function updateTemplate(Request $request, PushTemplate $template): RedirectResponse
    {
        $data = $this->validateTemplate($request);

        // The system finds an automatic one by its key and sets its link itself.
        $template->update($template->isAutomatic() ? ['title' => $data['title'], 'body' => $data['body']] : $data);

        return back()->with('toast', ['type' => 'success', 'message' => __('Template saved.')]);
    }

    /**
     * Delete a template an admin added. An automatic one goes back to the built-in
     * wording instead: the system still sends it.
     */
    public function destroyTemplate(PushTemplate $template): RedirectResponse
    {
        if ($template->isAutomatic()) {
            $template->update(['title' => null, 'body' => null]);

            return back()->with('toast', ['type' => 'success', 'message' => __('Back on the built-in wording.')]);
        }

        $template->delete();

        return back()->with('toast', ['type' => 'success', 'message' => __('Template deleted.')]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateTemplate(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'title' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:500'],
            'url' => ['nullable', 'string', 'max:255'],
        ]);
    }

    /**
     * Live search for the one person a push goes to. It shows names and phone numbers,
     * so only a role that can send may use it.
     */
    public function people(Request $request): JsonResponse
    {
        abort_unless($request->user()->adminCan('push', AdminAccess::MANAGE), 403);

        return response()->json(['people' => BroadcastAudience::search($request->query('role'), (string) $request->query('q', ''))]);
    }

    /**
     * Draft notification copy from a one-line idea.
     *
     * Returns JSON rather than an Inertia response because nothing on the page
     * navigates: the admin stays in the compose form and picks a draft, which
     * fills the title and body fields in place.
     */
    public function suggest(Request $request, PushMessageWriter $writer): JsonResponse
    {
        // Validated by hand: the app only renders JSON errors under /api/* (see
        // bootstrap/app.php), and this endpoint is read by fetch(), not Inertia.
        // $request->validate() here would throw instead of answering 422.
        $validator = Validator::make($request->all(), [
            'idea' => ['required', 'string', 'max:500'],
            'count' => ['nullable', 'integer', 'min:1', 'max:'.PushMessageWriter::MAX_COUNT],
            'language' => ['nullable', 'in:hinglish,hindi,english'],
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $data = $validator->validated();

        return response()->json([
            'variations' => $writer->suggest(
                $data['idea'],
                (int) ($data['count'] ?? PushMessageWriter::COUNT),
                $data['language'] ?? 'hinglish',
            ),
        ]);
    }

    /**
     * Resolve the audience, deliver the push, and log the campaign.
     */
    public function store(Request $request, PushSender $pushSender): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:500'],
            ...BroadcastAudience::rules(),
            'url' => ['nullable', 'string', 'max:255'],
        ]);

        $recipientIds = BroadcastAudience::query($data)->pluck('id')->all();
        $tokens = DeviceToken::whereIn('user_id', $recipientIds)->pluck('token')->all();

        $result = $pushSender->send($tokens, $data['title'], $data['body'], array_filter([
            'type' => $this->typeFor($data['url'] ?? null),
            'url' => $data['url'] ?? null,
        ], fn ($v) => $v !== null));

        PushCampaign::create([
            'created_by' => $request->user()->id,
            'title' => $data['title'],
            'body' => $data['body'],
            'audience' => $data['audience'],
            'target' => BroadcastAudience::target($data),
            'url' => $data['url'] ?? null,
            'recipients_count' => count($recipientIds),
            'sent_count' => $result['sent'],
            'failed_count' => $result['failed'],
        ]);

        return back()->with('toast', [
            'type' => $result['sent'] > 0 ? 'success' : 'warning',
            'message' => $this->resultMessage(count($recipientIds), $result['sent'], $result['failed']),
        ]);
    }

    /**
     * The phone apps open a screen by the push's type and ignore the link of an
     * "admin.broadcast". So a link they have a screen for goes under the type that
     * opens it, and works on the builds people already have.
     */
    private function typeFor(?string $url): string
    {
        return match (true) {
            $url === '/kyc' => 'kyc.reviewed',
            $url === '/plans' => 'plan.reminder',
            $url !== null && preg_match('#^/jobs/\d+$#', $url) === 1 => 'job.posted',
            default => 'admin.broadcast',
        };
    }

    /** What the admin reads after sending. A push that reached nobody is not a success. */
    private function resultMessage(int $people, int $sent, int $failed): string
    {
        if ($people === 0) {
            return 'Nobody matches this choice, so no push was sent.';
        }

        if ($sent === 0) {
            return $failed > 0
                ? "The push reached nobody: it failed on {$failed} ".($failed === 1 ? 'phone.' : 'phones.')
                : 'The push reached nobody: none of these people has the app with notifications on.';
        }

        return "Push sent to {$sent} ".($sent === 1 ? 'phone' : 'phones').($failed > 0 ? ", {$failed} failed." : '.');
    }
}
