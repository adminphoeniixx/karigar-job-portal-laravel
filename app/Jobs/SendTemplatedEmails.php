<?php

namespace App\Jobs;

use App\Support\BroadcastAudience;
use App\Support\TemplatedMailer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * An email template an admin sent by hand, one mail per person. On the queue, so
 * the admin does not wait for hundreds of mails to be handed over.
 */
class SendTemplatedEmails implements ShouldQueue
{
    use Queueable;

    /** A second try would write to the first people again. */
    public int $tries = 1;

    public int $timeout = 300;

    /**
     * @param  array<string, mixed>  $audience  validated by {@see BroadcastAudience::rules()}
     */
    public function __construct(public string $templateKey, public array $audience) {}

    public function handle(): void
    {
        BroadcastAudience::query($this->audience)->withRealEmail()->with('employerProfile:id,user_id,company_name')
            ->chunkById(200, function ($users) {
                foreach ($users as $user) {
                    TemplatedMailer::send($this->templateKey, $user->email, [
                        'name' => $user->greetingName(),
                        'action_url' => url('/dashboard'),
                    ]);
                }
            });
    }
}
