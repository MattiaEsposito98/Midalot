<?php

namespace App\Support;

use App\Models\Prospect;
use Illuminate\Support\Str;

/**
 * Bozza del primo messaggio da mandare A MANO a un profilo ("Clienti da contattare").
 * Instagram non permette di precompilare un messaggio (a differenza di WhatsApp): si copia e si incolla.
 *
 * Posizionamento: facciamo SITI WEB su misura che possono aiutare le attività a vendere online.
 * Niente marketing, niente promesse di vendite. Il link porta alla pagina servizi di midalot.live con utm (vedi trackedLink).
 * Usa solo ciò che sappiamo del profilo (nome, città, negozio fisico, ordini in DM, stato del sito verificato),
 * mai cose non verificate. L'apertura cambia da profilo a profilo (in modo stabile) così non si manda
 * sempre lo stesso identico testo. Spiega chi siamo, perché scriviamo e come tirarsi fuori.
 */
class ProspectMessage
{
    public static function for(Prospect $p): string
    {
        // Test A/B: la versione "b" e' un messaggio breve con una domanda e un link tracciato a parte.
        if ($p->message_variant === 'b') {
            return self::variantB($p);
        }

        $name = self::displayName($p);

        // Il negozio fisico si cita SOLO se e' verificato (indirizzo in bio) e c'e' la citta': nel dubbio non se ne parla.
        $hook = ($p->has_physical_store === true && $p->city) ? " e il tuo negozio a {$p->city}" : '';

        // Si apre sempre cosi': "Ciao, sono Antonio di Midalot". Cambia solo la seconda frase (stabile per profilo).
        $seconds = [
            "Ho visto il tuo profilo{$hook} e volevo presentarmi.",
            "Mi è capitato di vedere il tuo profilo{$hook}.",
            "Ti scrivo dopo aver visto il tuo profilo{$hook}.",
        ];
        $opening = "Ciao {$name}, sono Antonio di Midalot (@mida.lot). " . $seconds[crc32((string) $p->instagram_handle) % count($seconds)];

        $parts = [
            $opening,
            "Realizziamo siti web su misura per le attività, pensati per farsi trovare e vendere online. Qui vedi cosa facciamo: " . self::trackedLink($p),
            self::situation($p),
            "Se ti va ne parliamo, senza impegno e con preventivo gratuito. "
                . "Se non ti interessa, dimmelo e non ti scrivo più. Grazie e buona giornata!",
        ];

        return implode("\n\n", array_filter($parts));
    }

    /**
     * Indirizzo breve e pulito per il messaggio (es. https://midalot.live/ig/gioielleria): il sito lo porta alla
     * pagina dei servizi registrando l'origine "instagram / dm" con il settore come campagna (utm_campaign),
     * cosi' nel messaggio non si vedono i parametri. Nessun nome o profilo nell'indirizzo, solo il settore.
     * Frontend: pages/Campagna/CampagnaDm.jsx.
     */
    public static function trackedLink(Prospect $p, string $channel = 'ig'): string
    {
        $sector = Str::limit(Str::slug((string) $p->sector, '-'), 28, '');
        $channel = $channel === 'mail' ? 'mail' : 'ig';

        // Versione "b" del test A/B: stesso percorso con "-b" (campagna clienti_<settore>_b), cosi' si conta a parte.
        if ($channel === 'ig' && $p->message_variant === 'b') {
            $sector = $sector !== '' ? $sector . '-b' : 'b';
        }

        return 'https://midalot.live/' . $channel . ($sector !== '' ? '/' . $sector : '');
    }

    /**
     * Versione "b": breve, una domanda, nessuna affermazione sul sito o sul negozio (non si dice nulla che non
     * si possa sapere con certezza). Cita solo il settore e la citta' con cui abbiamo trovato il profilo.
     */
    private static function variantB(Prospect $p): string
    {
        $name = self::displayName($p);
        $sector = mb_strtolower(trim((string) $p->sector));
        $city = trim((string) $p->city);

        // "a Roma" ma "ad Arezzo" (la d eufonica davanti alla a).
        $in = preg_match('/^a/iu', $city) ? 'ad' : 'a';

        $found = 'Ho trovato il tuo profilo';
        if ($sector !== '' && $city !== '') {
            $found = "Cercando attività di {$sector} {$in} {$city} ho trovato il tuo profilo";
        } elseif ($sector !== '') {
            $found = "Cercando attività di {$sector} ho trovato il tuo profilo";
        }

        $parts = [
            "Ciao {$name}, sono Antonio di Midalot (@mida.lot). {$found}.",
            "Realizziamo siti web su misura per attività come la tua. Ti va di vedere un esempio? " . self::trackedLink($p),
            "Se non ti interessa, dimmelo e non ti scrivo più. Grazie e buona giornata!",
        ];

        return implode("\n\n", $parts);
    }

