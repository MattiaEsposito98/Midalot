<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Quanti giorni prima dell'inizio il sito annuncia il calendario (0 = nessun annuncio). */
    public function up(): void
    {
        Schema::table('prize_calendars', fn (Blueprint $table) => $table->unsignedTinyInteger('announce_days')->default(2)->after('ends_on'));
    }

    public function down(): void
    {
        Schema::table('prize_calendars', fn (Blueprint $table) => $table->dropColumn('announce_days'));
    }
};
