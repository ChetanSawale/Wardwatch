<?php

namespace App\Http\Controllers;

use App\Models\Issue;
use App\Models\Ward;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function index(): View
    {
        $openIssues = Issue::open()->get();

        $stats = [
            'open_count' => $openIssues->count(),
            'avg_days' => $openIssues->isNotEmpty()
                ? (int) round($openIssues->avg(fn (Issue $issue) => $issue->days_open))
                : 0,
            'resolved_this_month' => Issue::where('status', 'resolved')
                ->whereMonth('resolved_at', now()->month)
                ->whereYear('resolved_at', now()->year)
                ->count(),
        ];

        $wards = Ward::orderByDesc('open_issues_count')->get();

        $recentIssues = Issue::with('ward')
            ->orderByDesc('reported_at')
            ->take(9)
            ->get();

        $mapIssues = Issue::whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->get()
            ->map(fn (Issue $issue) => [
                'id' => $issue->id,
                'title' => $issue->title,
                'category' => $issue->category,
                'status' => $issue->status,
                'latitude' => (float) $issue->latitude,
                'longitude' => (float) $issue->longitude,
                'url' => route('issues.show', $issue),
            ]);

        $ignored = Issue::ignored()
            ->orderBy('reported_at')
            ->take(5)
            ->get();

        return view('home.index', compact('stats', 'wards', 'recentIssues', 'mapIssues', 'ignored'));
    }
}
