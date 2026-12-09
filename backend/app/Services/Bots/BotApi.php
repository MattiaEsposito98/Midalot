<?php

namespace App\Services\Bots;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Il bot gioca chiamando le stesse API degli utenti, nello stesso processo
 * (nessuna richiesta di rete). Cosi' punteggi, risposte, XP e obiettivi
 * seguono sempre le regole vere, anche quando cambiano.
 *
 * L'orologio e' simulato con Carbon::setTestNow: ogni richiesta avviene
 * all'istante scelto dal bot (inizio partita, risposta dopo N secondi...),
 * quindi started_at, created_at delle risposte e AnswerTimer sono coerenti.
 * Usare sempre dentro session(), che crea e poi revoca il token e rimette
 * l'orologio com'era.
 */
class BotApi
{
    private ?string $token = null;

    public function __construct(private User $bot)
    {
    }

    /**
     * @template T
     *
     * @param  callable(self): T  $play
     * @return T
     */
    public function session(callable $play)
    {
        $previousNow = Carbon::getTestNow();
        $this->token = $this->bot->createToken('bot-session')->plainTextToken;

        try {
            return $play($this);
        } finally {
            Carbon::setTestNow($previousNow);
            $this->bot->tokens()->where('name', 'bot-session')->delete();
            $this->token = null;
            Auth::forgetGuards();
        }
    }

    /** Sposta l'orologio simulato. */
    public function at(Carbon $moment): void
    {
        Carbon::setTestNow($moment->copy());
    }

    public function get(string $uri): array
    {
        return $this->call('GET', $uri);
    }

    public function post(string $uri, array $data = []): array
    {
        return $this->call('POST', $uri, $data);
    }

    public function put(string $uri, array $data = []): array
    {
        return $this->call('PUT', $uri, $data);
    }

    private function call(string $method, string $uri, array $data = []): array
    {
        // Il guard sanctum ricorda l'utente della richiesta precedente.
        Auth::forgetGuards();

        $request = Request::create('/api'.$uri, $method, [], [], [], [
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->token,
            'REMOTE_ADDR' => '127.0.0.1',
        ], $data ? json_encode($data) : null);

        $response = app(HttpKernel::class)->handle($request);
        $json = json_decode((string) $response->getContent(), true) ?? [];

        if ($response->getStatusCode() >= 400) {
            throw new BotApiException(
                "{$method} {$uri} -> {$response->getStatusCode()}: ".($json['message'] ?? ''),
                $response->getStatusCode()
            );
        }

        return $json;
    }
}