    /** Oggetto dell'email (azienda senza Instagram): breve e senza trucchi, cambia con la situazione del sito. */
    public static function emailSubject(Prospect $p): string
    {
        $name = self::displayName($p);

        return match ($p->website_status) {
            'broken' => "Il sito di {$name} non si apre",
            'outdated' => "Un sito più moderno per {$name}",
            'yes' => "Una proposta per {$name}",
            default => "Un sito web per {$name}",
        };
    }

    /**
     * Testo dell'email: chi siamo, perche' scriviamo, cosa potremmo fare (siti, prenotazioni, gestionali su misura)
     * e come tirarsi fuori. Solo cose verificate; l'invio lo fa una persona, mai in automatico.
     */
    public static function emailBody(Prospect $p): string
    {
        $name = self::displayName($p);

        $parts = [
            "Buongiorno {$name}, sono Antonio di Midalot (midalot.live).",
            "Realizziamo siti web e piccoli gestionali su misura per attività e aziende, "
                . "per farsi trovare online e lavorare con meno telefonate e meno carta.",
            self::emailSituation($p),
            self::emailNeed($p),
            'Qui vedete cosa facciamo: ' . self::trackedLink($p, 'mail'),
            "Se vi fa piacere ne parliamo, senza impegno e con preventivo gratuito. "
                . "Se invece non siete interessati, rispondete semplicemente \"no grazie\" e non vi scriveremo più.",
            "Grazie per l'attenzione e buona giornata,\nil team di Midalot",
        ];

        return implode("\n\n", array_filter($parts));
    }

    /** Il pezzo "perche' proprio voi" dell'email, in base a cio' che abbiamo verificato sul sito. */
    private static function emailSituation(Prospect $p): ?string
    {
        return match ($p->website_status) {
            'broken' => "Abbiamo provato ad aprire il sito indicato online per la vostra attività ma al momento non si apre correttamente: "
                . "peccato, perché chi vi cerca si ferma lì. Possiamo sistemarlo o rifarlo da zero.",
            'outdated' => "Il sito che avete potrebbe essere rinnovato: oggi la maggior parte dei clienti arriva dal telefono, "
                . "e un sito moderno e veloce aiuta a convincerli e a farvi trovare su Google.",
            'yes' => "Vediamo che avete già un sito: se in futuro volete rinnovarlo o aggiungere strumenti (prenotazioni, preventivi, gestione clienti), siamo a disposizione.",
            'none', 'link_only' => "Online non abbiamo trovato un sito vostro (solo la scheda su Google o i social): "
                . "un sito con contatti, orari e servizi aiuta a farsi trovare e a ricevere richieste.",
            default => null,
        };
    }

    /** Una frase sul bisogno specifico, solo se lo abbiamo annotato (es. "prenotazioni delle guide"). */
    private static function emailNeed(Prospect $p): ?string
    {
        $need = trim((string) $p->need);

        return $need === '' ? null : "Per un'attività come la vostra può essere utile anche uno strumento per gestire meglio: {$need}.";
    }

    /** Il pezzo "perché proprio te", in base a cosa abbiamo verificato. */
    private static function situation(Prospect $p): string
    {
        if ($p->website_status === 'broken') {
            return "Ho provato ad aprire il sito indicato nel tuo profilo ma al momento non si apre correttamente: peccato, perché chi ti cerca online si ferma lì. Potremmo sistemarlo o rifarlo da zero.";
        }

        if ($p->website_status === 'yes') {
            return "Vedo che hai già un sito: se in futuro vuoi rinnovarlo o migliorarlo per vendere meglio online, siamo a disposizione.";
        }

        if ($p->website_status === 'outdated') {
            return "Il sito che hai potrebbe essere rinnovato: oggi la maggior parte dei clienti arriva dal telefono, e un sito moderno e veloce aiuta a convincerli e a farti trovare su Google.";
        }

        if (in_array($p->website_status, ['none', 'link_only'], true)) {
            if ($p->orders_in_dm) {
                return "Ho notato che gli ordini li gestisci direttamente in messaggio: un sito semplice con il catalogo può farti risparmiare tempo e farti trovare anche da chi non ti segue su Instagram.";
            }

            return match ($p->proposal) {
                'ecommerce' => "Online non vedo ancora un sito tuo: un negozio online potrebbe aiutarti a vendere anche fuori orario e fuori città.",
                'prenotazioni' => "Online non vedo ancora un sito tuo: un sito con prenotazioni online potrebbe farti risparmiare telefonate e messaggi.",
                default => "Online non vedo ancora un sito tuo: un sito vetrina moderno, pensato per lo smartphone, potrebbe farti trovare su Google con indirizzo, orari e prodotti.",
            };
        }

        return "Se ti interessa, un sito pensato per la tua attività può aiutarti a farti conoscere e a vendere online.";
    }

    /** Nome breve per il saluto: senza il testo tra parentesi; se manca, il nome del profilo. */
    public static function displayName(Prospect $p): string
    {
        $name = trim((string) preg_replace('/\s*\(.*?\)\s*/u', ' ', (string) $p->name));

        return $name !== '' ? $name : (string) ($p->instagram_handle ?: 'attività');
    }
}
