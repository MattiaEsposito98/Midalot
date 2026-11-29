<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DailyLoginBonus;
use App\Models\User;
use App\Models\UserLogin;
use App\Services\AvatarService;
use App\Services\FunnelCounter;
use App\Services\XpService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        // Honeypot: campo invisibile per gli utenti reali, spesso compilato dai bot.
        if ($request->filled('website')) {
            return response()->json([
                'message' => 'Utente registrato correttamente',
            ], 201);
        }

        $request->merge([
            'nickname' => strtolower(trim($request->nickname))
        ]);

        $request->validate([
            'name' => ['required', 'string', 'max:255'],

            'nickname' => [
                'required',
                'string',
                'min:3',
                'max:30',
                'unique:users,nickname',
                new \App\Rules\AllowedNickname(),
                'regex:/^(?!.*\.\.)(?!.*\.$)(?!^\.)[a-z0-9._]+$/'
            ],

            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                'unique:users,email'
            ],

            'phone' => [
                'nullable',
                'string',
                'max:30',
            ],

            'password' => [
                'required',
                'confirmed',
                Rules\Password::defaults()
            ],

            'birth_date' => ['required', 'date', 'before:-14 years'],
            'city_id' => ['required', 'exists:cities,id'],
            'privacy_accepted' => ['accepted'],
            'rules_accepted' => ['accepted'],
        ], [
            'birth_date.before' => 'Devi avere almeno 14 anni per registrarti.',
            'rules_accepted.accepted' => 'Devi accettare la dichiarazione su età, regolamento e privacy.',
        ]);

        $user = User::create([
            'name' => $request->name,
            'nickname' => $request->nickname,
            'email' => $request->email,
            'phone' => $request->phone,
            'password' => Hash::make($request->password),
            'birth_date' => $request->birth_date,
            'city_id' => $request->city_id,
            'privacy_accepted_at' => now(),
            'terms_accepted_at' => now(),
            'rules_accepted_at' => now(),
        ]);

        $this->saveSignupSource($user, $request);

        // Invitato da un amico (link /register?ref=CODICE).
        app(\App\Services\ReferralService::class)->attach($user, $request->input('ref'));

        // Ha giocato una sfida da ospite: la partita passa sul nuovo account.
        if ($request->filled('guest_token') && $request->filled('guest_key')) {
            try {
                app(\App\Services\ChallengeService::class)->claimGuest((string) $request->input('guest_token'), (string) $request->input('guest_key'), $user);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        event(new Registered($user));

        FunnelCounter::hit('iscrizione');

        return response()->json([
            'message' => 'Utente registrato correttamente',
            'user' => $user->load('city'),
        ], 201);
    }

    /**
     * Da dove arriva l'iscritto. Una sfida a un amico o un invito valgono piu' di un
     * parametro del link; altrimenti si usa l'origine (utm o provenienza) raccolta dal sito.
     * Mai bloccante: valori strani vengono ripuliti, un errore non ferma la registrazione.
     */
    private function saveSignupSource(User $user, Request $request): void
    {
        try {
            if ($request->filled('guest_token')) {
                [$source, $medium, $campaign] = ['sfida_amico', 'ospite', null];
            } elseif ($request->filled('ref')) {
                [$source, $medium, $campaign] = ['invito_amico', 'link', null];
            } else {
                [$source, $medium, $campaign] = [
                    $this->cleanTag($request->input('acq_source')),
                    $this->cleanTag($request->input('acq_medium')),
                    $this->cleanTag($request->input('acq_campaign')),
                ];
            }

            if ($source) {
                $user->forceFill([
                    'signup_source' => $source,
                    'signup_medium' => $medium,
                    'signup_campaign' => $campaign,
                ])->save();
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Etichetta di marketing: minuscole, solo lettere, numeri e _ . -, massimo 40 caratteri. */
    private function cleanTag(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $clean = substr(preg_replace('/[^a-z0-9_.-]/', '', strtolower($value)), 0, 40);

        return $clean !== '' ? $clean : null;
    }

    public function login(Request $request)
    {
        $request->validate([
            'login' => ['required', 'string'],
            'password' => ['required']
        ]);

        $login = strtolower(trim($request->login));

        $fieldType = filter_var($login, FILTER_VALIDATE_EMAIL)
            ? 'email'
            : 'nickname';

        $user = User::where($fieldType, $login)->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            return response()->json([
                'message' => 'Credenziali non valide'
            ], 401);
        }

        if (!$user->hasVerifiedEmail()) {
            return response()->json([
                'message' => 'Devi verificare la tua email prima di accedere'
            ], 403);
        }

        $token = $user->createToken('react')->plainTextToken;

        UserLogin::create([
            'user_id' => $user->id,
            'ip_address' => $request->ip(),
            'user_agent' => substr($request->userAgent(), 0, 255),
            'logged_in_at' => now(),
        ]);

        $this->grantDailyBonus($user->id);

        return response()->json([
            'user' => $user->load(['city', 'latestMonthlyBadge', 'midalarioBadges']),
            'token' => $token
        ]);
    }

    /**
     * Assegna il bonus giornaliero se non e' gia' stato preso oggi. Chiamato
     * sia da login() sia da dailyBonus(): il token API resta valido per giorni
     * (fino a 30), quindi la maggior parte delle visite non passa mai da
     * login() e senza questo secondo punto di ingresso il bonus scatterebbe
     * solo il giorno in cui l'utente reinserisce le credenziali, non ogni
     * giorno che visita davvero il sito.
     */
    private function grantDailyBonus(int $userId): bool
    {
        $inserted = DailyLoginBonus::insertOrIgnore([
            'user_id' => $userId,
            'bonus_date' => now()->toDateString(),
            'score' => 1000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Idempotente per giorno: chiamato anche se il bonus punti era gia'
        // stato preso, cosi' non si perde l'XP del primo giorno dopo il rilascio.
        (new XpService())->award(
            $userId,
            'login',
            (int) now()->format('Ymd'),
            (int) config('xp.games.login')
        );

        // Monete per l'accesso (idempotenti: una volta al giorno e una a settimana).
        $avatar = app(AvatarService::class);
        $avatar->addCoins($userId, 'login_day', (int) now()->format('Ymd'), (int) config('xp.login_coins', 0));

        $weekStart = now()->startOfWeek();
        $daysThisWeek = DailyLoginBonus::where('user_id', $userId)
            ->whereBetween('bonus_date', [$weekStart->toDateString(), $weekStart->copy()->endOfWeek()->toDateString()])
            ->count();
        if ($daysThisWeek >= (int) config('xp.weekly_login_days', 3)) {
            $avatar->addCoins($userId, 'login_week', (int) $weekStart->format('Ymd'), (int) config('xp.weekly_login_coins', 0));
        }

        return $inserted > 0;
    }

    /**
     * Da chiamare ad ogni apertura dell'app quando l'utente ha gia' un token
     * valido: e' questo il vero "sono entrato oggi", non il login.
     */
    public function dailyBonus(Request $request)
    {
        $user = $request->user();
        $granted = $this->grantDailyBonus($user->id);

        $response = ['granted' => $granted, 'xp' => XpService::info((int) $user->fresh()->xp_total)];

        // Il token scade SANCTUM_TOKEN_EXPIRATION minuti dopo la creazione,
        // indipendentemente dall'uso: chi entra ogni giorno verrebbe buttato
        // fuori comunque. Passati 7 giorni se ne emette uno nuovo; il vecchio
        // resta valido pochi minuti per non rompere altre schede gia' aperte.
        $current = $user->currentAccessToken();
        if ($current instanceof PersonalAccessToken && $current->expires_at === null && $current->created_at?->lt(now()->subDays(7))) {
            $response['token'] = $user->createToken('react')->plainTextToken;
            $current->forceFill(['expires_at' => now()->addMinutes(10)])->save();
        }

        return response()->json($response);
    }

    public function user(Request $request)
    {
        return response()->json(
            $request->user()->load(['city', 'latestMonthlyBadge', 'midalarioBadges'])
        );
    }

    /**
     * Revoca il token usato per questa richiesta. Senza questo il "esci" del
     * frontend cancellava solo il localStorage, lasciando il token valido a
     * tempo indeterminato lato server: chi fosse entrato da un dispositivo
     * condiviso restava di fatto autenticato per sempre.
     */
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json([
            'message' => 'Disconnessione effettuata',
        ]);
    }

    public function changePassword(Request $request)
    {
        $user = $request->user();

        $request->validate([
            'current_password' => ['required'],
            'password' => ['required', 'min:8', 'confirmed'],
        ]);

        if (!Hash::check($request->current_password, $user->password)) {
            return response()->json([
                'message' => 'La password attuale non è corretta.'
            ], 422);
        }

        $user->password = Hash::make($request->password);
        $user->save();
        $user->tokens()->delete();

        return response()->json([
            'message' => 'Password aggiornata con successo.'
        ]);
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'birth_date' => ['required', 'date', 'before:today'],
            'city_id' => ['required', 'exists:cities,id'],
        ]);

        $user->update($validated);

        return response()->json([
            'message' => 'Profilo aggiornato correttamente',
            'user' => $user->fresh()->load(['city', 'latestMonthlyBadge', 'midalarioBadges']),
        ]);
    }
}
