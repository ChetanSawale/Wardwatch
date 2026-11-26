# WardWatch

WardWatch is a civic issue tracker for Mumbai. Citizens photograph local problems — potholes, uncollected garbage, waterlogging, broken streetlights — and the site tracks each report publicly by ward, so residents can see what was reported, what the AI check said, and how long an issue has been ignored. A public ward leaderboard, a weekly ward report, and an "ignored wall" for issues open 30+ days keep the pressure on, and a floating AI assistant (Marathi / Hindi / English, voice included) helps people file a report conversationally.

## Stack

- Laravel 13 (PHP 8.3), SQLite for local dev, MySQL in production
- Database queue (`QUEUE_CONNECTION=database`)
- Gemini API for AI verification, chat, and translation (added by the AI-services agent)
- Blade frontend (added by the frontend agent)

## Setup

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan storage:link
php artisan queue:work
php artisan serve
```

Environment notes:

- `DB_CONNECTION=sqlite`, `DB_DATABASE` points at `database/database.sqlite` (absolute path in `.env`).
- `GEMINI_API_KEY=` is empty by default. Put a real key in `.env` only — never commit one. Without it, AI features are inert.
- Uploaded report photos live on the `public` disk under `issues/`.

## Status — what works now

- Backend scaffold: 7 new migrations (wards, issues, verifications, weekly_reports, confirmations, chat_threads, chat_messages) plus Laravel's default users / cache / jobs tables.
- Models with relationships, an `Issue::days_open` accessor, and an `Issue::ignored()` scope (open 30+ days).
- Seeders: all 24 BMC wards and 15 realistic sample issues (mostly K-East / Andheri East, around real landmarks), plus one weekly report for K-East.
- All 13 routes defined in `routes/web.php`, and the four controllers for the pages that exist so far (`HomeController`, `IssueController`, `ReportController`, `WardController`).
- Report flow: photo upload + validation, issue created as `pending_review`, AI verification job dispatched when the job class exists.
- Confirm (community verification at 5 confirmations) and flag actions.

## Status — NOT yet built

- **Blade views are pending the frontend agent.** No views exist yet, so every page route currently 500s with "View not found". That is expected at this handoff stage, not a bug.
- **AI features are pending the AI-services agent** (see below).
- `php artisan route:list` fails until `ChatController` and `TranslateController` exist (Laravel reflects on controller classes). Route registration itself is verified — see `Route::getRoutes()` output in the handoff notes.

## AI features (added by AI-services agent)

<!-- AI-services agent: fill in this section when you add the AI layer. -->

- [ ] `App\Jobs\VerifyIssueJob` — AI verification of a new report (moderation first, then category/severity/duplicate check). Dispatched from `ReportController@store`, guarded by `class_exists`.
- [ ] `App\Http\Controllers\ChatController@message` — `POST /api/chat/message`.
- [ ] `App\Http\Controllers\ChatController@voiceToken` — `POST /api/chat/voice-token` (Gemini Live short-lived token; the key must never reach the browser).
- [ ] `App\Http\Controllers\TranslateController@translate` — `POST /api/translate`.
- [ ] `App\Services\GeminiService` (or equivalent) — the only place `GEMINI_API_KEY` is read.
- [ ] AI-generated `grievance_text` on issues (used by `IssueController@escalation`).

## Frontend handoff (route names + view variables)

| Route | Name | View | Variables |
|---|---|---|---|
| `GET /` | `home` | `home.index` | `$stats` (`open_count`, `avg_days`, `resolved_this_month`), `$wards` (ordered by `open_issues_count` desc), `$recentIssues` (latest 9, with `ward`), `$mapIssues` (`id`, `title`, `category`, `status`, `latitude`, `longitude`, `url`), `$ignored` (ignored scope, oldest first, max 5) |
| `GET /issues/{issue}` | `issues.show` | `issues.show` | `$issue` (with `ward`, `verification`, `confirmations_count`) |
| `GET /issues/{issue}/escalation` | `issues.escalation` | `issues.escalation` | `$issue`; `grievance_text` may be null — show a "generating" note |
| `GET /report` | `report.create` | `report.create` | `$wards`, `$categories` (`pothole`, `garbage`, `waterlogging`, `streetlight`, `drainage`, `footpath`, `other`) |
| `GET /wards` | `wards.index` | `wards.index` | `$wards` (ranked by `open_issues_count` desc) |
| `GET /wards/{ward}` | `wards.show` | `wards.show` | `$ward`, `$issues` (paginated 12, latest first), `$stats`, `$weeklyReport` (latest or null), `$responsible` (`corporator`, `ward_officer` — both `'Not verified yet'`, `verified` => `false`; show as clearly unverified) |
| `GET /wards/{ward}/weekly-report` | `wards.weekly-report` | `wards.weekly-report` | `$ward`, `$report` (latest `WeeklyReport`; never null — built on the fly if none saved) |

Notes for views: sample issue photos live at `public/images/seed/*.svg` and are referenced as `photo_path` values like `seed/pothole.svg`; `photo_path` may be null — handle it gracefully. The design direction is white primary, black + lime (`#C8F04A`) accent, Space Grotesk headings + Inter body.
