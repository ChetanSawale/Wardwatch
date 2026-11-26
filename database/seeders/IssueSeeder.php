<?php

namespace Database\Seeders;

use App\Models\Issue;
use App\Models\Verification;
use App\Models\Ward;
use Illuminate\Database\Seeder;

class IssueSeeder extends Seeder
{
    /**
     * Realistic SAMPLE issues (is_sample = true). Mostly K-East
     * (Andheri East) around real local landmarks; a couple in other
     * wards so the leaderboard looks real. Dates are relative to
     * seeding time so the "ignored wall" (30+ days open) stays valid.
     * Lat/lng are around Andheri East (19.11–19.13 N, 72.86–72.88 E).
     */
    public function run(): void
    {
        $kEast = Ward::where('code', 'K/E')->firstOrFail();
        $hWest = Ward::where('code', 'H/W')->firstOrFail();
        $sWard = Ward::where('code', 'S')->firstOrFail();

        $issues = [
            [
                'ward_id' => $kEast->id,
                'category' => 'pothole',
                'title' => 'Deep pothole on Andheri-Kurla Road near JB Nagar metro station',
                'description' => 'A wide, deep pothole has opened up in the middle lane near the JB Nagar metro station exit. Two-wheelers are swerving into fast traffic to avoid it.',
                'photo_path' => 'seed/pothole.svg',
                'latitude' => 19.1136, 'longitude' => 72.8697,
                'location_text' => 'Andheri-Kurla Road, JB Nagar metro station',
                'status' => 'ai_verified', 'severity' => 4,
                'reported_at' => now()->subDays(12),
            ],
            [
                'ward_id' => $kEast->id,
                'category' => 'garbage',
                'title' => 'Uncollected garbage pile near Chakala junction',
                'description' => 'Garbage has not been picked up for days near the Chakala junction. The pile is spilling onto the footpath and stray dogs are scattering it.',
                'photo_path' => 'seed/garbage.svg',
                'latitude' => 19.1105, 'longitude' => 72.8608,
                'location_text' => 'Chakala, near Cigarette Factory junction',
                'status' => 'ai_verified', 'severity' => 3,
                'reported_at' => now()->subDays(8),
            ],
            [
                'ward_id' => $kEast->id,
                'category' => 'waterlogging',
                'title' => 'Waterlogging outside SEEPZ Gate 2 after rain',
                'description' => 'Every spell of rain leaves knee-deep water outside SEEPZ Gate 2 in MIDC. Buses and office cabs are forced to crawl through it.',
                'photo_path' => 'seed/waterlogging.svg',
                'latitude' => 19.1280, 'longitude' => 72.8700,
                'location_text' => 'SEEPZ Gate 2, MIDC, Andheri East',
                'status' => 'in_progress', 'severity' => 4,
                'reported_at' => now()->subDays(22),
            ],
            [
                'ward_id' => $kEast->id,
                'category' => 'pothole',
                'title' => 'Potholes along Marol Church Road, Marol Naka',
                'description' => 'A stretch of Marol Church Road near Marol Naka is full of potholes. Cars slow down suddenly and traffic backs up towards the metro station.',
                'photo_path' => 'seed/pothole.svg',
                'latitude' => 19.1156, 'longitude' => 72.8736,
                'location_text' => 'Marol Church Road, Marol Naka',
                'status' => 'acknowledged', 'severity' => 3,
                'reported_at' => now()->subDays(15),
            ],
            [
                'ward_id' => $kEast->id,
                'category' => 'garbage',
                'title' => 'Overflowing bins on Sahar Road near Andheri station east side',
                'description' => 'The bins on Sahar Road near the station east side are overflowing. Commuters walk past rotting waste every morning.',
                'photo_path' => 'seed/garbage.svg',
                'latitude' => 19.1197, 'longitude' => 72.8466,
                'location_text' => 'Sahar Road, Andheri station east side',
                'status' => 'ai_verified', 'severity' => 2,
                'reported_at' => now()->subDays(5),
            ],
            [
                'ward_id' => $kEast->id,
                'category' => 'pothole',
                'title' => 'Large crater on Andheri-Kurla Road, Gundavali',
                'description' => 'A large crater had formed on Andheri-Kurla Road near Gundavali village. It has now been filled and the stretch is rideable again.',
                'photo_path' => 'seed/pothole.svg',
                'latitude' => 19.1144, 'longitude' => 72.8620,
                'location_text' => 'Andheri-Kurla Road, Gundavali',
                'status' => 'resolved', 'severity' => 5,
                'reported_at' => now()->subDays(45),
                'resolved_at' => now()->subDays(3),
            ],
            [
                'ward_id' => $kEast->id,
                'category' => 'drainage',
                'title' => 'Blocked drain on MIDC Central Road',
                'description' => 'A blocked drain on MIDC Central Road is pushing dirty water onto the road. The smell is bad and the water is not clearing.',
                'photo_path' => null,
                'latitude' => 19.1240, 'longitude' => 72.8680,
                'location_text' => 'MIDC Central Road, Andheri East',
                'status' => 'in_progress', 'severity' => 3,
                'reported_at' => now()->subDays(18),
            ],
            [
                'ward_id' => $kEast->id,
                'category' => 'streetlight',
                'title' => 'Streetlight not working on Andheri-Kurla Road, JB Nagar',
                'description' => 'The streetlight outside the JB Nagar metro station has not worked for a week. The stretch is dark at night and feels unsafe.',
                'photo_path' => null,
                'latitude' => 19.1120, 'longitude' => 72.8680,
                'location_text' => 'Andheri-Kurla Road, JB Nagar',
                'status' => 'ai_verified', 'severity' => 2,
                'reported_at' => now()->subDays(6),
            ],
            [
                'ward_id' => $kEast->id,
                'category' => 'pothole',
                'title' => 'Fresh pothole near Chakala Western Express Highway junction',
                'description' => 'A fresh pothole has appeared at the Chakala junction where traffic merges onto the Western Express Highway. Reported just now.',
                'photo_path' => 'seed/pothole.svg',
                'latitude' => 19.1090, 'longitude' => 72.8625,
                'location_text' => 'Chakala, Western Express Highway junction',
                'status' => 'pending_review', 'severity' => 4,
                'reported_at' => now()->subDays(2),
            ],
            [
                'ward_id' => $kEast->id,
                'category' => 'garbage',
                'title' => 'Garbage dumped along Military Road, Marol',
                'description' => 'Garbage is being dumped along Military Road in Marol and nobody has cleared it for over a month. The pile keeps growing.',
                'photo_path' => 'seed/garbage.svg',
                'latitude' => 19.1180, 'longitude' => 72.8770,
                'location_text' => 'Military Road, Marol',
                'status' => 'ai_verified', 'severity' => 3,
                'reported_at' => now()->subDays(40),
            ],
            [
                'ward_id' => $kEast->id,
                'category' => 'waterlogging',
                'title' => 'Waterlogging inside SEEPZ, Andheri East',
                'description' => 'Rainwater collects inside SEEPZ near the main internal road and stays for days. Employees wade through it to reach their offices.',
                'photo_path' => 'seed/waterlogging.svg',
                'latitude' => 19.1290, 'longitude' => 72.8685,
                'location_text' => 'SEEPZ internal road, Andheri East',
                'status' => 'acknowledged', 'severity' => 4,
                'reported_at' => now()->subDays(35),
            ],
            [
                'ward_id' => $kEast->id,
                'category' => 'footpath',
                'title' => 'Broken footpath slabs on Sahar Road',
                'description' => 'Footpath slabs on Sahar Road are broken and uneven. Elderly pedestrians and schoolchildren have to walk on the road.',
                'photo_path' => null,
                'latitude' => 19.1170, 'longitude' => 72.8500,
                'location_text' => 'Sahar Road, Andheri East',
                'status' => 'ai_verified', 'severity' => 2,
                'reported_at' => now()->subDays(33),
            ],
            [
                'ward_id' => $kEast->id,
                'category' => 'pothole',
                'title' => 'Pothole near auto stand, Andheri station east side',
                'description' => 'A pothole near the auto stand on the Andheri station east side was damaging rickshaw tyres daily. It has been repaired.',
                'photo_path' => 'seed/pothole.svg',
                'latitude' => 19.1190, 'longitude' => 72.8455,
                'location_text' => 'Andheri station east side, near auto stand',
                'status' => 'resolved', 'severity' => 3,
                'reported_at' => now()->subDays(55),
                'resolved_at' => now()->subDays(30),
            ],
            [
                'ward_id' => $hWest->id,
                'category' => 'pothole',
                'title' => 'Pothole on Linking Road near Bandra Talao',
                'description' => 'A pothole on Linking Road near Bandra Talao is catching two-wheelers off guard in the evening shopping rush.',
                'photo_path' => 'seed/pothole.svg',
                'latitude' => 19.0540, 'longitude' => 72.8320,
                'location_text' => 'Linking Road, Bandra West, near Bandra Talao',
                'status' => 'ai_verified', 'severity' => 3,
                'reported_at' => now()->subDays(10),
            ],
            [
                'ward_id' => $sWard->id,
                'category' => 'garbage',
                'title' => 'Garbage pile on LBS Marg, Bhandup West',
                'description' => 'A garbage pile on LBS Marg in Bhandup West has been growing for two weeks. Shopkeepers say the collection van skips this stretch.',
                'photo_path' => 'seed/garbage.svg',
                'latitude' => 19.1440, 'longitude' => 72.9350,
                'location_text' => 'LBS Marg, Bhandup West',
                'status' => 'in_progress', 'severity' => 3,
                'reported_at' => now()->subDays(14),
            ],
        ];

        foreach ($issues as $data) {
            $issue = Issue::create(array_merge($data, ['is_sample' => true]));

            // Sample AI verification record for issues the AI has checked.
            if ($data['status'] === 'ai_verified') {
                Verification::create([
                    'issue_id' => $issue->id,
                    'moderation_passed' => true,
                    'moderation_reason' => null,
                    'category_match' => true,
                    'severity' => $data['severity'],
                    'is_duplicate' => false,
                    'duplicate_of_id' => null,
                    'notes' => 'Sample verification record created by the seeder.',
                    'checked_at' => $data['reported_at']->copy()->addHour(),
                ]);
            }
        }

        // Refresh cached ward stats from the real seeded data.
        foreach (Ward::all() as $ward) {
            $total = $ward->issues()->count();
            $open = $ward->issues()->open()->count();
            $resolved = $ward->issues()->where('status', 'resolved')->get();

            $ward->update([
                'open_issues_count' => $open,
                'avg_resolution_days' => $resolved->isNotEmpty()
                    ? round($resolved->avg(fn (Issue $i) => $i->reported_at->diffInDays($i->resolved_at)), 2)
                    : null,
                'resolution_rate' => $total > 0
                    ? round($resolved->count() / $total * 100, 2)
                    : null,
            ]);
        }
    }
}
