<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Training da cui e' stata pescata la domanda (Pesca dai Training): serve a
        // mostrare "Categoria > Sottocategoria > Training" sotto la domanda del One Shot.
        Schema::table('questions', function (Blueprint $table) {
            $table->foreignId('origin_quiz_id')->nullable()->after('quiz_id')->constrained('quizzes')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('origin_quiz_id');
        });
    }
};
