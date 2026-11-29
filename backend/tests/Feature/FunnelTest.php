<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\CreatesQuizData;
use Tests\TestCase;

/** Contatori anonimi del percorso visitatori e pagina admin "Percorso visitatori". */
class FunnelTest extends TestCase
{
    use CreatesQuizData;
    use RefreshDatabase;

    private function hits(string $event, string $source = ''): int
    {
        return (int) DB::table('funnel_counts')->where('event', $event)->where('source', $source)->sum('hits');
    }

    public function test_il_browser_conta_i_passaggi_ammessi_e_somma_nello_stesso_giorno(): void
    {
        $this->postJson('/api/funnel', ['event' => 'ruota_vista'])->assertNoContent();
        $this->postJson('/api/funnel', ['event' => 'ruota_vista'])->assertNoContent();

        $this->assertSame(2, $this->hits('ruota_vista'));
        $this->assertSame(1, DB::table('funnel_counts')->count());
    }

    public function test_la_visita_salva_l_origine_ripulita_gli_altri_passaggi_no(): void
    {
        $this->postJson('/api/funnel', ['event' => 'visita', 'source' => 'Instagram<script>'])->assertNoContent();
        $this->postJson('/api/funnel', ['event' => 'registrazione_aperta', 'source' => 'instagram'])->assertNoContent();

        $this->assertSame(1, $this->hits('visita', 'instagramscript'));
        $this->assertSame(1, $this->hits('registrazione_aperta', ''));
    }

    public function test_il_browser_non_puo_gonfiare_i_passaggi_contati_dal_server(): void
    {
        $this->postJson('/api/funnel', ['event' => 'iscrizione'])->assertStatus(422);
        $this->postJson('/api/funnel', ['event' => 'qualsiasi'])->assertStatus(422);

        $this->assertSame(0, DB::table('funnel_counts')->count());
    }

    public function test_il_training_da_ospite_conta_inizio_e_fine(): void
    {
        $quiz = $this->createTrainingQuiz(5);

        $token = $this->postJson("/api/training/quizzes/{$quiz->id}/guest-start")
            ->assertOk()->json('session_token');
        $this->postJson('/api/training/guest-finish', ['session_token' => $token])->assertOk();

        $this->assertSame(1, $this->hits('training_ospite_inizio'));
        $this->assertSame(1, $this->hits('training_ospite_fine'));
    }

    public function test_la_pagina_admin_mostra_i_conteggi_e_resta_chiusa_agli_utenti(): void
    {
        DB::table('funnel_counts')->insert([
            ['day' => now()->toDateString(), 'event' => 'visita', 'source' => 'instagram', 'hits' => 42, 'created_at' => now(), 'updated_at' => now()],
            ['day' => now()->toDateString(), 'event' => 'ruota_vista', 'source' => '', 'hits' => 7, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->actingAs(User::factory()->create(['is_admin' => false]))
            ->get('/admin/percorso-visitatori')->assertForbidden();

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->get('/admin/percorso-visitatori?giorni=7')
            ->assertOk()
            ->assertSee('Dalla visita all')
            ->assertSee('instagram')
            ->assertSee('42');
    }
}
