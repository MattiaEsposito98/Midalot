<?php

use App\Http\Controllers\Api\AudioProxyController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AvatarController;
use App\Http\Controllers\Api\ChallengeController;
use App\Http\Controllers\Api\CampaignVisitController;
use App\Http\Controllers\Api\CookieConsentController;
use App\Http\Controllers\Api\EventRequestController;
use App\Http\Controllers\Api\EmailVerificationController;
use App\Http\Controllers\Api\FunnelController;
use App\Http\Controllers\Api\ForgotPasswordController;
use App\Http\Controllers\Api\GuestChallengeController;
use App\Http\Controllers\Api\MidalarioController;
use App\Http\Controllers\Api\MinigiocoPlayController;
use App\Http\Controllers\Api\PeriodLeaderboardController;
use App\Http\Controllers\Api\PrizeCalendarController;
use App\Http\Controllers\Api\PromoController;
use App\Http\Controllers\Api\QuizPlayController;
use App\Http\Controllers\Api\ReferralController;
use App\Http\Controllers\Api\ResetPasswordController;
use App\Http\Controllers\Api\ShowcaseController;
use App\Http\Controllers\Api\TrainingController;
use App\Http\Controllers\Api\TrainingReportController;
use App\Http\Controllers\Api\UserMinigiocoController;
use App\Http\Controllers\Api\UserQuizController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| AUTH
|--------------------------------------------------------------------------
*/

Route::post('/register', [AuthController::class, 'register'])
    ->middleware('throttle:5,1');

Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:5,1');

Route::post('/forgot-password', [ForgotPasswordController::class, 'sendResetLink'])
    ->middleware('throttle:3,1');

Route::post('/reset-password', [ResetPasswordController::class, 'reset'])
    ->middleware('throttle:5,1');

Route::get('/showcase', [ShowcaseController::class, 'index']);

Route::post('/cookie-consent/track', [CookieConsentController::class, 'store'])
    ->middleware('throttle:30,1');

// Contatori anonimi del percorso dei visitatori (solo evento + giorno + origine della visita).
Route::post('/funnel', [FunnelController::class, 'store'])
    ->middleware('throttle:60,1');

// Annuncio di Dimora3D in Home: visto, cliccato, nascosto (anche per gli ospiti).
Route::get('/promo/dimora3d', [PromoController::class, 'show'])
    ->middleware('throttle:60,1');
Route::post('/promo/dimora3d', [PromoController::class, 'store'])
    ->middleware('throttle:60,1');

// Contatore anonimo delle aperture dei link di campagna (solo campagna + giorno, nessun dato personale).
Route::post('/campaign-visit', [CampaignVisitController::class, 'store'])
    ->middleware('throttle:30,1');

Route::post('/event-requests', [EventRequestController::class, 'store'])
    ->middleware('throttle:5,1');

Route::get('/audio-proxy', [AudioProxyController::class, 'stream'])
    ->name('audio.proxy');

// Sfida a un amico non registrato (link)
Route::get('/guest-challenges/{token}', [GuestChallengeController::class, 'show'])->middleware('throttle:60,1');
Route::post('/guest-challenges/{token}/start', [GuestChallengeController::class, 'start'])->middleware('throttle:20,1');
Route::post('/guest-challenges/{token}/answer', [GuestChallengeController::class, 'answer'])->middleware('throttle:120,1');
Route::post('/guest-challenges/{token}/finish', [GuestChallengeController::class, 'finish'])->middleware('throttle:20,1');

// Calendario a premi in corso (visibile anche a chi non e' collegato)
Route::get('/calendar', [PrizeCalendarController::class, 'show']);

Route::get('/midalario/announcement', [MidalarioController::class, 'announcement']);

Route::get('/leaderboard/weekly', [PeriodLeaderboardController::class, 'weekly']);
Route::get('/leaderboard/monthly', [PeriodLeaderboardController::class, 'monthly']);
Route::get('/leaderboard/weeks', [PeriodLeaderboardController::class, 'availableWeeks']);
Route::get('/leaderboard/months', [PeriodLeaderboardController::class, 'availableMonths']);

