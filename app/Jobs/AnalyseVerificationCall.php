<?php

namespace App\Jobs;

use App\Models\VerificationCall;
use App\Services\Verification\CallAnalysis;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Has the AI read a finished KYC call; queued so the agent's report is answered at once. */
class AnalyseVerificationCall implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public int $callId) {}

    public function handle(CallAnalysis $analysis): void
    {
        $call = VerificationCall::find($this->callId);

        if ($call !== null) {
            $analysis->analyse($call);
        }
    }
}
