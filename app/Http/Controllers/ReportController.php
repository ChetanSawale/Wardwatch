<?php

namespace App\Http\Controllers;

use App\Jobs\VerifyIssueJob;
use App\Models\Issue;
use App\Models\Ward;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function create(): View
    {
        $wards = Ward::orderBy('name')->get();
        $categories = Issue::CATEGORIES;

        return view('report.create', compact('wards', 'categories'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'photo' => ['required', 'image', 'max:5120'],
            'category' => ['required', 'string', 'in:'.implode(',', Issue::CATEGORIES)],
            'location_text' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:280'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'ward_id' => ['required', 'exists:wards,id'],
        ]);

        $photoPath = $request->file('photo')->store('issues', 'public');

        $issue = Issue::create([
            'ward_id' => $validated['ward_id'],
            'category' => $validated['category'],
            'title' => ucfirst($validated['category']).' reported at '.$validated['location_text'],
            'description' => $validated['description'],
            'photo_path' => $photoPath,
            'latitude' => $validated['latitude'] ?? null,
            'longitude' => $validated['longitude'] ?? null,
            'location_text' => $validated['location_text'],
            'status' => 'pending_review',
            'reported_at' => now(),
        ]);

        // TODO(AI agent): VerifyIssueJob is created by the AI-services agent.
        if (class_exists(VerifyIssueJob::class)) {
            VerifyIssueJob::dispatch($issue);
        }

        return redirect()
            ->route('issues.show', $issue)
            ->with('status', 'Report received — the AI check is running.');
    }
}
