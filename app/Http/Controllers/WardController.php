<?php

namespace App\Http\Controllers;

use App\Models\Issue;
use App\Models\Ward;
use App\Models\WeeklyReport;
use Illuminate\View\View;

class WardController extends Controller
{
    public function index(): View
    {
        $wards = Ward::orderByDesc('open_issues_count')->get();

        return view('wards.index', compact('wards'));
    }

    public function show(Ward $ward): View
    {
        $issues = $ward->issues()
            ->with('verification')
            ->orderByDesc('reported_at')
            ->paginate(12);

        $stats = [
            'open_count' => $ward->issues()->open()->count(),
            'resolved_count' => $ward->issues()->where('status', 'resolved')->count(),
            'avg_days' => $ward->avg_resolution_days,
            'resolution_rate' => $ward->resolution_rate,
            'ignored_count' => $ward->issues()->ignored()->count(),
        ];

        $weeklyReport = $ward->weeklyReports()
            ->orderByDesc('week_start')
            ->first();

        // Placeholder only — NOT verified. The view must show this as
        // clearly unverified; do not present these names as facts.
        $responsible = [
            'corporator' => 'Not verified yet',
            'ward_officer' => 'Not verified yet',
            'verified' => false,
        ];

        return view('wards.show', compact('ward', 'issues', 'stats', 'weeklyReport', 'responsible'));
    }

    public function weeklyReport(Ward $ward): View
    {
        $report = $ward->weeklyReports()
            ->orderByDesc('week_start')
            ->first();

        if ($report === null) {
            // Build on the fly from current data; do not save fake history.
            $openIssues = $ward->issues()->open()->get();
            $weekStart = now()->startOfWeek();

            $ignored = $ward->issues()->ignored()
                ->orderBy('reported_at')
                ->take(5)
                ->get()
                ->map(fn (Issue $issue) => [
                    'id' => $issue->id,
                    'title' => $issue->title,
                    'category' => $issue->category,
                    'days_open' => $issue->days_open,
                ])
                ->all();

            $report = new WeeklyReport([
                'ward_id' => $ward->id,
                'week_start' => $weekStart->toDateString(),
                'open_count' => $openIssues->count(),
                'resolved_count' => $ward->issues()
                    ->where('status', 'resolved')
                    ->where('resolved_at', '>=', $weekStart)
                    ->count(),
                'avg_days' => $openIssues->isNotEmpty()
                    ? round($openIssues->avg(fn (Issue $i) => $i->days_open), 2)
                    : null,
                'oldest_ignored_json' => json_encode($ignored),
            ]);
        }

        return view('wards.weekly-report', compact('ward', 'report'));
    }
}
