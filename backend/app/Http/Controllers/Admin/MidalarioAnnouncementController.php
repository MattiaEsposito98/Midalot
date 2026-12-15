<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\MidalarioAnnouncementMail;
use App\Models\MidalarioAnnouncement;
use App\Models\Quiz;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;

/**
 * Email di annuncio di un Midalario: l'admin vede l'anteprima, modifica oggetto e
 * testo, si manda una prova e poi avvia l'invio a tutti (a lotti, dallo scheduler).
 */
class MidalarioAnnouncementController extends Controller
{
    public function create(Quiz $quiz)
    {
        $this->ensureMidalario($quiz);

        return view('admin.midalario.announce', [
            'quiz' => $quiz,
            'subject' => old('subject', MidalarioAnnouncementMail::defaultSubject($quiz)),
            'body' => old('body', MidalarioAnnouncementMail::defaultIntro($quiz)),
            'recipients' => MidalarioAnnouncement::recipients()->count(),
            'previous' => MidalarioAnnouncement::where('quiz_id', $quiz->id)->with('sender')->latest()->get(),
            'problem' => $this->problem($quiz),
        ]);
    }

    /** HTML dell'email con il testo scritto in questo momento (per l'anteprima nella pagina). */
    public function preview(Request $request, Quiz $quiz)
    {
        $this->ensureMidalario($quiz);
        $data = $this->validated($request, false);

        $mail = new MidalarioAnnouncementMail($quiz, null, $data['subject'], $data['body']);

        return response($mail->render());
    }

    /** Prova: la stessa email arriva solo all'admin che la sta preparando. */
    public function test(Request $request, Quiz $quiz)
    {
        $this->ensureMidalario($quiz);
        $data = $this->validated($request, false);
        $admin = Auth::user();

        try {
            Mail::to($admin->email)->send(new MidalarioAnnouncementMail($quiz, $admin, '[PROVA] ' . $data['subject'], $data['body']));
        } catch (\Throwable $e) {
            report($e);

            return back()->withInput()->with('error', 'Email di prova non inviata: controlla la configurazione della posta.');
        }

        return back()->withInput()->with('success', "Email di prova inviata a {$admin->email}.");
    }

    public function store(Request $request, Quiz $quiz)
    {
        $this->ensureMidalario($quiz);

        if ($problem = $this->problem($quiz)) {
            return back()->withInput()->with('error', $problem);
        }

        $data = $this->validated($request, true);

        $alreadySent = MidalarioAnnouncement::where('quiz_id', $quiz->id)->exists();
        if ($alreadySent && ! $request->boolean('send_again')) {
            return back()->withInput()->with('error', 'Per questo Midalario un annuncio è già stato inviato: spunta "Invia di nuovo" se vuoi davvero mandarlo una seconda volta.');
        }

        $total = MidalarioAnnouncement::recipients()->count();
        if ($total === 0) {
            return back()->withInput()->with('error', 'Nessun utente da avvisare.');
        }

        MidalarioAnnouncement::create([
            'quiz_id' => $quiz->id,
            'sent_by' => Auth::id(),
            'subject' => $data['subject'],
            'body' => $data['body'],
            'status' => 'pending',
            'total' => $total,
        ]);

        $minutes = (int) ceil($total / MidalarioAnnouncement::BATCH_SIZE);

        return redirect()
            ->route('admin.midalario.index')
            ->with('success', "Invio avviato a {$total} utenti: le email partono a gruppi di " . MidalarioAnnouncement::BATCH_SIZE . " al minuto (circa {$minutes} " . ($minutes === 1 ? 'minuto' : 'minuti') . ').');
    }

    /** Motivo per cui non ha senso annunciare questo Midalario, oppure null. */
    private function problem(Quiz $quiz): ?string
    {
        if (! $quiz->is_active) {
            return 'Il Midalario non è attivo: gli utenti non lo vedrebbero. Attivalo prima di mandare l\'annuncio.';
        }
        if ($quiz->midalario_status !== 'open') {
            return 'Le iscrizioni non sono aperte: l\'annuncio si manda solo quando ci si può ancora iscrivere.';
        }
        if (! $quiz->midalario_scheduled_at || $quiz->midalario_scheduled_at->isPast()) {
            return 'L\'orario previsto è già passato: aggiornalo prima di mandare l\'annuncio.';
        }

        return null;
    }

    private function validated(Request $request, bool $strict): array
    {
        return $request->validate([
            'subject' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:3000'],
            'send_again' => $strict ? ['nullable', 'boolean'] : ['nullable'],
        ], [], ['subject' => "l'oggetto", 'body' => 'il testo di apertura']);
    }

    private function ensureMidalario(Quiz $quiz): void
    {
        abort_unless($quiz->type === 'midalario', 404);
    }
}
