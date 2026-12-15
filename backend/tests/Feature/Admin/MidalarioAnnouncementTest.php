<?php

namespace Tests\Feature\Admin;

use App\Mail\MidalarioAnnouncementMail;
use App\Models\MidalarioAnnouncement;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** Email di annuncio dei Midalario: popup, anteprima, prova, invio a lotti, disiscrizione. */
class MidalarioAnnouncementTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    private function midalario(array $attrs = []): Quiz
    {
        return Quiz::create(array_merge([
            'title' => 'Midalario Harry Potter',
            'type' => 'midalario',
            'created_by' => $this->admin()->id,
            'is_active' => true,
            'midalario_status' => 'open',
            'midalario_scheduled_at' => now()->addDays(5)->setTime(21, 0),
            'midalario_prize' => 'Buono Amazon da 10 euro',
            'leaderboard_visible' => true,
        ], $attrs));
    }

    public function test_creare_un_midalario_attivo_propone_l_annuncio_e_salva_il_premio(): void
    {
        $this->actingAs($this->admin())
            ->post('/admin/midalario', [
                'title' => 'Midalario Natale',
                'is_active' => 1,
                'midalario_scheduled_at' => now()->addDays(3)->format('Y-m-d\TH:i'),
                'midalario_prize' => 'Buono Amazon da 10 euro',
            ])
            ->assertRedirect('/admin/midalario')
            ->assertSessionHas('announce_quiz');

        $this->assertSame('Buono Amazon da 10 euro', Quiz::where('title', 'Midalario Natale')->value('midalario_prize'));
    }

    public function test_un_midalario_non_attivo_non_propone_l_annuncio(): void
    {
        $this->actingAs($this->admin())
            ->post('/admin/midalario', [
                'title' => 'Bozza',
                'is_active' => 0,
                'midalario_scheduled_at' => now()->addDays(3)->format('Y-m-d\TH:i'),
            ])
            ->assertSessionMissing('announce_quiz');
    }

    public function test_l_anteprima_mostra_testo_premio_e_come_funziona(): void
    {
        $quiz = $this->midalario();

        $html = $this->actingAs($this->admin())
            ->post("/admin/midalario/{$quiz->id}/annuncio/anteprima", ['subject' => 'Oggetto', 'body' => "Riga uno\n\nRiga <b>due</b>"])
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Buono Amazon da 10 euro', $html);
        $this->assertStringContainsString('Come funziona', $html);
        $this->assertStringContainsString('Riga uno', $html);
        $this->assertStringContainsString('&lt;b&gt;due&lt;/b&gt;', $html); // il testo dell'admin non diventa HTML
    }

    public function test_con_un_premio_lungo_l_oggetto_proposto_e_valido(): void
    {
        $prize = str_repeat('premio lungo ', 18); // 234 caratteri
        $quiz = $this->midalario(['midalario_prize' => $prize]);
        $subject = MidalarioAnnouncementMail::defaultSubject($quiz);

        $this->assertLessThanOrEqual(150, mb_strlen($subject));
        $this->assertStringContainsString('premi in palio', $subject);
        $this->assertStringContainsString('in palio Buono Amazon', MidalarioAnnouncementMail::defaultSubject($this->midalario()));
        $this->assertLessThanOrEqual(150, mb_strlen(MidalarioAnnouncementMail::defaultSubject($this->midalario(['title' => str_repeat('Titolo ', 30)]))));

        $html = $this->actingAs($this->admin())
            ->postJson("/admin/midalario/{$quiz->id}/annuncio/anteprima", ['subject' => $subject, 'body' => 'Testo'])
            ->assertOk()->getContent();
        $this->assertStringContainsString(trim($prize), $html);
    }

    public function test_l_anteprima_con_dati_sbagliati_da_un_messaggio_e_non_una_pagina(): void
    {
        $this->actingAs($this->admin())
            ->postJson('/admin/midalario/'.$this->midalario()->id.'/annuncio/anteprima', ['subject' => str_repeat('a', 151), 'body' => 'Testo'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('subject');
    }

    public function test_la_prova_arriva_solo_all_admin(): void
    {
        Mail::fake();
        $quiz = $this->midalario();
        $admin = $this->admin();
        User::factory()->create();

        $this->actingAs($admin)
            ->post("/admin/midalario/{$quiz->id}/annuncio/prova", ['subject' => 'Oggetto', 'body' => 'Testo'])
            ->assertSessionHas('success');

        Mail::assertSent(MidalarioAnnouncementMail::class, 1);
        Mail::assertSent(MidalarioAnnouncementMail::class, fn ($m) => $m->hasTo($admin->email));
        $this->assertSame(0, MidalarioAnnouncement::count());
    }

    public function test_invio_a_lotti_solo_a_chi_deve_riceverlo_e_una_volta_sola(): void
    {
        Mail::fake();
        $quiz = $this->midalario();
        $ok = User::factory()->count(3)->create();
        $optedOut = User::factory()->create();
        $optedOut->forceFill(['midalario_emails' => false])->save();
        $unverified = User::factory()->unverified()->create();

        $this->actingAs($this->admin())
            ->post("/admin/midalario/{$quiz->id}/annuncio", ['subject' => 'Si gioca!', 'body' => 'Testo'])
            ->assertRedirect('/admin/midalario');

        $announcement = MidalarioAnnouncement::firstOrFail();
        $this->assertSame(3, $announcement->total);
        $this->assertSame('pending', $announcement->status);

        $this->artisan('app:send-midalario-announcements', ['--batch' => 2])->assertSuccessful();
        Mail::assertSent(MidalarioAnnouncementMail::class, 2);

        $this->artisan('app:send-midalario-announcements', ['--batch' => 2])->assertSuccessful();
        $this->artisan('app:send-midalario-announcements', ['--batch' => 2])->assertSuccessful();
        $this->artisan('app:send-midalario-announcements', ['--batch' => 2])->assertSuccessful();

        Mail::assertSent(MidalarioAnnouncementMail::class, 3);
        foreach ($ok as $user) {
            Mail::assertSent(MidalarioAnnouncementMail::class, fn ($m) => $m->hasTo($user->email));
        }
        Mail::assertNotSent(MidalarioAnnouncementMail::class, fn ($m) => $m->hasTo($optedOut->email) || $m->hasTo($unverified->email));

        $announcement->refresh();
        $this->assertSame('done', $announcement->status);
        $this->assertSame(3, $announcement->sent);
    }

    public function test_un_secondo_invio_richiede_conferma_e_un_midalario_non_attivo_non_si_annuncia(): void
    {
        $quiz = $this->midalario();
        User::factory()->create();
        $admin = $this->admin();

        $this->actingAs($admin)->post("/admin/midalario/{$quiz->id}/annuncio", ['subject' => 'A', 'body' => 'B']);
        $this->actingAs($admin)->post("/admin/midalario/{$quiz->id}/annuncio", ['subject' => 'A', 'body' => 'B'])
            ->assertSessionHas('error');
        $this->assertSame(1, MidalarioAnnouncement::count());

        $spento = $this->midalario(['is_active' => false, 'title' => 'Spento']);
        $this->actingAs($admin)->post("/admin/midalario/{$spento->id}/annuncio", ['subject' => 'A', 'body' => 'B'])
            ->assertSessionHas('error');
        $this->assertSame(0, MidalarioAnnouncement::where('quiz_id', $spento->id)->count());
    }

    public function test_il_link_nell_email_disattiva_gli_annunci_solo_se_firmato(): void
    {
        $user = User::factory()->create();

        $this->get("/email/annunci-midalario/stop/{$user->id}")->assertForbidden();
        $this->assertTrue((bool) $user->fresh()->midalario_emails);

        $this->get(URL::signedRoute('midalario-emails.unsubscribe', ['user' => $user->id]))
            ->assertOk()
            ->assertSee('non riceverai più');
        $this->assertFalse((bool) $user->fresh()->midalario_emails);
    }
}
