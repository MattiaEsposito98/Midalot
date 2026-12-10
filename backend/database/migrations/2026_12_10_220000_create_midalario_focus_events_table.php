<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Uscite dalla pagina durante un Midalario in corso (cambio app o scheda,
 * schermo spento, finestra che perde il focus). Solo per capire cosa fanno i
 * giocatori: non tocca punteggi ne' classifica.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('midalario_focus_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_id')->constrained('quizzes')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            // leave = la pagina non e' piu' in primo piano, return = ci si torna.
            $table->string('event', 10);
            // hidden = pagina nascosta (altra app/scheda, schermo spento), blur = finestra senza focus.
            $table->string('kind', 10);
            // Indice della domanda (0 = prima) secondo l'orologio del server, null fuori dalle domande.
            $table->unsignedSmallInteger('question_index')->nullable();
            // Solo per return: quanto e' rimasto fuori, misurato dal browser.
            $table->unsignedInteger('away_ms')->nullable();
            $table->timestamp('created_at', 3)->nullable();

            $table->index(['quiz_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('midalario_focus_events');
    }
};
