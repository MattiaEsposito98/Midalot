<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Annunci dei nostri progetti in Home (oggi Dimora3D): per gli utenti collegati chi ha
     * cliccato e chi ha nascosto l'annuncio, cosi' resta nascosto su tutti i dispositivi.
     * Gli ospiti non finiscono qui: di loro restano solo i conteggi anonimi in funnel_counts.
     */
    public function up(): void
    {
        Schema::create('promo_interactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('promo', 40);
            $table->unsignedInteger('clicks')->default(0);
            $table->timestamp('last_clicked_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'promo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promo_interactions');
    }
};
