<?php

use App\Http\Controllers\ChatController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\IssueController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\TranslateController;
use App\Http\Controllers\WardController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| WardWatch routes
|--------------------------------------------------------------------------
|
| All routes are defined here, including the ones the AI-services agent
| will implement (ChatController, TranslateController, VerifyIssueJob).
| The AI agent creates those controllers and MUST NOT edit this file.
|
*/

Route::get('/', [HomeController::class, 'index'])->name('home');

Route::get('/issues/{issue}', [IssueController::class, 'show'])->name('issues.show');
Route::get('/issues/{issue}/escalation', [IssueController::class, 'escalation'])->name('issues.escalation');
Route::post('/issues/{issue}/confirm', [IssueController::class, 'confirm'])->name('issues.confirm');
Route::post('/issues/{issue}/flag', [IssueController::class, 'flag'])->name('issues.flag');

Route::get('/report', [ReportController::class, 'create'])->name('report.create');
Route::post('/report', [ReportController::class, 'store'])->name('report.store');

Route::get('/wards', [WardController::class, 'index'])->name('wards.index');
Route::get('/wards/{ward}', [WardController::class, 'show'])->name('wards.show');
Route::get('/wards/{ward}/weekly-report', [WardController::class, 'weeklyReport'])->name('wards.weekly-report');

// AI services (controllers created by the AI-services agent).
Route::post('/api/chat/message', [ChatController::class, 'message'])->name('api.chat.message');
Route::post('/api/chat/voice-token', [ChatController::class, 'voiceToken'])->name('api.chat.voice-token');
Route::post('/api/translate', [TranslateController::class, 'translate'])->name('api.translate');

// Language switcher: validates the locale, stores it in the session,
// and sends the user back to where they were.
Route::get('/lang/{locale}', function (string $locale) {
    if (in_array($locale, ['en', 'hi', 'mr'], true)) {
        session(['locale' => $locale]);
    }

    return redirect()->back();
})->name('lang.switch');
