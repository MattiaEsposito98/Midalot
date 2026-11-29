<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Contatori anonimi del percorso dei visitatori (visita, ruota, Training da ospite,
     * apertura della registrazione, iscrizione): solo conteggi per giorno, evento e
     * origine della visita. Nessun IP, nessun utente, nessun cookie.
     */
    public function up(): void
    {
        Schema::create('funnel_counts', function (Blueprint $table) {
            $table->id();
            $table->date('day');
            $table->string('event', 40);
            $table->string('source', 40)->default('');
            $table->unsignedInteger('hits')->default(0);
            $table->timestamps();

            $table->unique(['day', 'event', 'source']);
            $table->index(['event', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('funnel_counts');
    }
};
