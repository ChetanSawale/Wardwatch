<?php

namespace App\Http\Controllers;

use App\Jobs\VerifyIssueJob;
use App\Models\ChatThread;
use App\Models\Issue;
use App\Models\Ward;
use App\Services\GeminiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

class ChatController extends Controller
{
    public function __construct(private GeminiService $gemini) {}

    /**
     * POST /api/chat/message
     * Body: {message, thread_id?, language?}
     * Returns {reply, thread_id, draft?, issue_created, issue_url?}.
     * Never returns a 500 to the chat panel — any unexpected failure gets
     * a friendly fallback reply.
     */
    public function message(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
            'thread_id' => ['nullable', 'uuid'],
            'language' => ['nullable', 'in:en,hi,mr'],
        ]);

        $sessionKey = $request->session()->getId() ?: 'anon-'.Str::random(16);

        $thread = $this->findOrCreateThread($validated['thread_id'] ?? null, $sessionKey);

        $language = $validated['language'] ?? $this->detectLanguage($validated['message']);

        if ($thread->language !== $language) {
            $thread->update(['language' => $language]);
        }

        $thread->messages()->create([
            'role' => 'user',
            'content' => $validated['message'],
        ]);

        try {
            $result = $this->gemini->chatReply($validated['message'], $thread->thread_id, $language);
        } catch (Throwable $e) {
            // Last-resort guard: the chat panel must always get a reply.
            $result = [
                'reply' => $this->fallbackReply($language),
                'draft' => null,
                'confirmed' => false,
            ];
        }

        $reply = (string) ($result['reply'] ?? $this->fallbackReply($language));
        $draft = $result['draft'] ?? null;

        if (! empty($result['confirmed']) && is_array($draft)) {
            $issue = $this->createIssueFromDraft($draft, $language);

            $thread->messages()->create([
                'role' => 'assistant',
                'content' => $reply,
            ]);

            return response()->json([
                'reply' => $reply,
                'thread_id' => $thread->thread_id,
                'draft' => null,
                'issue_created' => true,
                'issue_url' => route('issues.show', $issue),
            ]);
        }

        $thread->messages()->create([
            'role' => 'assistant',
            'content' => $reply,
        ]);

        return response()->json([
            'reply' => $reply,
            'thread_id' => $thread->thread_id,
            'draft' => $draft,
            'issue_created' => false,
        ]);
    }

    /**
     * POST /api/chat/voice-token
     * Returns {token, expires_at, model} — the short-lived ephemeral token
     * the browser uses for its direct Gemini Live WebSocket session.
     * The real GEMINI_API_KEY never leaves the server.
     */
    public function voiceToken(): JsonResponse
    {
        if (! $this->gemini->isConfigured()) {
            return response()->json(
                ['error' => 'Voice needs the AI key — add GEMINI_API_KEY to .env'],
                503
            );
        }

        $result = $this->gemini->mintLiveToken();

        if (isset($result['error'])) {
            return response()->json(['error' => $result['error']], 501);
        }

        return response()->json([
            'token' => $result['token'],
            'expires_at' => $result['expires_at'],
            'model' => $result['model'],
        ]);
    }

    private function findOrCreateThread(?string $threadId, string $sessionKey): ChatThread
    {
        if ($threadId !== null) {
            $thread = ChatThread::where('thread_id', $threadId)->first();

            if ($thread !== null) {
                return $thread;
            }
        }

        return ChatThread::create([
            'thread_id' => $threadId ?? (string) Str::uuid(),
            'session_key' => $sessionKey,
            'language' => 'en',
        ]);
    }

    /**
     * Devanagari script + common Marathi words => 'mr';
     * Devanagari otherwise => 'hi'; anything else => 'en'.
     */
    private function detectLanguage(string $message): string
    {
        if (! preg_match('/\p{Devanagari}/u', $message)) {
            return 'en';
        }

        // Common Marathi words (आहे appears twice in the spec; kept once).
        if (preg_match('/\b(आहे|मी|मला|होय|नाही|कुठे|काय)\b/u', $message)) {
            return 'mr';
        }

        return 'hi';
    }

    private function createIssueFromDraft(array $draft, string $language): Issue
    {
        $category = in_array($draft['category'] ?? '', Issue::CATEGORIES, true)
            ? $draft['category']
            : 'other';

        $locationText = mb_substr((string) ($draft['location_text'] ?? ''), 0, 255);
        $description = mb_substr((string) ($draft['description'] ?? $category.' reported at '.$locationText), 0, 280);

        $issue = Issue::create([
            'ward_id' => $this->matchWard($locationText)->id,
            'category' => $category,
            'title' => ucfirst($category).' reported at '.$locationText,
            'description' => $description,
            'photo_path' => null,
            'latitude' => null,
            'longitude' => null,
            'location_text' => $locationText,
            'status' => 'pending_review',
            'reported_at' => now(),
            'is_sample' => false,
        ]);

        if (class_exists(VerifyIssueJob::class)) {
            VerifyIssueJob::dispatch($issue);
        }

        return $issue;
    }

    /**
     * Match a location string against ward area names (e.g. "Andheri East"
     * => K-East, "Bandra West" => H-West). Falls back to K-East, the pilot
     * ward, when nothing matches — recorded honestly: the issue carries no
     * coordinates from chat, so the ward is a best-effort keyword match.
     */
    private function matchWard(string $locationText): Ward
    {
        $haystack = mb_strtolower($locationText);

        // Score every ward by the LONGEST area/name word it matches, so a
        // specific word ("Andheri", 7) beats a generic one ("East", 4) that
        // several wards share. First ward wins ties (stable id order).
        $best = null;
        $bestLen = 0;

        foreach (Ward::all() as $ward) {
            // Area names look like "Andheri East" or "Colaba–Fort": split
            // on dashes and spaces and match any word of 4+ letters, on a
            // word boundary (so "Fort" cannot match inside another word).
            $words = preg_split('/[\s–—-]+/u', (string) $ward->area_name) ?: [];

            foreach ($words as $word) {
                $word = mb_strtolower(trim((string) $word));
                $len = mb_strlen($word);

                if ($len >= 4 && $len > $bestLen
                    && preg_match('/\b'.preg_quote($word, '/').'\b/u', $haystack)) {
                    $best = $ward;
                    $bestLen = $len;
                }
            }

            // Also match the ward name itself ("K-East", "H-West", ...).
            // Single-letter ward names ("A", "B", ...) are never matched
            // by substring — every location contains those letters.
            $wardName = mb_strtolower($ward->name);
            $nameLen = mb_strlen($wardName);

            if ($nameLen >= 2 && $nameLen > $bestLen
                && preg_match('/\b'.preg_quote($wardName, '/').'\b/u', $haystack)) {
                $best = $ward;
                $bestLen = $nameLen;
            }
        }

        if ($best !== null) {
            return $best;
        }

        return Ward::where('name', 'K-East')->first()
            ?? Ward::orderBy('id')->firstOrFail();
    }

    private function fallbackReply(string $language): string
    {
        return [
            'en' => 'Sorry, something went wrong on my side. You can still report the problem directly from the Report form.',
            'hi' => 'माफ़ कीजिए, कुछ गड़बड़ हो गई। आप Report form से सीधे समस्या दर्ज कर सकते हैं।',
            'mr' => 'माफ करा, काहीतरी चुकलं. तुम्ही Report form वरून थेट समस्या नोंदवू शकता.',
        ][$language] ?? 'Sorry, something went wrong on my side. You can still report the problem directly from the Report form.';
    }
}
