<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

class BackupUploadsTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/midalot-backup-test-' . Str::random(8);
        File::ensureDirectoryExists($this->root . '/source/covers');
        File::ensureDirectoryExists($this->root . '/source/avatars');
        File::put($this->root . '/source/covers/a.jpg', 'immagine A');
        File::put($this->root . '/source/avatars/b.png', 'immagine B');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    private function run_backup(int $keep = 4): void
    {
        $this->artisan('app:backup-uploads', [
            '--source' => $this->root . '/source',
            '--dest' => $this->root . '/dest',
            '--keep' => $keep,
        ])->assertSuccessful();
    }

    public function test_crea_uno_zip_con_tutti_i_file_e_le_cartelle(): void
    {
        $this->run_backup();

        $zips = glob($this->root . '/dest/file-caricati-*.zip');
        $this->assertCount(1, $zips);

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($zips[0]));
        $this->assertSame(2, $zip->numFiles);
        $this->assertSame('immagine A', $zip->getFromName('covers/a.jpg'));
        $this->assertSame('immagine B', $zip->getFromName('avatars/b.png'));
        $zip->close();
        $this->assertEmpty(glob($this->root . '/dest/*.part'));
    }

    public function test_tiene_solo_gli_ultimi_n_backup(): void
    {
        File::ensureDirectoryExists($this->root . '/dest');
        foreach (['20260101-030000', '20260108-030000', '20260115-030000'] as $old) {
            File::put($this->root . "/dest/file-caricati-{$old}.zip", 'vecchio');
        }
        File::put($this->root . '/dest/altro-file.txt', 'da non toccare');

        $this->run_backup(2);

        $left = array_map('basename', glob($this->root . '/dest/file-caricati-*.zip'));
        sort($left);
        $this->assertCount(2, $left);
        $this->assertSame('file-caricati-20260115-030000.zip', $left[0]);
        $this->assertFileExists($this->root . '/dest/altro-file.txt');
    }

    public function test_fallisce_se_la_cartella_non_esiste(): void
    {
        $this->artisan('app:backup-uploads', [
            '--source' => $this->root . '/non-esiste',
            '--dest' => $this->root . '/dest',
        ])->assertFailed();
    }
}
