<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Motore dei profili gestiti da Midalot (docs/13-piano-bot-classifica.md):
 * - users.bot_profile: livello di abilita' (scarso / medio / forte, config/bots.php);
 * - bot_actions: agenda e registro di cosa fa ogni bot (bonus, partite, training).
 *   Una riga per (bot, tipo, gioco): lo stesso One Shot non viene mai pianificato
 *   due volte; per il bonus e il "giorno" target_id = data Ymd.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('bot_profile', 20)->nullable()->after('is_bot');
        });

        Schema::create('bot_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->unsignedBigInteger('target_id')->nullable();
            $table->dateTime('scheduled_at');
            $table->string('status', 12)->default('pending');
            $table->dateTime('done_at')->nullable();
            $table->integer('score')->nullable();
            $table->string('note', 255)->nullable();
            $table->timestamps();

            $table->index(['status', 'scheduled_at']);
            $table->unique(['user_id', 'kind', 'target_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bot_actions');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('bot_profile');
        });
    }
};
