<?php

namespace Tests\Feature\Console;

use App\Mail\ChallengeInviteMail;
use App\Models\Challenge;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\CreatesQuizData;
use Tests\TestCase;

class CreateOrganizedChallengesTest extends TestCase
{
    use CreatesQuizData;
    use RefreshDatabase;

    private User $organizer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTrainingQuiz(25);
        $this->organizer = User::factory()->create(['nickname' => 'midalot', 'is_admin' => true]);
    }

    public function test_dry_run_non_scrive_nulla(): void
    {
        Mail::fake();
        foreach (range(1, 6) as $_) {
            $this->createUser();
        }

        $this->artisan('app:create-organized-challenges', ['--dry-run' => true])->assertSuccessful();

        $this->assertSame(0, Challenge::count());
        Mail::assertNothingSent();
    }

    public function test_ogni_utente_finisce_in_una_sola_stanza_e_lorganizzatore_non_gioca(): void
    {
        Mail::fake();
        foreach (range(1, 12) as $_) {
            $this->createUser();
        }

        $this->artisan('app:create-organized-challenges')->assertSuccessful();

        $this->assertSame(3, Challenge::count()); // 12 persone -> 3 stanze da 4
        $participants = \DB::table('challenge_participants')->pluck('user_id');
        $this->assertCount(12, $participants);
        $this->assertCount(12, $participants->unique());
        $this->assertFalse($participants->contains($this->organizer->id));

        foreach (Challenge::all() as $challenge) {
            $this->assertSame($this->organizer->id, $challenge->challenger_id);
            $this->assertSame('open', $challenge->status);
            $this->assertSame('async', $challenge->mode);
            $this->assertSame(7, $challenge->questions()->count());
            $this->assertSame(4, $challenge->participants()->where('status', 'invited')->count());
        }

        Mail::assertSent(ChallengeInviteMail::class, 12);
    }

    public function test_rilanciando_non_invita_di_nuovo_gli_stessi_utenti(): void
    {
        Mail::fake();
        foreach (range(1, 6) as $_) {
            $this->createUser();
        }

        $this->artisan('app:create-organized-challenges')->assertSuccessful();
        $first = Challenge::count();

        $this->artisan('app:create-organized-challenges')->assertFailed(); // nessun utente rimasto
        $this->assertSame($first, Challenge::count());
    }

    public function test_esclude_admin_non_verificati_e_chi_ha_disattivato_le_sfide(): void
    {
        Mail::fake();
        $ok1 = $this->createUser();
        $ok2 = $this->createUser();
        $this->createUser(['email_verified_at' => null]);
        $this->createUser(['accepts_challenges' => false]);
        User::factory()->create(['is_admin' => true]);

        $this->artisan('app:create-organized-challenges', ['--no-mail' => true])->assertSuccessful();

        $ids = \DB::table('challenge_participants')->pluck('user_id')->sort()->values()->all();
        $this->assertSame([$ok1->id, $ok2->id], $ids);
        Mail::assertNothingSent();
    }

    public function test_un_invitato_vede_il_dettaglio_e_la_sfida_si_chiude_quando_due_finiscono(): void
    {
        Mail::fake();
        $users = collect(range(1, 3))->map(fn () => $this->createUser());

        $this->artisan('app:create-organized-challenges', ['--no-mail' => true])->assertSuccessful();
        $challenge = Challenge::firstOrFail();

        $this->actingAs($users[0], 'sanctum')
            ->getJson("/api/challenges/{$challenge->id}")
            ->assertOk()
            ->assertJsonCount(3, 'players');

        // Due partecipanti finiscono, il terzo viene dato per assente alla scadenza.
        foreach ([0, 1] as $i) {
            $challenge->attempts()->create([
                'user_id' => $users[$i]->id,
                'started_at' => now(),
                'finished_at' => now(),
                'score' => 1000 * ($i + 1),
                'total_time' => 5000,
                'correct_answers' => 1,
                'completed' => true,
            ]);
        }
        $challenge->update(['expires_at' => now()->subMinute()]);

        $this->actingAs($users[0], 'sanctum')->getJson("/api/challenges/{$challenge->id}")->assertOk();

        $this->assertSame('completed', $challenge->fresh()->status);
        $this->assertSame($users[1]->id, $challenge->fresh()->winner_id);
        $this->assertSame('missed', $challenge->participants()->where('user_id', $users[2]->id)->first()->status);
    }
}
