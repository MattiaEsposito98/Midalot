<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use ZipArchive;

/**
 * Backup dei file caricati (avatar, copertine, media delle domande, vetrina):
 * crea uno zip di public/storage in storage/app/backups (fuori dalla cartella
 * pubblica, quindi non scaricabile dal web) e tiene solo gli ultimi N.
 *
 * Il dump del database e' un'altra cosa (scripts/backup-produzione.sh): questo
 * copre solo i file, che il dump non contiene.
 */
class BackupUploads extends Command
{
    protected $signature = 'app:backup-uploads
        {--keep=4 : Quanti backup tenere (i piu vecchi vengono eliminati)}
        {--source= : Cartella da salvare (predefinita: public/storage)}
        {--dest= : Cartella dei backup (predefinita: storage/app/backups)}';

    protected $description = 'Backup zip dei file caricati, con rotazione dei vecchi';

    public const PREFIX = 'file-caricati-';

    public function handle(): int
    {
        $source = rtrim($this->option('source') ?: public_path('storage'), '/\\');
        $dest = rtrim($this->option('dest') ?: storage_path('app/backups'), '/\\');
        $keep = max(1, (int) $this->option('keep'));

        if (! is_dir($source)) {
            $this->error("Cartella da salvare non trovata: {$source}");

            return self::FAILURE;
        }

        File::ensureDirectoryExists($dest);

        $file = $dest . DIRECTORY_SEPARATOR . self::PREFIX . now()->format('Ymd-His') . '.zip';
        $tmp = $file . '.part';

        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            $this->error("Impossibile creare il file {$tmp}");

            return self::FAILURE;
        }

        $count = 0;
        foreach (File::allFiles($source, true) as $f) {
            $relative = str_replace('\\', '/', $f->getRelativePathname());
            $zip->addFile($f->getPathname(), $relative);
            // Immagini e audio sono gia' compressi: salvarli cosi' com'e' e' piu' veloce.
            $zip->setCompressionName($relative, ZipArchive::CM_STORE);
            $count++;
        }

        if (! $zip->close()) {
            @unlink($tmp);
            $this->error('Errore nella scrittura dello zip: backup non creato.');

            return self::FAILURE;
        }

        // Controllo: lo zip si riapre e contiene tutti i file.
        $check = new ZipArchive();
        if ($count > 0 && ($check->open($tmp) !== true || $check->numFiles !== $count)) {
            @unlink($tmp);
            $this->error('Lo zip creato non e\' completo: backup scartato.');

            return self::FAILURE;
        }
        if ($count > 0) {
            $check->close();
        }

        rename($tmp, $file);

        $deleted = $this->rotate($dest, $keep);

        $size = round(filesize($file) / 1048576, 1);
        $this->info("Backup creato: " . basename($file) . " ({$count} file, {$size} MB)");
        if ($deleted) {
            $this->line('Eliminati i backup vecchi: ' . implode(', ', $deleted));
        }

        return self::SUCCESS;
    }

    /** Tiene solo gli ultimi $keep backup (il nome contiene data e ora, quindi l'ordine alfabetico e' cronologico). */
    private function rotate(string $dest, int $keep): array
    {
        $all = glob($dest . DIRECTORY_SEPARATOR . self::PREFIX . '*.zip') ?: [];
        sort($all);
        $old = array_slice($all, 0, max(0, count($all) - $keep));

        foreach ($old as $path) {
            @unlink($path);
        }

        return array_map('basename', $old);
    }
}