Route::get('/training/categories', [TrainingController::class, 'categories']);
Route::get('/training/quizzes', [TrainingController::class, 'index']);
Route::get('/training/categories/{categorySlug}/quizzes', [TrainingController::class, 'categoryQuizzes']);
Route::get('/training/quizzes/{quiz}', [TrainingController::class, 'show']);
Route::post('/training/quizzes/{quiz}/guest-start', [TrainingController::class, 'guestStart'])
    ->middleware('throttle:20,1');
Route::post('/training/guest-answer', [TrainingController::class, 'guestAnswer'])
    ->middleware('throttle:120,1');
Route::post('/training/guest-finish', [TrainingController::class, 'guestFinish'])
    ->middleware('throttle:60,1');
Route::post('/training/report-question', [TrainingReportController::class, 'store'])
    ->middleware('throttle:3,1');

/*
|--------------------------------------------------------------------------
| EMAIL VERIFICATION (FIX PER API)
|--------------------------------------------------------------------------
*/

// Niente middleware 'signed' qui: la validita' della firma viene controllata
// dentro EmailVerificationController::verify per poter distinguere link
// scaduto, gia' verificato e link non valido (vedi commento nel controller).
Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->name('verification.verify');

Route::post('/email/verification-notification/resend', [EmailVerificationController::class, 'resend'])
    ->middleware('throttle:3,1');

/*
|--------------------------------------------------------------------------
| LOGOUT
|--------------------------------------------------------------------------
| Fuori dal gruppo 'verified': anche chi non ha ancora verificato l'email
| deve poter revocare il proprio token.
*/

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');

