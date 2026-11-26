<?php

namespace App\Http\Controllers;

use App\Models\Confirmation;
use App\Models\Issue;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class IssueController extends Controller
{
    public function show(Issue $issue): View
    {
        $issue->load(['ward', 'verification']);
        $issue->loadCount('confirmations');

        return view('issues.show', compact('issue'));
    }

    public function escalation(Issue $issue): View
    {
        // grievance_text may be null until the AI agent generates it;
        // the view shows a "generating" note in that case.
        return view('issues.escalation', compact('issue'));
    }

    public function confirm(Issue $issue): RedirectResponse
    {
        $sessionKey = session()->getId();

        $confirmation = Confirmation::firstOrCreate([
            'issue_id' => $issue->id,
            'session_key' => $sessionKey,
        ]);

        if ($confirmation->wasRecentlyCreated) {
            $issue->increment('confirmations_count');

            if ($issue->fresh()->confirmations_count >= 5) {
                $issue->update(['community_verified' => true]);
            }
        }

        return back()->with('status', 'Thanks — your confirmation has been recorded.');
    }

    public function flag(Issue $issue): RedirectResponse
    {
        $issue->update(['status' => 'flagged']);

        return back()->with('status', 'This issue has been flagged for review.');
    }
}
