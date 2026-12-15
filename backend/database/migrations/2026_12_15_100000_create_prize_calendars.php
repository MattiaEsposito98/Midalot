<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Calendari a premi (Befana, estate, avvento...): una casella al giorno
        // con monete, piu' i premi per chi e' costante.
        Schema::create('prize_calendars', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('description', 255)->nullable();
            $table->string('icon', 40)->nullable();
            $table->string('palette', 20)->default('inverno');
            $table->date('starts_on');
            $table->date('ends_on'); // compreso
            // Giorni di fila -> monete (una volta sola). 0 = premio non previsto.
            $table->unsignedTinyInteger('streak_days')->default(0);
            $table->unsignedInteger('streak_coins')->default(0);
            // Numero minimo di caselle aperte -> oggetto dell'avatar.
            $table->unsignedTinyInteger('min_boxes')->default(0);
            $table->foreignId('min_item_id')->nullable()->constrained('avatar_items')->nullOnDelete();
            // Tutte le caselle -> monete e/o oggetto.
            $table->unsignedInteger('full_coins')->default(0);
            $table->foreignId('full_item_id')->nullable()->constrained('avatar_items')->nullOnDelete();
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });

        Schema::create('prize_calendar_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prize_calendar_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('position'); // 1 = primo giorno
            $table->unsignedInteger('coins');
            // Oggetto in regalo oltre alle monete (solo in alcune caselle).
            $table->foreignId('avatar_item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('game', 30)->nullable(); // chiave di config/calendars.php
            $table->timestamps();

            $table->unique(['prize_calendar_id', 'position']);
        });

        Schema::create('prize_calendar_openings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prize_calendar_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('position');
            $table->unsignedInteger('coins');
            $table->timestamps();

            $table->unique(['prize_calendar_id', 'user_id', 'position'], 'calendar_openings_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prize_calendar_openings');
        Schema::dropIfExists('prize_calendar_days');
        Schema::dropIfExists('prize_calendars');
    }
};
