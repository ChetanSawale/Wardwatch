<?php

namespace App\Http\Controllers;

use App\Services\GeminiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TranslateController extends Controller
{
    public function __construct(private GeminiService $gemini) {}

    /**
     * POST /api/translate
     * Body: {text, target_lang}
     * Returns {translation} — or 503 when no key is configured,
     * 502 when Gemini fails to translate.
     */
    public function translate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'text' => ['required', 'string', 'max:2000'],
            'target_lang' => ['required', 'in:hi,mr,en'],
        ]);

        if (! $this->gemini->isConfigured()) {
            return response()->json(
                ['error' => 'Translation needs the AI key'],
                503
            );
        }

        $translation = $this->gemini->translateText($validated['text'], $validated['target_lang']);

        if ($translation === null) {
            return response()->json(
                ['error' => 'Translation failed — please try again.'],
                502
            );
        }

        return response()->json(['translation' => $translation]);
    }
}
