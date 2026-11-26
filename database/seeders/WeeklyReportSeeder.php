<?php

namespace Database\Seeders;

use App\Models\Issue;
use App\Models\Ward;
use App\Models\WeeklyReport;
use Illuminate\Database\Seeder;

class WeeklyReportSeeder extends Seeder
{
    /**
     * One weekly report row for K-East for the current week, with
     * numbers computed from the seeded issues (not invented).
     */
    public function run(): void
    {
        $ward = Ward::where('code', 'K/E')->firstOrFail();
        $weekStart = now()->startOfWeek(); // Monday

        $openIssues = $ward->issues()->open()->get();
        $resolvedThisWeek = $ward->issues()
            ->where('status', 'resolved')
            ->where('resolved_at', '>=', $weekStart)
            ->count();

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

        WeeklyReport::updateOrCreate(
            ['ward_id' => $ward->id, 'week_start' => $weekStart->toDateString()],
            [
                'open_count' => $openIssues->count(),
                'resolved_count' => $resolvedThisWeek,
                'avg_days' => $openIssues->isNotEmpty()
                    ? round($openIssues->avg(fn (Issue $i) => $i->days_open), 2)
                    : null,
                'oldest_ignored_json' => json_encode($ignored),
            ]
        );
    }
}
