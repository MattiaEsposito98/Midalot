<?php

namespace App\Mail;

use App\Models\Quiz;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Email;

/**
 * Email di annuncio di un Midalario a tutti gli utenti registrati che ricevono gli avvisi.
 * Oggetto e testo introduttivo li scrive l'admin; data, premio, "come funziona",
 * pulsante e link per non ricevere piu' gli annunci sono fissi nel modello.
 */
class MidalarioAnnouncementMail extends Mailable
{
    public string $joinUrl;

    public string $unsubscribeUrl;

    public string $nickname;

    /** @param User|null $user null solo per l'anteprima in admin */
    public function __construct(
        public Quiz $quiz,
        public ?User $user,
        public string $mailSubject,
        public string $intro,
    ) {
        $this->joinUrl = rtrim(config('app.frontend_url'), '/') . '/midalario/' . $quiz->id;
        $this->nickname = $user?->nickname ?? 'nickname';
        $this->unsubscribeUrl = $user
            ? URL::signedRoute('midalario-emails.unsubscribe', ['user' => $user->id])
            : '#';
    }

    public function build()
    {
        $mail = $this->subject($this->mailSubject)->view('emails.midalario-announcement');

        if ($this->user) {
            $url = $this->unsubscribeUrl;
            $mail->withSymfonyMessage(function (Email $message) use ($url) {
                $message->getHeaders()->addTextHeader('List-Unsubscribe', '<' . $url . '>');
            });
        }

        return $mail;
    }

    /** Oggetto proposto, da modificare in admin. */
    public static function defaultSubject(Quiz $quiz): string
    {
        $when = $quiz->midalario_scheduled_at?->locale('it');
        $quando = $when ? Str::ucfirst($when->translatedFormat('l j F')) . ' alle ' . $when->format('H:i') : 'Presto';

        $subject = "{$quiz->title}: {$quando}";

        // Un premio lungo non sta nell'oggetto (massimo 150 caratteri): resta nel testo dell'email.
        if ($quiz->midalario_prize) {
            $full = "{$subject}, in palio {$quiz->midalario_prize}";
            $subject = mb_strlen($full) <= 100 ? $full : "{$subject}, premi in palio!";
        } else {
            $subject .= " 🎙️";
        }

        return Str::limit($subject, 147);
    }

    /** Testo introduttivo proposto, da modificare in admin. */
    public static function defaultIntro(Quiz $quiz): string
    {
        return "Torna il Midalario, il quiz live di Midalot: tutti rispondono alle stesse domande nello stesso momento "
            . "e più sei veloce a rispondere giusto, più punti fai.\n\n"
            . "Questa volta il tema è «{$quiz->title}». Ti aspettiamo!";
    }
}
