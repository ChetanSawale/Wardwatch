<?php

namespace App\Services;

use App\Models\ChatThread;
use App\Models\Issue;
use App\Models\Verification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * The ONLY place that talks to the Gemini API.
 *
 * The API key is read only from config('services.gemini.key') (i.e. the
 * GEMINI_API_KEY env var). It is never logged, never included in exception
 * messages, and never sent to the browser — the browser only ever receives
 * short-lived ephemeral tokens minted by mintLiveToken().
 *
 * The site must fully work without a key: every public method degrades
 * gracefully (verifyIssue leaves the issue pending_review, chatReply falls
 * back to a rule-based intake, translateText returns null, mintLiveToken
 * returns an error array). No method in this class lets an exception escape
 * to a caller in a way that breaks a request or a queue job.
 *
 * Endpoints used (Gemini Developer API, v1beta):
 * - generateContent:
 *   POST https://generativelanguage.googleapis.com/v1beta/models/{model}:generateContent
 * - Ephemeral Live token (per https://aistudio.google.com/docs/live-api/ephemeral-tokens):
 *   POST https://generativelanguage.googleapis.com/v1beta/auth_tokens
 *   with header "x-goog-api-key: <key>" and body
 *   {uses, expireTime, newSessionExpireTime, liveConnectConstraints}.
 *   The returned token.name is used by the browser at
 *   wss://generativelanguage.googleapis.com/ws/google.ai.generativelanguage.v1beta.GenerativeService.BidiGenerateContentConstrained?access_token=<token>
 */
class GeminiService
{
    private const GENERATE_BASE = 'https://generativelanguage.googleapis.com/v1beta/models/';

    private const AUTH_TOKENS_URL = 'https://generativelanguage.googleapis.com/v1beta/auth_tokens';

    /** Seconds a minted Live session may run (docs default: 30 minutes). */
    private const LIVE_SESSION_MINUTES = 30;

    /** Seconds the browser has to start a Live session with a minted token (docs default: 1 minute). */
    private const LIVE_NEW_SESSION_MINUTES = 1;

    public function isConfigured(): bool
    {
        return ! empty(config('services.gemini.key'));
    }

    private function model(): string
    {
        return (string) (config('services.gemini.model') ?: 'gemini-2.0-flash');
    }

    private function liveModel(): string
    {
        return (string) (config('services.gemini.live_model') ?: 'gemini-3.8-live');
    }

    // ------------------------------------------------------------------
    // Low-level generateContent helpers
    // ------------------------------------------------------------------

    /**
     * Call generateContent and return the decoded JSON body, or null on any
     * failure (network error, non-2xx, malformed JSON). Never throws, never
     * logs the key.
     */
    private function generateContent(array $contents, ?string $systemInstruction = null, array $generationConfig = [], array $safetySettings = []): ?array
    {
        if (! $this->isConfigured()) {
            return null;
        }

        $url = self::GENERATE_BASE.$this->model().':generateContent';

        $payload = ['contents' => $contents];

        if ($systemInstruction !== null && $systemInstruction !== '') {
            $payload['systemInstruction'] = ['parts' => [['text' => $systemInstruction]]];
        }

        if ($generationConfig !== []) {
            $payload['generationConfig'] = $generationConfig;
        }

        if ($safetySettings !== []) {
            $payload['safetySettings'] = $safetySettings;
        }

        try {
            // The key travels as a query parameter, exactly as the Gemini
            // REST docs specify for generateContent. It is never logged.
            $response = Http::timeout(60)
                ->acceptJson()
                ->post($url.'?key='.urlencode((string) config('services.gemini.key')), $payload);

            if (! $response->successful()) {
                Log::warning('Gemini generateContent failed', ['status' => $response->status()]);

                return null;
            }

            $data = $response->json();

            return is_array($data) ? $data : null;
        } catch (Throwable $e) {
            Log::warning('Gemini generateContent error: '.$e->getMessage());

            return null;
        }
    }

    /** Pull the model's text out of a generateContent response, or null. */
    private function extractText(?array $data): ?string
    {
        $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? null;

        if (! is_string($text) || trim($text) === '') {
            return null;
        }

        return $text;
    }

    /**
     * Extract a JSON object from model text. Accepts raw JSON, a ```json
     * fenced block, or JSON embedded in surrounding prose.
     */
    private function extractJson(?string $text): ?array
    {
        if ($text === null) {
            return null;
        }

        $cleaned = trim($text);

        // Strip a ```json ... ``` fence if present.
        if (preg_match('/```(?:json)?\s*(.*?)```/s', $cleaned, $m)) {
            $cleaned = trim($m[1]);
        }

        $decoded = json_decode($cleaned, true);

        if (is_array($decoded)) {
            return $decoded;
        }

        // Fall back to the first {...} span in the text.
        if (preg_match('/\{.*\}/s', $cleaned, $m)) {
            $decoded = json_decode($m[0], true);

            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return null;
    }

    private function jsonGenerationConfig(): array
    {
        return ['responseMimeType' => 'application/json'];
    }

    // ------------------------------------------------------------------
    // Issue verification
    // ------------------------------------------------------------------

    /**
     * Verify one issue. Order of checks, exactly as specified:
     *   (a) moderation FIRST (photo) — vulgar/blocked => rejected + photo deleted;
     *   (b) structured verification (category/severity/summary/grievance);
     *   (c) duplicate check against nearby same-category issues (no AI call).
     *
     * Silently returns (leaving the issue pending_review) when there is no
     * real photo to check, no key is configured, or any API call fails.
     * Never throws.
     */
    public function verifyIssue(Issue $issue): void
    {
        try {
            $this->runVerification($issue);
        } catch (Throwable $e) {
            // Never let verification break the job/request. The key is
            // never part of this message (it is never in an exception here).
            Log::warning('Gemini verifyIssue failed for issue '.$issue->id.': '.$e->getMessage());
        }
    }

    private function runVerification(Issue $issue): void
    {
        $photoPath = (string) ($issue->photo_path ?? '');

        // No photo, or a seeded sample illustration: skip AI entirely.
        if ($photoPath === '' || str_starts_with($photoPath, 'seed/')) {
            return;
        }

        if (! Storage::disk('public')->exists($photoPath)) {
            return;
        }

        if (! $this->isConfigured()) {
            return;
        }

        $photoBytes = Storage::disk('public')->get($photoPath);

        if ($photoBytes === null || $photoBytes === '') {
            return;
        }

        $mimeType = Storage::disk('public')->mimeType($photoPath) ?: 'image/jpeg';

        $photoPart = [
            'inlineData' => [
                'mimeType' => $mimeType,
                'data' => base64_encode($photoBytes),
            ],
        ];

        // --- (a) MODERATION FIRST -------------------------------------
        $moderation = $this->moderatePhoto($photoPart);

        if ($moderation === null) {
            // API call failed or response unparseable: leave pending_review.
            return;
        }

        if ($moderation['vulgar']) {
            Verification::create([
                'issue_id' => $issue->id,
                'moderation_passed' => false,
                'moderation_reason' => $moderation['reason'],
                'category_match' => false,
                'checked_at' => now(),
            ]);

            $issue->update(['status' => 'rejected']);

            // Do not keep rejected photos.
            Storage::disk('public')->delete($photoPath);

            return;
        }

        // --- (b) STRUCTURED VERIFICATION ------------------------------
        $check = $this->assessIssue($issue, $photoPart);

        if ($check === null) {
            // API call failed or response unparseable: leave pending_review.
            return;
        }

        $verification = Verification::create([
            'issue_id' => $issue->id,
            'moderation_passed' => true,
            'moderation_reason' => null,
            'category_match' => (bool) ($check['category_match'] ?? false),
            'severity' => $this->clampSeverity($check['severity'] ?? null),
            'checked_at' => now(),
        ]);

        $issue->update([
            'ai_summary' => $check['summary'] ?? null,
            'grievance_text' => $check['grievance'] ?? null,
            'severity' => $this->clampSeverity($check['severity'] ?? null),
            'status' => 'ai_verified',
        ]);

        // --- (c) DUPLICATE CHECK (no AI call) --------------------------
        $this->checkDuplicate($issue, $verification);
    }

    /**
     * Moderation call. Returns ['vulgar' => bool, 'reason' => string] or
     * null when the call failed / the response could not be parsed.
     * A safety block (finishReason SAFETY or promptFeedback.blockReason)
     * counts as vulgar.
     */
    private function moderatePhoto(array $photoPart): ?array
    {
        $safetySettings = [];
        foreach ([
            'HARM_CATEGORY_SEXUALLY_EXPLICIT',
            'HARM_CATEGORY_HATE_SPEECH',
            'HARM_CATEGORY_HARASSMENT',
            'HARM_CATEGORY_DANGEROUS_CONTENT',
        ] as $category) {
            $safetySettings[] = ['category' => $category, 'threshold' => 'BLOCK_LOW_AND_ABOVE'];
        }

        $data = $this->generateContent(
            [[
                'role' => 'user',
                'parts' => [
                    $photoPart,
                    ['text' => 'You are a content moderator for WardWatch, a Mumbai civic issue tracker. '
                        .'Look at this photo. Does it contain vulgar, sexually explicit, hateful, harassing, '
                        .'or otherwise inappropriate content, or anything that is clearly not a civic issue '
                        .'(a person\'s private photo, a screenshot, a meme)? Reply with strict JSON only, '
                        .'no other text: {"vulgar": true or false, "reason": "one short plain reason"}.'],
                ],
            ]],
            null,
            $this->jsonGenerationConfig(),
            $safetySettings
        );

        if ($data === null) {
            return null;
        }

        // API-level safety block: treat as failing moderation.
        $blockedReason = $data['promptFeedback']['blockReason'] ?? null;
        $finishReason = $data['candidates'][0]['finishReason'] ?? null;

        if ($blockedReason !== null || $finishReason === 'SAFETY') {
            return [
                'vulgar' => true,
                'reason' => 'Blocked by the safety filter.',
            ];
        }

        $parsed = $this->extractJson($this->extractText($data));

        if ($parsed === null || ! array_key_exists('vulgar', $parsed)) {
            return null;
        }

        return [
            'vulgar' => (bool) $parsed['vulgar'],
            'reason' => (string) ($parsed['reason'] ?? 'Flagged by the moderation check.'),
        ];
    }

    /**
     * Structured verification call. Returns the parsed JSON array or null
     * when the call failed / the response could not be parsed.
     */
    private function assessIssue(Issue $issue, array $photoPart): ?array
    {
        $prompt = 'You are the WardWatch AI verifier for Mumbai civic issues. '
            .'A citizen reported this issue. Reported category: '.$issue->category.'. '
            .'Location: '.$issue->location_text.'. '
            .'Description: '.$issue->description.'. '
            .'Look at the photo and the report. Reply with strict JSON only, no other text: '
            .'{"category_match": true or false (does the photo show the reported category of problem), '
            .'"category": "the category the photo actually shows, one of: pothole, garbage, waterlogging, streetlight, drainage, footpath, other", '
            .'"severity": 1 to 5 (1 minor, 5 urgent/dangerous), '
            .'"summary": "one plain-language line describing what the photo shows", '
            .'"grievance": "a short formal grievance draft to the BMC about this issue, using ONLY the facts given here — location, category and description. No invented details."}';

        $data = $this->generateContent(
            [[
                'role' => 'user',
                'parts' => [$photoPart, ['text' => $prompt]],
            ]],
            null,
            $this->jsonGenerationConfig()
        );

        if ($data === null) {
            return null;
        }

        $parsed = $this->extractJson($this->extractText($data));

        if ($parsed === null) {
            return null;
        }

        // The reported category is only trusted if the photo shows it.
        if (! in_array($parsed['category'] ?? '', Issue::CATEGORIES, true)) {
            $parsed['category'] = $issue->category;
        }

        return $parsed;
    }

    private function clampSeverity(mixed $value): ?int
    {
        if (! is_numeric($value)) {
            return null;
        }

        return max(1, min(5, (int) $value));
    }

    /**
     * Find same-category issues within ~200m. Bounding box first, then an
     * exact haversine distance in PHP. Marks the verification as a
     * duplicate of the nearest candidate. The issue stays ai_verified.
     */
    private function checkDuplicate(Issue $issue, Verification $verification): void
    {
        if ($issue->latitude === null || $issue->longitude === null) {
            return;
        }

        $lat = (float) $issue->latitude;
        $lng = (float) $issue->longitude;

        // ~200m in degrees latitude; longitude scaled by cos(latitude).
        $latDelta = 200 / 111320;
        $lngDelta = 200 / (111320 * max(0.2, cos(deg2rad($lat))));

        $candidates = Issue::query()
            ->where('id', '!=', $issue->id)
            ->where('category', $issue->category)
            ->whereNotIn('status', ['rejected'])
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->whereBetween('latitude', [$lat - $latDelta, $lat + $latDelta])
            ->whereBetween('longitude', [$lng - $lngDelta, $lng + $lngDelta])
            ->orderBy('reported_at', 'desc')
            ->get();

        $nearest = null;
        $nearestDistance = null;

        foreach ($candidates as $candidate) {
            $distance = $this->haversineMetres(
                $lat, $lng,
                (float) $candidate->latitude, (float) $candidate->longitude
            );

            if ($distance <= 200 && ($nearestDistance === null || $distance < $nearestDistance)) {
                $nearest = $candidate;
                $nearestDistance = $distance;
            }
        }

        if ($nearest !== null) {
            $verification->update([
                'is_duplicate' => true,
                'duplicate_of_id' => $nearest->id,
                'notes' => trim(($verification->notes ? $verification->notes."\n" : '')
                    .'Possible duplicate of issue #'.$nearest->id
                    .' ('.$nearest->location_text.', about '.(int) round($nearestDistance ?? 0).'m away).'),
            ]);
        }
    }

    private function haversineMetres(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadius = 6371000; // metres
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $earthRadius * asin(min(1, sqrt($a)));
    }

    // ------------------------------------------------------------------
    // Conversational complaint intake (chat)
    // ------------------------------------------------------------------

    /**
     * One turn of the complaint-intake chat.
     *
     * Returns ['reply' => string, 'draft' => ?array, 'confirmed' => bool].
     * 'draft' is only set (with 'confirmed' => true) once the user has
     * confirmed a preview of the report. The draft shape is
     * ['category', 'location_text', 'description', 'language'].
     *
     * With a key, Gemini does the conversation; without one, a rule-based
     * fallback handles it (see fallbackChatReply()).
     */
    public function chatReply(string $message, ?string $threadId, string $language): array
    {
        $language = in_array($language, ['en', 'hi', 'mr'], true) ? $language : 'en';

        if (! $this->isConfigured()) {
            return $this->fallbackChatReply($message, $threadId, $language);
        }

        try {
            return $this->geminiChatReply($message, $threadId, $language);
        } catch (Throwable $e) {
            Log::warning('Gemini chatReply error: '.$e->getMessage());

            return $this->fallbackChatReply($message, $threadId, $language);
        }
    }

    private function geminiChatReply(string $message, ?string $threadId, string $language): array
    {
        $languageName = ['en' => 'English', 'hi' => 'Hindi', 'mr' => 'Marathi'][$language];

        $systemPrompt = 'You are the WardWatch assistant, helping Mumbai citizens report civic problems '
            .'(potholes, uncollected garbage, waterlogging, broken streetlights, drainage, footpaths). '
            .'Speak in '.$languageName.' (the user\'s language). Be short, plain and friendly. '
            .'Ask ONE question at a time. Collect, in order: (1) what the problem is, '
            .'(2) where it is — an area or landmark is enough, (3) whether they have a photo of it. '
            .'When you have the problem and the location, present a short preview of the report and ask '
            .'the user to confirm it. Only create the post after the user confirms. '
            .'When the user confirms, end your reply with a JSON block on its own lines, exactly like this: '
            .'```json {"action":"create_issue","category":"pothole|garbage|waterlogging|streetlight|drainage|footpath|other",'
            .'"location_text":"...","description":"...","language":"'.$language.'"}``` '
            .'Use only facts the user gave you. Never invent a location or details. '
            .'If the user asks something else, answer briefly and steer back to reporting.';

        $contents = $this->threadHistoryAsContents($threadId);
        $contents[] = ['role' => 'user', 'parts' => [['text' => $message]]];

        $data = $this->generateContent($contents, $systemPrompt);

        $text = $this->extractText($data);

        if ($text === null) {
            return $this->fallbackChatReply($message, $threadId, $language);
        }

        return $this->splitDraftFromReply($text, $language);
    }

    /** Load the last few messages of a thread as Gemini contents (roles user/model). */
    private function threadHistoryAsContents(?string $threadId): array
    {
        if ($threadId === null || $threadId === '') {
            return [];
        }

        $thread = ChatThread::where('thread_id', $threadId)->first();

        if ($thread === null) {
            return [];
        }

        $contents = [];

        foreach ($thread->messages()->orderBy('id')->take(12)->get() as $msg) {
            $contents[] = [
                'role' => $msg->role === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => $msg->content]],
            ];
        }

        return $contents;
    }

    /**
     * Pull a trailing ```json {"action":"create_issue",...}``` block out of
     * a reply. Returns the visible reply plus draft/confirmed.
     */
    private function splitDraftFromReply(string $text, string $language): array
    {
        $draft = null;
        $confirmed = false;
        $visible = $text;

        if (preg_match('/```json\s*(\{.*?\})\s*```/s', $text, $m)) {
            $parsed = json_decode($m[1], true);

            if (is_array($parsed)
                && ($parsed['action'] ?? null) === 'create_issue'
                && ! empty($parsed['location_text'])
                && ! empty($parsed['description'])
            ) {
                $draft = [
                    'category' => in_array($parsed['category'] ?? '', Issue::CATEGORIES, true)
                        ? $parsed['category']
                        : 'other',
                    'location_text' => mb_substr((string) $parsed['location_text'], 0, 255),
                    'description' => mb_substr((string) $parsed['description'], 0, 280),
                    'language' => $language,
                ];
                $confirmed = true;
            }

            // Strip the JSON block from the visible reply either way.
            $visible = trim(str_replace($m[0], '', $text));
        }

        return [
            'reply' => $visible !== '' ? $visible : $text,
            'draft' => $draft,
            'confirmed' => $confirmed,
        ];
    }

    // ------------------------------------------------------------------
    // Rule-based fallback chat (no key) — text chat works without AI.
    // ------------------------------------------------------------------

    /**
     * Guided intake without Gemini. State is derived from the thread's
     * message history: the first user message naming a problem gives the
     * category; the next user message after that is the location; the one
     * after that is a one-line description. A "yes"/"confirm" then files it.
     * Common questions are answered from a small canned map.
     */
    private function fallbackChatReply(string $message, ?string $threadId, string $language): array
    {
        $t = $this->fallbackTemplates($language);
        $lower = mb_strtolower(trim($message));

        // --- Canned answers to common doubts ----------------------------
        if (preg_match('/\b(how (do i|to)|kaise|kasa|कैसे|कसं)\b.*\b(report|file|complaint)\b/u', $lower)
            || str_contains($lower, 'how to report')
            || str_contains($lower, 'report kaise')
            || str_contains($lower, 'report kasa')) {
            return ['reply' => $t['how_to_report'], 'draft' => null, 'confirmed' => false];
        }

        if (preg_match('/\b(what happens|after (i|i|we) report|status|track|kya hota|काय होतं)\b/u', $lower)
            || str_contains($lower, 'what happens after')) {
            return ['reply' => $t['after_report'], 'draft' => null, 'confirmed' => false];
        }

        if (preg_match('/\b(ward|my ward|check.*ward|माझा वॉर्ड|वार्ड)\b/u', $lower)) {
            return ['reply' => $t['ward'], 'draft' => null, 'confirmed' => false];
        }

        // A greeting that also names a problem ("hi, there is a pothole…")
        // is a complaint, not a greeting.
        if (preg_match('/^(hi|hello|hey|namaste|namaskar|नमस्ते|नमस्कार)\b/u', $lower)
            && $this->detectCategory($message) === null) {
            return ['reply' => $t['greeting'], 'draft' => null, 'confirmed' => false];
        }

        // --- Guided intake ----------------------------------------------
        $userMessages = $this->threadUserMessages($threadId);
        $userMessages[] = $message; // include the current message

        $category = null;
        $categoryIndex = null;
        $location = null;
        $description = null;

        foreach ($userMessages as $i => $userMessage) {
            $found = $this->detectCategory($userMessage);

            if ($category === null && $found !== null) {
                $category = $found;
                $categoryIndex = $i;

                // The problem and the place may be in one message
                // ("pothole near Andheri station").
                $rest = trim($this->stripCategoryWords($userMessage));
                if ($rest !== '' && ! $this->isConfirmation($rest) && mb_strlen($rest) >= 3) {
                    $location = $rest;
                }

                continue;
            }

            if ($category !== null && $i > $categoryIndex) {
                if ($this->isConfirmation($userMessage)) {
                    continue;
                }

                if ($location === null) {
                    $location = trim($userMessage);
                } elseif ($description === null) {
                    $description = trim($userMessage);
                }
            }
        }

        // Confirmation: file the report.
        if ($this->isConfirmation($message) && $category !== null && $location !== null) {
            return [
                'reply' => $t['filed'],
                'draft' => [
                    'category' => $category,
                    'location_text' => mb_substr($location, 0, 255),
                    'description' => mb_substr($description ?? ($category.' reported at '.$location), 0, 280),
                    'language' => $language,
                ],
                'confirmed' => true,
            ];
        }

        if ($category === null) {
            return ['reply' => $t['ask_problem'], 'draft' => null, 'confirmed' => false];
        }

        if ($location === null) {
            return [
                'reply' => str_replace('{category}', $this->categoryLabel($category, $language), $t['ask_location']),
                'draft' => null,
                'confirmed' => false,
            ];
        }

        if ($description === null) {
            return [
                'reply' => str_replace(
                    ['{category}', '{location}'],
                    [$this->categoryLabel($category, $language), $location],
                    $t['ask_description']
                ),
                'draft' => null,
                'confirmed' => false,
            ];
        }

        // We have everything: show a preview and ask to confirm.
        return [
            'reply' => str_replace(
                ['{category}', '{location}', '{description}'],
                [$this->categoryLabel($category, $language), $location, $description],
                $t['preview']
            ),
            'draft' => null,
            'confirmed' => false,
        ];
    }

    private function threadUserMessages(?string $threadId): array
    {
        if ($threadId === null || $threadId === '') {
            return [];
        }

        $thread = ChatThread::where('thread_id', $threadId)->first();

        if ($thread === null) {
            return [];
        }

        return $thread->messages()
            ->where('role', 'user')
            ->orderBy('id')
            ->pluck('content')
            ->all();
    }

    /** Map a message to a category by keyword (English / Hindi / Marathi). */
    private function detectCategory(string $message): ?string
    {
        $lower = mb_strtolower($message);

        $keywords = [
            'pothole' => ['pothole', 'khadda', 'खड्डा', 'gaddha', 'गड्ढा', 'road hole', 'crater'],
            'garbage' => ['garbage', 'kachra', 'कचरा', 'trash', 'waste', 'dump', 'litter'],
            'waterlogging' => ['waterlog', 'water log', 'pani', 'पाणी', 'flooding', 'flood', 'stagnant water'],
            'streetlight' => ['streetlight', 'street light', 'diva', 'दिवा', 'light not working', 'lamp'],
            'drainage' => ['drain', 'drainage', 'gutter', 'नाली', 'sewer', 'nala', 'नाला'],
            'footpath' => ['footpath', 'sidewalk', 'pavement', 'फुटपाथ'],
        ];

        foreach ($keywords as $category => $words) {
            foreach ($words as $word) {
                if (str_contains($lower, $word)) {
                    return $category;
                }
            }
        }

        return null;
    }

    private function stripCategoryWords(string $message): string
    {
        $cleaned = $message;

        foreach (['pothole', 'khadda', 'खड्डा', 'gaddha', 'गड्ढा', 'garbage', 'kachra', 'कचरा', 'trash', 'waste',
            'waterlogging', 'waterlog', 'pani', 'पाणी', 'flooding', 'flood', 'streetlight', 'street light',
            'diva', 'दिवा', 'drain', 'drainage', 'gutter', 'नाली', 'sewer', 'nala', 'नाला',
            'footpath', 'sidewalk', 'pavement', 'फुटपाथ'] as $word) {
            $cleaned = str_ireplace($word, '', $cleaned);
        }

        // Drop filler words left behind ("there is a", "near", "at", "a", "an").
        $cleaned = (string) preg_replace('/\b(there is|there\'s|is a|is an|a|an|the|near|at|on|in|please|piling up|piled up|not working|mala|मला)\b/iu', ' ', $cleaned);

        return trim((string) preg_replace('/\s+/', ' ', $cleaned));
    }

    private function isConfirmation(string $message): bool
    {
        $lower = mb_strtolower(trim($message));

        return (bool) preg_match('/^(yes|yeah|yep|confirm|confirmed|ok|okay|haan|ha|ho|हो|होय|confirm kara|yes please|please file|file it|submit)([.! ]*)$/u', $lower);
    }

    private function categoryLabel(string $category, string $language): string
    {
        $labels = [
            'en' => [
                'pothole' => 'pothole', 'garbage' => 'garbage', 'waterlogging' => 'waterlogging',
                'streetlight' => 'streetlight', 'drainage' => 'drainage', 'footpath' => 'footpath', 'other' => 'issue',
            ],
            'hi' => [
                'pothole' => 'गड्ढा', 'garbage' => 'कचरा', 'waterlogging' => 'जलभराव',
                'streetlight' => 'स्ट्रीट लाइट', 'drainage' => 'नाली', 'footpath' => 'फुटपाथ', 'other' => 'समस्या',
            ],
            'mr' => [
                'pothole' => 'खड्डा', 'garbage' => 'कचरा', 'waterlogging' => 'पाणी साचणे',
                'streetlight' => 'स्ट्रीट लाइट', 'drainage' => 'नाली', 'footpath' => 'फुटपाथ', 'other' => 'समस्या',
            ],
        ];

        return $labels[$language][$category] ?? $labels['en'][$category] ?? $category;
    }

    private function fallbackTemplates(string $language): array
    {
        $templates = [
            'en' => [
                'greeting' => 'Hello! I can help you report a civic problem — a pothole, garbage, waterlogging, a broken streetlight, drainage or a footpath issue. What is the problem?',
                'ask_problem' => 'What is the problem? For example: a pothole, uncollected garbage, waterlogging, a broken streetlight, a blocked drain, or a broken footpath.',
                'ask_location' => 'Got it — a {category}. Where is it? An area or a nearby landmark is enough, for example "near Andheri station".',
                'ask_description' => 'Thanks. A {category} at {location} — can you describe it in one line? For example, how big it is or how long it has been there.',
                'preview' => "Here is your report preview:\n• Problem: {category}\n• Where: {location}\n• Details: {description}\n\nShall I file this report? Reply \"yes\" to confirm, or tell me what to change.",
                'filed' => 'Done — I have filed your report. You can track it on its issue page.',
                'how_to_report' => 'You can report a problem from the Report form (photo, category, location and a short description). Or just tell me here — the problem and where it is — and I will file it for you.',
                'after_report' => 'After you report, the photo is checked (when the AI check is available), then the report is tracked publicly by ward, so everyone can see how long it stays open.',
                'ward' => 'You can see your ward on the Wards page — each ward lists its open issues and how long they have been waiting.',
            ],
            'hi' => [
                'greeting' => 'नमस्ते! मैं आपकी मदद कर सकता हूँ — गड्ढा, कचरा, जलभराव, खराब स्ट्रीट लाइट, नाली या फुटपाथ की समस्या रिपोर्ट करने में। समस्या क्या है?',
                'ask_problem' => 'समस्या क्या है? जैसे: गड्ढा, कचरा, जलभराव, खराब स्ट्रीट लाइट, बंद नाली, या टूटा फुटपाथ।',
                'ask_location' => 'समझ गया — {category}। यह कहाँ है? इलाका या पास का landmark ही काफी है, जैसे "अंधेरी स्टेशन के पास"।',
                'ask_description' => 'धन्यवाद। {location} में {category} — एक लाइन में बताइए, जैसे कितना बड़ा है या कब से है।',
                'preview' => "आपकी रिपोर्ट का पूर्वावलोकन:\n• समस्या: {category}\n• स्थान: {location}\n• विवरण: {description}\n\nक्या मैं यह रिपोर्ट दर्ज कर दूँ? पुष्टि के लिए \"हाँ\" लिखें, या बताइए क्या बदलना है।",
                'filed' => 'हो गया — आपकी रिपोर्ट दर्ज कर दी गई है। आप इसे issue page पर देख सकते हैं।',
                'how_to_report' => 'आप Report form से समस्या दर्ज कर सकते हैं (फोटो, श्रेणी, स्थान और छोटा विवरण)। या मुझे यहाँ बताइए — समस्या और स्थान — मैं आपके लिए दर्ज कर दूँगा।',
                'after_report' => 'रिपोर्ट के बाद फोटो की जाँच होती है (जब AI जाँच उपलब्ध हो), फिर रिपोर्ट ward के अनुसार सार्वजनिक रूप से ट्रैक होती है।',
                'ward' => 'अपना ward Wards page पर देख सकते हैं — हर ward में उसके खुले मुद्दे और उनकी प्रतीक्षा अवधि दिखती है।',
            ],
            'mr' => [
                'greeting' => 'नमस्कार! मी तुम्हाला मदत करू शकतो — खड्डा, कचरा, पाणी साचणे, बंद स्ट्रीट लाइट, नाली किंवा फुटपाथची समस्या नोंदवायला. समस्या काय आहे?',
                'ask_problem' => 'समस्या काय आहे? उदाहरण: खड्डा, कचरा, पाणी साचणे, बंद स्ट्रीट लाइट, बंद नाली, किंवा तुटलेला फुटपाथ.',
                'ask_location' => 'समजलं — {category}. हे कुठे आहे? परिसर किंवा जवळची खूण पुरेशी आहे, उदाहरण "अंधेरी स्टेशनजवळ".',
                'ask_description' => 'धन्यवाद. {location} येथे {category} — एका ओळीत सांगा, उदाहरणार्थ किती मोठा आहे किंवा केव्हापासून आहे.',
                'preview' => "तुमच्या तक्रारीचा आढावा:\n• समस्या: {category}\n• ठिकाण: {location}\n• तपशील: {description}\n\nमी ही तक्रार नोंदवू का? खात्रीसाठी \"होय\" लिहा, किंवा काय बदलायचं ते सांगा.",
                'filed' => 'झालं — तुमची तक्रार नोंदवली आहे. तुम्ही ती issue page वर पाहू शकता.',
                'how_to_report' => 'तुम्ही Report form वरून समस्या नोंदवू शकता (फोटो, प्रकार, ठिकाण आणि छोटे वर्णन). किंवा मला इथेच सांगा — समस्या आणि ठिकाण — मी तुमच्यासाठी नोंदवतो.',
                'after_report' => 'तक्रार केल्यावर फोटो तपासला जातो (जेव्हा AI तपासणी उपलब्ध असेल), मग तक्रार ward नुसार सार्वजनिकरित्या दिसते.',
                'ward' => 'तुमचा ward Wards page वर पाहू शकता — प्रत्येक ward मध्ये त्याचे प्रलंबित मुद्दे आणि प्रतीक्षा कालावधी दिसतो.',
            ],
        ];

        return $templates[$language] ?? $templates['en'];
    }

    // ------------------------------------------------------------------
    // Translation
    // ------------------------------------------------------------------

    /**
     * Translate text to hi / mr / en. Returns the translated text, or null
     * when there is no key or the call fails. Never throws.
     */
    public function translateText(string $text, string $targetLang): ?string
    {
        if (! $this->isConfigured()) {
            return null;
        }

        $targetLang = in_array($targetLang, ['hi', 'mr', 'en'], true) ? $targetLang : 'en';
        $languageName = ['hi' => 'Hindi', 'mr' => 'Marathi', 'en' => 'English'][$targetLang];

        try {
            $data = $this->generateContent(
                [[
                    'role' => 'user',
                    'parts' => [[
                        'text' => 'Translate the following text to '.$languageName
                            .'. Reply with only the translated text, no explanation, no quotation marks: '.$text,
                    ]],
                ]],
                null,
                ['temperature' => 0.3]
            );

            $translated = $this->extractText($data);

            return $translated !== null ? trim($translated) : null;
        } catch (Throwable $e) {
            Log::warning('Gemini translateText error: '.$e->getMessage());

            return null;
        }
    }

    // ------------------------------------------------------------------
    // Gemini Live voice — ephemeral token
    // ------------------------------------------------------------------

    /**
     * Mint a short-lived ephemeral token for the browser's direct Gemini
     * Live WebSocket session, per the official docs:
     * https://aistudio.google.com/docs/live-api/ephemeral-tokens
     *
     * POST https://generativelanguage.googleapis.com/v1beta/auth_tokens
     * with header "x-goog-api-key: <key>" (server side only) and body
     * {uses: 1, expireTime, newSessionExpireTime, liveConnectConstraints}.
     *
     * The token is locked to one Live session with the WardWatch Live model,
     * AUDIO responses only, and the WardWatch voice system instruction, so
     * the browser cannot reconfigure the session (no tools, no code
     * execution). The real API key never leaves the server.
     *
     * Returns ['token' => string, 'expires_at' => ISO8601, 'model' => string]
     * or ['error' => string] on any failure. Never throws.
     */
    public function mintLiveToken(): array
    {
        if (! $this->isConfigured()) {
            return ['error' => 'Voice needs the AI key — add GEMINI_API_KEY to .env'];
        }

        $now = now()->utc();
        $expireAt = $now->copy()->addMinutes(self::LIVE_SESSION_MINUTES)->toIso8601String();
        $newSessionAt = $now->copy()->addMinutes(self::LIVE_NEW_SESSION_MINUTES)->toIso8601String();

        try {
            $response = Http::timeout(30)
                ->acceptJson()
                ->withHeader('x-goog-api-key', (string) config('services.gemini.key'))
                ->post(self::AUTH_TOKENS_URL, [
                    'uses' => 1,
                    'expireTime' => $expireAt,
                    'newSessionExpireTime' => $newSessionAt,
                    'liveConnectConstraints' => [
                        'model' => 'models/'.$this->liveModel(),
                        'config' => [
                            'sessionResumption' => new \stdClass(),
                            'responseModalities' => ['AUDIO'],
                            'inputAudioTranscription' => new \stdClass(),
                            'outputAudioTranscription' => new \stdClass(),
                            'systemInstruction' => [
                                'parts' => [[
                                    'text' => 'You are the WardWatch voice assistant, helping Mumbai citizens report '
                                        .'civic problems (potholes, garbage, waterlogging, broken streetlights, '
                                        .'drainage, footpaths). Speak in the user\'s language — Marathi, Hindi or '
                                        .'English. Be short and plain. Ask one question at a time: what the problem '
                                        .'is, then where it is (an area or landmark is enough). Never invent details.',
                                ]],
                            ],
                        ],
                    ],
                ]);

            if (! $response->successful()) {
                Log::warning('Gemini auth_tokens failed', ['status' => $response->status()]);

                return ['error' => 'Gemini Live token request failed (HTTP '.$response->status().'). Voice is unavailable right now.'];
            }

            $tokenName = $response->json('name');

            if (! is_string($tokenName) || $tokenName === '') {
                return ['error' => 'Gemini Live returned no token. Voice is unavailable right now.'];
            }

            return [
                'token' => $tokenName,
                'expires_at' => $expireAt,
                'model' => $this->liveModel(),
            ];
        } catch (Throwable $e) {
            Log::warning('Gemini mintLiveToken error: '.$e->getMessage());

            return ['error' => 'Gemini Live token request failed. Voice is unavailable right now.'];
        }
    }
}
