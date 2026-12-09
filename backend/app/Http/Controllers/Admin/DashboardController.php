<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CookieConsentEvent;
use App\Models\Minigioco;
use App\Models\MinigiocoAttempt;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizParticipant;
use App\Models\TrainingCategory;
use App\Models\TrainingSubcategory;
use App\Models\User;
use App\Models\UserLogin;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index()
    {
        $stats = [
            'users' => User::humans()->count(),
            'quizzes' => Quiz::where('type', 'assigned')->count(),
            'active_quizzes' => Quiz::where('type', 'assigned')->where('is_active', true)->count(),
            'trainings' => Quiz::where('type', 'training')->count(),
            'active_trainings' => Quiz::where('type', 'training')->where('is_active', true)->count(),
            'training_categories' => TrainingCategory::count(),
            'training_subcategories' => TrainingSubcategory::count(),
            'midalarios' => Quiz::where('type', 'midalario')->count(),
            'midalarios_live' => Quiz::where('type', 'midalario')
                ->whereIn('midalario_status', ['open', 'closed', 'running'])
                ->count(),
            'midalario_participants' => QuizParticipant::distinct('user_id')->count('user_id'),
            'minigiochi' => Minigioco::count(),
            'active_minigiochi' => Minigioco::where('is_active', true)->count(),
            'minigioco_attempts' => MinigiocoAttempt::count(),
            'minigioco_completed_attempts' => MinigiocoAttempt::where('completed', true)->count(),
            'minigioco_players' => MinigiocoAttempt::whereHas('user', fn ($q) => $q->humans())->distinct('user_id')->count('user_id'),
            'questions' => Question::count(),
            'logins_today' => UserLogin::whereHas('user', fn ($q) => $q->humans())
                ->whereDate('logged_in_at', today())
                ->count(),
            'logins_week' => UserLogin::whereHas('user', fn ($q) => $q->humans())
                ->where('logged_in_at', '>=', now()->subDays(7))
                ->count(),
            'attempts' => QuizAttempt::count(),
            'completed_attempts' => QuizAttempt::where('completed', true)->count(),
            'cities' => User::humans()
                ->whereNotNull('city_id')
                ->distinct('city_id')
                ->count('city_id'),
        ];

        $consentCounts = CookieConsentEvent::selectRaw('event, COUNT(*) as total')
            ->groupBy('event')
            ->pluck('total', 'event');

        $cookieConsent = [
            'shown' => $consentCounts->get('shown', 0),
            'accepted' => $consentCounts->get('accepted', 0),
            'rejected' => $consentCounts->get('rejected', 0),
        ];
        $cookieConsent['decided'] = $cookieConsent['accepted'] + $cookieConsent['rejected'];
        $cookieConsent['acceptance_rate'] = $cookieConsent['decided'] > 0
            ? round($cookieConsent['accepted'] / $cookieConsent['decided'] * 100)
            : null;

        $latestLogins = UserLogin::with('user.latestMonthlyBadge')
            ->whereHas('user', fn ($q) => $q->humans())
            ->latest('logged_in_at')
            ->limit(6)
            ->get();

        $topCities = DB::table('users')
            ->join('cities', 'users.city_id', '=', 'cities.id')
            ->where('users.is_admin', false)->where('users.is_bot', false)
            ->select('cities.name', DB::raw('COUNT(users.id) as users_count'))
            ->groupBy('cities.id', 'cities.name')
            ->orderByDesc('users_count')
            ->limit(6)
            ->get();

        // Iscrizioni per origine (da dove arrivano i nuovi utenti). Chi si e' iscritto
        // prima del tracciamento, o senza origine nota, finisce in "Diretto / non tracciato".
        $signupSources = DB::table('users')
            ->where('is_admin', false)
            ->where('is_bot', false)
            ->selectRaw('signup_source, signup_medium, signup_campaign, COUNT(*) as total, SUM(created_at >= ?) as recent', [now()->subDays(30)])
            ->groupBy('signup_source', 'signup_medium', 'signup_campaign')
            ->orderByDesc('total')
            ->get();

        $recentQuizzes = Quiz::where('type', 'assigned')
            ->withCount(['questions', 'users', 'attempts'])
            ->latest()
            ->limit(5)
            ->get();

        $recentTrainings = Quiz::where('type', 'training')
            ->withCount(['questions', 'attempts'])
            ->latest()
            ->limit(5)
            ->get();

        $recentMidalarios = Quiz::where('type', 'midalario')
            ->withCount(['questions', 'participants', 'attempts'])
            ->latest()
            ->limit(5)
            ->get();

        $recentMinigiochi = Minigioco::withCount(['rounds', 'attempts'])
            ->latest()
            ->limit(5)
            ->get();

        return view('admin.dashboard', compact(
            'stats',
            'cookieConsent',
            'latestLogins',
            'topCities',
            'signupSources',
            'recentQuizzes',
            'recentTrainings',
            'recentMidalarios',
            'recentMinigiochi'
        ));
    }
}
