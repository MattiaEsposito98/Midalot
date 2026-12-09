<?php

namespace App\Console\Commands;

use App\Mail\ChallengeInviteMail;
use App\Models\Challenge;
use App\Models\User;
use App\Services\ChallengeService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Crea sfide "organizzate" dall'account ufficiale (di solito midalot): lo
 * sfidante organizza ma NON gioca (non e' tra i partecipanti), e tutti i
 * partecipanti sono invitati. Ogni utente finisce in una sola stanza, da
 * 2 a 5 persone, con un tema (categoria Training) per stanza.
 *
 * Senza --dry-run manda anche le email di invito: usare prima il dry-run.
 */
class CreateOrganizedChallenges extends Command
{
    protected $signature = 'app:create-organized-challenges
        {--organizer= : ID dell\'utente che organizza (default: utente "midalot")}
        {--grouping=level : level = stanze per livello simile, random = a caso}
        {--categories= : ID categorie Training ammesse, separati da virgola (default: tutte quelle con abbastanza domande)}
        {--exclude-users= : ID utenti da escludere, separati da virgola}
        {--only-users= : ID utenti ammessi (se vuoto: tutti gli idonei)}
        {--seed=1 : seme per rendere ripetibile la composizione delle stanze}
        {--no-mail : non inviare le email di invito}
        {--with-bots : aggiunge i profili gestiti da Midalot, uno per stanza, mai in stanze di soli bot}
        {--dry-run : mostra le stanze senza scrivere nulla}';

    protected $description = 'Crea stanze di sfida organizzate (sfidante che non gioca) e invia gli inviti';

    private const ROOM_MAX = 5;

    private const MIN_POOL = 20;

    public function handle(ChallengeService $service): int
    {
        $dry = (bool) $this->option('dry-run');

        $organizer = $this->option('organizer')
            ? User::find((int) $this->option('organizer'))
            : User::where('nickname', 'midalot')->first();
        if (! $organizer) {
            $this->error('Organizzatore non trovato.');

            return self::FAILURE;
        }

        $grouping = (string) $this->option('grouping');
        if (! in_array($grouping, ['level', 'random'], true)) {
            $this->error('--grouping deve essere level o random.');

            return self::FAILURE;
        }

        // Categorie ammesse con un pool abbastanza grande (sono domande approvate: lo scope le filtra).
        $categoryIds = $this->ids($this->option('categories'));
        $categories = \App\Models\TrainingCategory::where('is_active', true)
            ->when($categoryIds, fn ($q) => $q->whereIn('id', $categoryIds))
            ->get()
            ->filter(fn ($c) => $service->poolQuery([$c->id])->count() >= self::MIN_POOL)
            ->values();
        if ($categories->isEmpty()) {
            $this->error('Nessuna categoria con abbastanza domande.');

            return self::FAILURE;
        }

        // Utenti gia' invitati da questo organizzatore in sfide ancora aperte: si saltano (si puo' rilanciare).
        $alreadyIn = DB::table('challenge_participants as p')
            ->join('challenges as c', 'c.id', '=', 'p.challenge_id')
            ->where('c.challenger_id', $organizer->id)
            ->where('c.status', 'open')
            ->pluck('p.user_id')
            ->all();

        $users = User::humans()
            ->whereNotNull('email_verified_at')
            ->where('accepts_challenges', true)
            ->whereNotIn('id', array_merge($alreadyIn, $this->ids($this->option('exclude-users'))))
            ->when($this->ids($this->option('only-users')), fn ($q, $ids) => $q->whereIn('id', $ids))
            ->get();

        if ($users->count() < 2) {
            $this->error('Servono almeno 2 utenti idonei.');

            return self::FAILURE;
        }

        mt_srand((int) $this->option('seed'));
        $rooms = $this->makeRooms($users, $grouping);

        if ($this->option('with-bots')) {
            $rooms = $this->addBots($rooms, array_merge($alreadyIn, $this->ids($this->option('exclude-users'))));
        }
        $themes = $this->assignThemes($rooms->count(), $categories);

        $this->info(($dry ? 'DRY-RUN: nessuna scrittura. ' : '')."Organizzatore: {$organizer->nickname} | utenti: {$users->count()} | stanze: {$rooms->count()}");

        $rows = [];
        foreach ($rooms as $i => $room) {
            $rows[] = [$i + 1, $themes[$i]->name, $room->count(), $room->pluck('nickname')->implode(', ')];
        }
        $this->table(['#', 'Tema', 'Persone', 'Invitati'], $rows);

        if ($dry) {
            return self::SUCCESS;
        }

        $created = 0;
        foreach ($rooms as $i => $room) {
            $category = $themes[$i];
            $questionIds = $service->pickQuestions([$category->id], $room->pluck('id')->all());
            if ($questionIds === null) {
                $this->warn("Stanza ".($i + 1).": domande insufficienti, saltata.");

                continue;
            }

            $challenge = DB::transaction(function () use ($organizer, $room, $category, $questionIds) {
                $challenge = Challenge::create([
                    'challenger_id' => $organizer->id,
                    'opponent_id' => $room->first()->id,
                    'mode' => 'async',
                    'status' => 'open',
                    'category_ids' => [$category->id],
                    'expires_at' => now()->addHours(ChallengeService::ASYNC_HOURS),
                ]);

                foreach ($room as $user) {
                    $challenge->participants()->create(['user_id' => $user->id, 'status' => 'invited']);
                }

                $now = now();
                DB::table('challenge_questions')->insert(array_map(fn ($qid, $pos) => [
                    'challenge_id' => $challenge->id,
                    'question_id' => $qid,
                    'position' => $pos + 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $questionIds, array_keys($questionIds)));

                return $challenge;
            });
            $created++;

            if (! $this->option('no-mail')) {
                $challenge->setRelation('challenger', $organizer);
                foreach ($room as $user) {
                    try {
                        $others = $room->where('id', '!=', $user->id)->pluck('nickname')->all();
                        Mail::to($user->email)->send(new ChallengeInviteMail($challenge, $user, $others));
                    } catch (\Throwable $e) {
                        Log::warning('Invio email sfida organizzata fallito: '.$e->getMessage());
                    }
                }
            }
        }

        $this->info("Sfide create: {$created}".($this->option('no-mail') ? ' (email non inviate)' : ' (email inviate)'));

        return self::SUCCESS;
    }

    /**
     * Stanze da 2 a ROOM_MAX persone, di dimensioni il piu' possibile uguali.
     *
     * @return Collection<int, Collection<int, User>>
     */
    private function makeRooms(Collection $users, string $grouping): Collection
    {
        $users = $grouping === 'level'
            ? $users->sortByDesc('xp_total')->values()
            : $users->shuffle(mt_rand())->values();

        $roomCount = (int) ceil($users->count() / self::ROOM_MAX);
        $rooms = array_fill(0, $roomCount, []);

        if ($grouping === 'level') {
            // Blocchi consecutivi: stanze con giocatori di livello simile.
            $base = intdiv($users->count(), $roomCount);
            $extra = $users->count() % $roomCount;
            $offset = 0;
            foreach ($rooms as $i => $_) {
                $size = $base + ($i < $extra ? 1 : 0);
                $rooms[$i] = $users->slice($offset, $size)->values()->all();
                $offset += $size;
            }
        } else {
            foreach ($users as $i => $user) {
                $rooms[$i % $roomCount][] = $user;
            }
        }

        return collect($rooms)->map(fn ($r) => collect($r))->filter(fn ($r) => $r->count() >= 2)->values();
    }

    /** Un tema per stanza, senza ripetere lo stesso finche' non sono finiti tutti. */
    private function assignThemes(int $count, Collection $categories): array
    {
        $themes = [];
        $bag = [];
        for ($i = 0; $i < $count; $i++) {
            if (! $bag) {
                $bag = $categories->shuffle(mt_rand())->all();
            }
            $themes[] = array_pop($bag);
        }

        return $themes;
    }

    /** @return int[] */
    private function ids(?string $value): array
    {
        return array_values(array_filter(array_map('intval', explode(',', (string) $value))));
    }

    /**
     * Ogni bot in una stanza diversa con posto libero (max 5): le stanze
     * restano fatte di utenti veri, con al piu' un bot ciascuna.
     */
    private function addBots(Collection $rooms, array $exclude): Collection
    {
        $bots = User::where('is_bot', true)
            ->whereNotNull('email_verified_at')
            ->where('accepts_challenges', true)
            ->whereNotIn('id', $exclude)
            ->get();

        $free = $rooms->keys()->filter(fn ($i) => $rooms[$i]->count() < 5)->values()->all();
        shuffle($free);

        foreach ($bots as $bot) {
            $i = array_shift($free);
            if ($i === null) {
                $this->warn("Nessuna stanza libera per {$bot->nickname}: resta fuori (massimo un bot per stanza).");

                continue;
            }
            $rooms[$i] = $rooms[$i]->push($bot);
        }

        return $rooms;
    }
}
