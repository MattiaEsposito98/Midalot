<?php

namespace App\Console\Commands;

use App\Mail\MidalarioAnnouncementMail;
use App\Models\MidalarioAnnouncement;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Spedisce le email di annuncio dei Midalario a lotti (ogni minuto dallo scheduler):
 * cosi' non si supera il limite di invio dell'hosting e una pagina admin non resta
 * appesa per minuti. Ogni utente riceve l'email una sola volta per invio (avanza per id).
 */
class SendMidalarioAnnouncements extends Command
{
    protected $signature = 'app:send-midalario-announcements {--batch= : Quante email per giro (predefinito 30)}';

    protected $description = 'Invia a lotti le email di annuncio dei Midalario';

    public function handle(): int
    {
        $batch = max(1, (int) ($this->option('batch') ?: MidalarioAnnouncement::BATCH_SIZE));

        $announcements = MidalarioAnnouncement::with('quiz')
            ->whereIn('status', ['pending', 'sending'])
            ->orderBy('id')
            ->get();

        foreach ($announcements as $announcement) {
            if (! $announcement->quiz) {
                $announcement->update(['status' => 'done', 'finished_at' => now()]);
                continue;
            }

            $users = MidalarioAnnouncement::recipients()
                ->where('id', '>', $announcement->last_user_id)
                ->orderBy('id')
                ->limit($batch)
                ->get();

            if ($users->isEmpty()) {
                $announcement->update(['status' => 'done', 'finished_at' => now()]);
                $this->line("Annuncio {$announcement->id}: completato ({$announcement->sent} inviate).");
                continue;
            }

            $sent = 0;
            $failed = 0;
            foreach ($users as $user) {
                // Avanza prima di spedire: meglio perdere un'email che mandarla due volte.
                $announcement->last_user_id = $user->id;
                $announcement->save();

                try {
                    Mail::to($user->email)->send(new MidalarioAnnouncementMail(
                        $announcement->quiz, $user, $announcement->subject, $announcement->body
                    ));
                    $sent++;
                } catch (\Throwable $e) {
                    $failed++;
                    Log::error('Annuncio Midalario non inviato', ['announcement' => $announcement->id, 'user' => $user->id, 'error' => $e->getMessage()]);
                }
            }

            $announcement->increment('sent', $sent);
            if ($failed) {
                $announcement->increment('failed', $failed);
            }
            $announcement->update(['status' => 'sending']);

            $this->line("Annuncio {$announcement->id}: inviate {$sent}, non partite {$failed}.");
        }

        return self::SUCCESS;
    }
}
