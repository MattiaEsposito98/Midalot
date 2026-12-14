<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Test A/B dei messaggi ai clienti: ogni profilo Instagram nuovo riceve la versione "a" (messaggio attuale)
 * o "b" (messaggio breve con domanda). Vuoto = versione "a" (tutti i profili contattati finora).
 * La versione "b" usa un indirizzo breve diverso (/ig/<settore>-b) cosi' le aperture si contano a parte.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prospects', function (Blueprint $table) {
            $table->string('message_variant', 1)->nullable()->after('proposal');
        });
    }

    public function down(): void
    {
        Schema::table('prospects', function (Blueprint $table) {
            $table->dropColumn('message_variant');
        });
    }
};
