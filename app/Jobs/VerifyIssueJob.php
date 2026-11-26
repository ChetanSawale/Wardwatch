<?php

namespace App\Jobs;

use App\Models\Issue;
use App\Services\GeminiService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class VerifyIssueJob implements ShouldQueue
{
    use Queueable;

    /** One attempt only — a failed AI check leaves the issue pending_review. */
    public $tries = 1;

    public $backoff = 60;

    public function __construct(public Issue $issue) {}

    public function handle(GeminiService $service): void
    {
        // GeminiService::verifyIssue() already swallows its own failures,
        // but the job must never throw under any circumstances (an escaping
        // exception would retry / poison the queue for no benefit).
        try {
            $service->verifyIssue($this->issue);
        } catch (Throwable $e) {
            Log::warning('VerifyIssueJob failed for issue '.$this->issue->id.': '.$e->getMessage());
        }
    }
}
