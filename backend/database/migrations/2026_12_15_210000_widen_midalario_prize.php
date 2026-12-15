<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Premio della serata: 150 caratteri non bastano per descrivere 1°, 2° e 3° posto. */
    public function up(): void
    {
        Schema::table('quizzes', fn (Blueprint $table) => $table->string('midalario_prize', 255)->nullable()->change());
    }

    public function down(): void
    {
        Schema::table('quizzes', fn (Blueprint $table) => $table->string('midalario_prize', 150)->nullable()->change());
    }
};