/*
|--------------------------------------------------------------------------
| PROTECTED ROUTES (SANCTUM)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'verified'])->group(function () {

    Route::get('/user', [AuthController::class, 'user']);

    // Chiamata dal frontend ad ogni apertura dell'app: assegna il bonus
    // giornaliero anche a chi non rifa' il login perche' il token e' ancora
    // valido (vedi commento su AuthController::dailyBonus).
    Route::post('/daily-bonus', [AuthController::class, 'dailyBonus']);

    // ✅ AGGIORNAMENTO PROFILO
    Route::put('/user/profile', [AuthController::class, 'updateProfile']);

    Route::get('/my-quizzes', [UserQuizController::class, 'index']);
    Route::get('/quizzes/{quiz}', [UserQuizController::class, 'show']);

    Route::get('/quizzes/{quiz}/leaderboard', [UserQuizController::class, 'leaderboard']);
    Route::get('/quizzes/{quiz}/review', [UserQuizController::class, 'review']);

    Route::post('/quiz/{quiz}/start', [QuizPlayController::class, 'start']);
    Route::post('/quiz/answer', [QuizPlayController::class, 'submitAnswer']);
    Route::post('/quiz/finish', [QuizPlayController::class, 'finishQuiz']);

    Route::get('/my-minigiochi', [UserMinigiocoController::class, 'index']);
    Route::get('/minigiochi/{minigioco}', [UserMinigiocoController::class, 'show']);
    Route::get('/minigiochi/{minigioco}/leaderboard', [UserMinigiocoController::class, 'leaderboard']);
    Route::get('/minigiochi/{minigioco}/review', [UserMinigiocoController::class, 'review']);

    Route::post('/minigiochi/{minigioco}/start', [MinigiocoPlayController::class, 'start']);
    Route::post('/minigiochi/answer', [MinigiocoPlayController::class, 'submitAnswer']);
    Route::post('/minigiochi/finish', [MinigiocoPlayController::class, 'finishMinigioco']);

    Route::post('/change-password', [AuthController::class, 'changePassword']);

    Route::post('/training/quizzes/{quiz}/start', [TrainingController::class, 'start']);
    Route::post('/training/answer', [TrainingController::class, 'answer']);
    Route::post('/training/finish', [TrainingController::class, 'finish']);
    Route::get('/training/progress', [TrainingController::class, 'progress']);
    Route::get('/training/categories/{categorySlug}/leaderboard', [TrainingController::class, 'leaderboard']);
    Route::get('/training/quizzes/{quiz}/leaderboard', [TrainingController::class, 'quizLeaderboard']);

    // Avatar, oggetti e negozio
    Route::get('/avatar', [AvatarController::class, 'show']);
    Route::put('/avatar', [AvatarController::class, 'update'])->middleware('throttle:30,1');
    Route::post('/avatar/portrait', [AvatarController::class, 'portrait'])->middleware('throttle:30,1');
    Route::get('/avatar/news', [AvatarController::class, 'news']);
    Route::get('/avatar/achievements', [AvatarController::class, 'achievements']);
    Route::post('/avatar/news/seen', [AvatarController::class, 'seen']);
    Route::post('/avatar/shop/{key}', [AvatarController::class, 'buy'])->middleware('throttle:20,1');

    // Calendario a premi: apre la casella di oggi
    Route::post('/calendar/open', [PrizeCalendarController::class, 'open'])->middleware('throttle:20,1');

    // Invita un amico
    Route::get('/referrals', [ReferralController::class, 'show']);
    Route::post('/referrals/email', [ReferralController::class, 'email'])->middleware('throttle:10,1');

    Route::get('/challenges', [ChallengeController::class, 'index']);
    Route::get('/challenges/summary', [ChallengeController::class, 'summaryCount']);
    Route::get('/challenges/categories', [ChallengeController::class, 'categories']);
    Route::get('/challenges/members', [ChallengeController::class, 'members'])
        ->middleware('throttle:60,1');
    Route::get('/challenges/users', [ChallengeController::class, 'searchUsers'])
        ->middleware('throttle:60,1');
    Route::put('/challenges/settings', [ChallengeController::class, 'updateSettings']);
    Route::post('/challenges', [ChallengeController::class, 'store'])
        ->middleware('throttle:20,1');
    Route::get('/challenges/{challenge}', [ChallengeController::class, 'show']);
    Route::post('/challenges/{challenge}/rematch', [ChallengeController::class, 'rematch'])
        ->middleware('throttle:20,1');
    Route::post('/challenges/{challenge}/guest-email', [GuestChallengeController::class, 'email'])->middleware('throttle:10,1');
    Route::post('/challenges/{challenge}/decline', [ChallengeController::class, 'decline']);
    Route::post('/challenges/{challenge}/start', [ChallengeController::class, 'start']);
    Route::post('/challenges/{challenge}/answer', [ChallengeController::class, 'answer']);
    Route::post('/challenges/{challenge}/finish', [ChallengeController::class, 'finish']);
    Route::get('/challenges/{challenge}/review', [ChallengeController::class, 'review']);
    Route::post('/challenges/{challenge}/live/accept', [ChallengeController::class, 'liveAccept']);
    Route::post('/challenges/{challenge}/live/start', [ChallengeController::class, 'liveStart']);
    Route::get('/challenges/{challenge}/live', [ChallengeController::class, 'liveState']);
    Route::post('/challenges/{challenge}/live/answer', [ChallengeController::class, 'liveAnswer']);

    Route::get('/midalario/quizzes', [MidalarioController::class, 'index']);
    Route::post('/midalario/quizzes/{quiz}/join', [MidalarioController::class, 'join']);
    Route::get('/midalario/quizzes/{quiz}/status', [MidalarioController::class, 'status']);
    Route::post('/midalario/quizzes/{quiz}/answer', [MidalarioController::class, 'answer']);
    Route::post('/midalario/quizzes/{quiz}/focus', [MidalarioController::class, 'focus'])
        ->middleware('throttle:60,1');
    Route::get('/midalario/quizzes/{quiz}/review', [MidalarioController::class, 'review']);
    Route::get('/midalario/quizzes/{quiz}/leaderboard', [MidalarioController::class, 'leaderboard']);
});
