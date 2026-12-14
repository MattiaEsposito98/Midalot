<?php

namespace App\Console\Commands;

use App\Models\Prospect;
use App\Models\ProspectSearch;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Importa in "Clienti da contattare" i profili raccolti a mano su Instagram (solo dati pubblici di attivita').
 *
 * Formato del file JSON:
 *   {
 *     "search": { "name": "...", "region": "Campania", "city": "Napoli", "sector": "Abbigliamento", "searched_at": "2026-11-19" },
 *     "prospects": [
 *       { "handle": "@nome", "name": "...", "followers": 1200, "region": "...", "city": "...", "sector": "...", "bio": "...",
 *         "website_url": "...", "email": "...", "phone": "...", "has_physical_store": true, "orders_in_dm": false,
 *         "website_status": "none|link_only|outdated|yes|unknown", "activity": "active|inactive|unverified",
 *         "signals": "...", "proposal": "vetrina|ecommerce|prenotazioni|gestionale", "priority": "A|B|C" }
 *     ]
 *   }
 * Aziende senza Instagram: al posto di "handle" si da' "name" (+ "city", "email", "phone", "need"): si contattano via email/telefono.
 * Serve "handle" oppure "name". Regione, citta' e settore mancanti si prendono dalla ricerca.
 * Doppioni (handle gia' presente o ripetuto nel file) scartati e elencati; con errori o --dry-run non si scrive nulla.
 * Nessun invio di messaggi: i contatti si fanno a mano.
 */
class ImportProspects extends Command
{
    protected $signature = 'app:import-prospects {file : Percorso del file JSON} {--dry-run : Mostra il report senza scrivere nulla}';

    protected $description = 'Importa profili Instagram di attivita\' in "Clienti da contattare", scartando i doppioni';

    public function handle(): int
    {
        $file = $this->argument('file');
        $dry = (bool) $this->option('dry-run');

        if (! is_file($file)) {
            $this->error("File non trovato: {$file}");

            return self::FAILURE;
        }

        $json = json_decode((string) file_get_contents($file), true);
        if (! is_array($json) || ! isset($json['prospects']) || ! is_array($json['prospects'])) {
            $this->error('JSON non valido: serve un oggetto con la lista "prospects".');

            return self::FAILURE;
        }

        $errors = [];
        $searchData = $this->validateSearch($json['search'] ?? null, $errors);

        // Normalizza e valida ogni profilo; i doppioni nel file si scartano.
        $rows = [];
        $skipped = [];
        $seen = [];
        foreach ($json['prospects'] as $i => $item) {
            $n = $i + 1;
            if (! is_array($item)) {
                $errors[] = "#{$n}: voce non valida";
                continue;
            }
            $handle = Prospect::normalizeHandle((string) ($item['handle'] ?? ''));
            $label = $handle !== '' ? "#{$n} (@{$handle})" : "#{$n} (" . ($this->str($item['name'] ?? null) ?? 'senza nome') . ')';

            [$row, $itemErrors] = $this->normalizeItem($item, $handle, $searchData);
            foreach ($itemErrors as $msg) {
                $errors[] = "{$label}: {$msg}";
            }
            if ($itemErrors) {
                continue;
            }

            // Chiave: profilo Instagram, oppure nome+citta' per le aziende senza profilo.
            $key = $handle !== '' ? $handle : $this->companyKey($row['name'], $row['city']);
            if (isset($seen[$key])) {
                $skipped[] = [$key, 'ripetuto nello stesso file'];
                continue;
            }
            $seen[$key] = true;
            $rows[$key] = $row;
        }

        if ($errors) {
            $this->error('Errori nel file, nessuna scrittura:');
            foreach ($errors as $e) {
                $this->line(" - {$e}");
            }

            return self::FAILURE;
        }

        // Doppioni rispetto a cio' che e' gia' in elenco.
        // Profili Instagram: per handle. Aziende senza profilo: per nome + citta'.
        $existing = $rows ? Prospect::whereIn('instagram_handle', array_keys($rows))->pluck('instagram_handle')->all() : [];
        $existing = array_merge($existing, Prospect::whereNull('instagram_handle')->get(['name', 'city'])
            ->map(fn (Prospect $p) => $this->companyKey($p->name, $p->city))->all());
        foreach ($existing as $key) {
            if (isset($rows[$key])) {
                $skipped[] = [$key, 'gia\' presente in elenco'];
                unset($rows[$key]);
            }
        }

        $searchExists = $searchData ? ProspectSearch::where('name', $searchData['name'])->exists() : false;

        if (! $dry && $rows) {
            DB::transaction(function () use ($rows, $searchData) {
                $search = $searchData ? ProspectSearch::firstOrCreate(['name' => $searchData['name']], $searchData) : null;
                // Test A/B dei messaggi: i profili Instagram nuovi si alternano a / b (si riparte da dove era arrivato l'ultimo).
                $next = Prospect::whereNotNull('message_variant')->orderByDesc('id')->value('message_variant') === 'a' ? 'b' : 'a';
                foreach ($rows as $row) {
                    $variant = null;
                    if (! empty($row['instagram_handle'])) {
                        $variant = $next;
                        $next = $next === 'a' ? 'b' : 'a';
                    }
                    Prospect::create($row + ['prospect_search_id' => $search?->id, 'message_variant' => $variant]);
                }
            });
        } elseif (! $dry && $searchData && ! $searchExists) {
            // Nessun profilo nuovo: la ricerca si crea comunque, cosi' risulta "fatta" anche se tutto era gia' in elenco.
            ProspectSearch::firstOrCreate(['name' => $searchData['name']], $searchData);
        }

        $this->report($rows, $skipped, $searchData, $searchExists, $dry);

        return self::SUCCESS;
    }

    /** @return array<string, mixed>|null */
    private function validateSearch(mixed $search, array &$errors): ?array
    {
        if ($search === null) {
            return null;
        }
        if (! is_array($search)) {
            $errors[] = '"search": deve essere un oggetto';

            return null;
        }

        $region = $this->str($search['region'] ?? null);
        $city = $this->str($search['city'] ?? null);
        $sector = $this->str($search['sector'] ?? null);
        $date = $this->str($search['searched_at'] ?? null);

        if ($sector === null) {
            $errors[] = '"search": il settore e\' obbligatorio';
        }
        if ($region !== null && ! in_array($region, Prospect::REGIONS, true)) {
            $errors[] = "\"search\": regione \"{$region}\" non riconosciuta";
        }
        if ($date !== null && (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || strtotime($date) === false)) {
            $errors[] = '"search": "searched_at" deve essere nel formato AAAA-MM-GG';
            $date = null;
        }
        if ($errors) {
            return null;
        }

        $name = $this->str($search['name'] ?? null)
            ?? collect([$region, $city, $sector, ($date ? \Carbon\Carbon::parse($date) : now())->format('d/m/Y')])->filter()->implode(' · ');

        return [
            'name' => mb_substr($name, 0, 150),
            'region' => $region,
            'city' => $city,
            'sector' => $sector,
            'status' => 'in_progress',
            'searched_at' => $date ?? today()->toDateString(),
        ];
    }

    /** @return array{0: array<string, mixed>, 1: list<string>} */
    private function normalizeItem(array $item, string $handle, ?array $search): array
    {
        $errors = [];

        if ($handle === '') {
            // Azienda senza Instagram: serve almeno il nome.
            if ($this->str($item['name'] ?? null) === null) {
                $errors[] = 'serve "handle" (profilo Instagram) oppure "name" (azienda senza Instagram)';
            }
        } elseif (mb_strlen($handle) > 60 || ! preg_match('/^[a-z0-9._]+$/', $handle)) {
            $errors[] = 'handle non valido (solo lettere, numeri, punto e trattino basso)';
        }

        $followers = $item['followers'] ?? null;
        if ($followers !== null && (! is_int($followers) || $followers < 0)) {
            $errors[] = '"followers" deve essere un intero >= 0';
        }

        $websiteUrl = null;
        $rawUrl = $this->str($item['website_url'] ?? null);
        if ($rawUrl !== null) {
            $websiteUrl = Prospect::safeUrl($rawUrl);
            if ($websiteUrl === null || mb_strlen($websiteUrl) > 255) {
                $errors[] = "\"website_url\" non valido (solo http/https): {$rawUrl}";
                $websiteUrl = null;
            }
        }

        $email = $this->str($item['email'] ?? null);
        if ($email !== null && (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190)) {
            $errors[] = "\"email\" non valida: {$email}";
        }

        $region = $this->str($item['region'] ?? null) ?? $search['region'] ?? null;
        if ($region !== null && ! in_array($region, Prospect::REGIONS, true)) {
            $errors[] = "regione \"{$region}\" non riconosciuta";
        }

        $enum = function (string $key, array $allowed, ?string $default) use ($item, &$errors): ?string {
            $v = $this->str($item[$key] ?? null);
            if ($v === null) {
                return $default;
            }
            if (! array_key_exists($v, $allowed)) {
                $errors[] = "\"{$key}\" non valido: {$v} (ammessi: " . implode(', ', array_keys($allowed)) . ')';

                return $default;
            }

            return $v;
        };
        $websiteStatus = $enum('website_status', Prospect::WEBSITE_STATUSES, 'unknown');
        $activity = $enum('activity', Prospect::ACTIVITIES, 'unverified');
        $proposal = $enum('proposal', Prospect::PROPOSALS, null);
        $priority = $enum('priority', Prospect::PRIORITIES, 'B');

        $bool = function (string $key) use ($item, &$errors): ?bool {
            $v = $item[$key] ?? null;
            if ($v === null) {
                return null;
            }
            if (! is_bool($v)) {
                $errors[] = "\"{$key}\" deve essere true o false";

                return null;
            }

            return $v;
        };

        $limited = function (string $key, int $max, mixed $fallback = null) use ($item, &$errors): ?string {
            $v = $this->str($item[$key] ?? null) ?? $fallback;
            if ($v !== null && mb_strlen($v) > $max) {
                $errors[] = "\"{$key}\" supera {$max} caratteri";

                return null;
            }

            return $v;
        };

        $row = [
            'instagram_handle' => $handle !== '' ? $handle : null,
            'name' => $limited('name', 150),
            'followers' => $followers,
            'region' => $region,
            'city' => $limited('city', 80, $search['city'] ?? null),
            'sector' => $limited('sector', 60, $search['sector'] ?? null),
            'bio' => $limited('bio', 2000),
            'website_url' => $websiteUrl,
            'email' => $email,
            'phone' => $limited('phone', 40),
            'has_physical_store' => $bool('has_physical_store'),
            'orders_in_dm' => $bool('orders_in_dm'),
            'website_status' => $websiteStatus,
            'activity' => $activity,
            'signals' => $limited('signals', 2000),
            'proposal' => $proposal,
            'need' => $limited('need', 200),
            'priority' => $priority,
            'status' => 'to_contact',
        ];

        return [$row, $errors];
    }

    /** Chiave per riconoscere un'azienda senza Instagram: nome + citta' in minuscolo. */
    private function companyKey(?string $name, ?string $city): string
    {
        return 'azienda:' . mb_strtolower(trim((string) $name)) . ' (' . mb_strtolower(trim((string) $city)) . ')';
    }

    private function str(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private function report(array $rows, array $skipped, ?array $search, bool $searchExists, bool $dry): void
    {
        $this->info($dry ? 'DRY-RUN: nessuna scrittura.' : 'Importati (stato "Da contattare").');
        if ($search) {
            $this->line('Ricerca: ' . $search['name'] . ($searchExists ? ' (esistente, riusata)' : ($dry ? ' (verra\' creata)' : ' (creata, in corso)')));
        } else {
            $this->line('Ricerca: nessuna (profili senza ricerca collegata)');
        }

        $table = [];
        foreach ($rows as $key => $r) {
            $table[] = [
                $r['instagram_handle'] ? '@' . $r['instagram_handle'] : ($r['name'] . ' (azienda)'),
                $r['followers'] ?? '-',
                $r['city'] ?? '-',
                $r['sector'] ?? '-',
                $r['website_status'],
                $r['activity'],
                $r['priority'],
            ];
        }
        if ($table) {
            $this->table(['Profilo', 'Follower', 'Citta', 'Settore', 'Sito', 'Attivita', 'Priorita'], $table);
        }

        $this->line('Nuovi profili: ' . count($rows) . ' | scartati come doppioni: ' . count($skipped));
        foreach ($skipped as [$key, $why]) {
            $this->warn(' scartato ' . (str_starts_with($key, 'azienda:') ? substr($key, 8) : '@' . $key) . " -> {$why}");
        }
    }
}
