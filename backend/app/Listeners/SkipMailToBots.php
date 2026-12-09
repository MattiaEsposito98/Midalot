<?php

namespace App\Listeners;

use App\Models\User;
use Illuminate\Mail\Events\MessageSending;
use Symfony\Component\Mime\Address;

/**
 * Nessuna email ai profili gestiti da Midalot (users.is_bot): inviti alle
 * sfide, annunci, promemoria, regali. Un solo punto invece di filtrare ogni
 * invio: toglie i loro indirizzi dai destinatari e, se non resta nessuno,
 * annulla l'invio (ritornare false da MessageSending blocca il messaggio).
 */
class SkipMailToBots
{
    public function handle(MessageSending $event): ?bool
    {
        $message = $event->message;

        $all = array_merge($message->getTo(), $message->getCc(), $message->getBcc());
        $emails = array_map(fn (Address $a) => strtolower($a->getAddress()), $all);

        if (! $emails) {
            return null;
        }

        $botEmails = User::where('is_bot', true)
            ->whereIn('email', $emails)
            ->pluck('email')
            ->map(fn ($e) => strtolower($e))
            ->all();

        if (! $botEmails) {
            return null;
        }

        $keep = fn (array $list) => array_values(array_filter(
            $list,
            fn (Address $a) => ! in_array(strtolower($a->getAddress()), $botEmails, true)
        ));

        $to = $keep($message->getTo());
        $cc = $keep($message->getCc());
        $bcc = $keep($message->getBcc());

        if (! $to && ! $cc && ! $bcc) {
            return false;
        }

        $message->to(...$to);
        $message->cc(...$cc);
        $message->bcc(...$bcc);

        return null;
    }
}
