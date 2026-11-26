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

Implemented (all in `app/Services/GeminiService.php`, the only place that
reads `GEMINI_API_KEY`; the key is never logged and never reaches the
browser):

- `App\Jobs\VerifyIssueJob` — dispatched from `ReportController@store`,
  guarded by `class_exists`. One attempt only (`$tries = 1`); it never
  throws. Verification order: (a) **moderation first** — the photo goes to
  Gemini with `BLOCK_LOW_AND_ABOVE` safety settings; a vulgar result or a
  safety block rejects the issue and **deletes the stored photo**; (b) a
  structured-JSON call for category match, severity (1–5), a one-line
  summary and a BMC grievance draft (written to `ai_summary` /
  `grievance_text`, status `ai_verified`); (c) a duplicate check against
  same-category issues within ~200 m (bounding box + haversine in PHP, no
  extra AI call) recorded on the `Verification` row.
- `App\Http\Controllers\ChatController@message` — `POST /api/chat/message`.
  Persists the thread/messages, detects Marathi/Hindi/English, and on a
  confirmed draft creates the issue (`pending_review`, ward matched by
  location keyword against ward area names, K-East as the pilot default)
  and dispatches `VerifyIssueJob`. Never returns a 500 to the chat panel.
- `App\Http\Controllers\ChatController@voiceToken` — `POST /api/chat/voice-token`.
  Mints a short-lived **ephemeral token** server-side:
  `POST https://generativelanguage.googleapis.com/v1beta/auth_tokens`
  (header `x-goog-api-key`, body `uses: 1`, 30-minute `expireTime`,
  1-minute `newSessionExpireTime`, `liveConnectConstraints` locking the
  Live model to `gemini-3.8-live`, AUDIO-only responses and the WardWatch
  voice system instruction). Returns `{token, expires_at, model}`; the
  browser connects directly to
  `wss://generativelanguage.googleapis.com/ws/google.ai.generativelanguage.v1beta.GenerativeService.BidiGenerateContentConstrained?access_token=<token>`.
  See `public/js/gemini-live.js` (vanilla JS: mic start/stop, "listening…"
  state, 16 kHz PCM in / 24 kHz PCM out, interruption stops playback,
  transcriptions shown in the chat log).
- `App\Http\Controllers\TranslateController@translate` — `POST /api/translate`
  (hi/mr/en, via Gemini `generateContent`).
- `config/services.php` gained `'gemini' => ['key' => env('GEMINI_API_KEY'),
  'model' => env('GEMINI_MODEL', 'gemini-2.0-flash'), 'live_model' =>
  env('GEMINI_LIVE_MODEL', 'gemini-3.8-live')]`.
- Gemini `generateContent` endpoint used throughout:
  `POST https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent?key=...`

### Behaviour with NO key (`GEMINI_API_KEY` empty — the current state)

- Verification: `verifyIssue()` returns quietly; issues stay
  `pending_review` and no `Verification` row is written. Seeded sample
  issues (`photo_path` starting with `seed/`) and issues whose photo file
  is missing are also skipped entirely.
- Text chat: works via a rule-based fallback (canned answers for "how to
  report" / "what happens after" / ward questions, plus a guided intake:
  problem keyword → ask location → ask one-line description → preview →
  "yes" files the report). Verified in tinker with no key configured.
- Voice + translate: return clear errors, no fake behaviour —
  `POST /api/chat/voice-token` → 503 "Voice needs the AI key — add
  GEMINI_API_KEY to .env"; `POST /api/translate` → 503 "Translation
  needs the AI key". `gemini-live.js` shows the endpoint's error in the
  chat panel instead of opening a session.

### UNVERIFIED until a real `GEMINI_API_KEY` exists

- **Every live Gemini call**: `generateContent` (moderation, assessment,
  chat, translation) and the `auth_tokens` mint have never run against the
  real API. The request shapes follow the official docs
  (`https://aistudio.google.com/docs/live-api/ephemeral-tokens` and
  `https://aistudio.google.com/docs/live-api/get-started-websocket`,
  read 2026-11-26), but response parsing, safety-block handling and the
  Live WebSocket session have not been exercised end-to-end. First test
  with a key: report a real photo, watch `queue:work`, confirm the issue
  flips to `ai_verified` with a `Verification` row; then tap Voice and
  confirm a live audio round-trip.
- The Live token flow in particular is preview-status at Google, and the
  server rotates Live connections every 10–15 minutes; `gemini-live.js`
  reports that as "session ended — tap Voice to start again".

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
