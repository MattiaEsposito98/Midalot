<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Email di annuncio dei Midalario agli utenti registrati:
     * - quizzes.midalario_prize: premio della serata (es. "Buono Amazon da 10 euro"), scritto dall'admin;
     * - users.midalario_emails: l'utente vuole ricevere gli annunci (si disattiva dal link nell'email);
     * - midalario_announcements: ogni invio, con testo, stato e avanzamento (si spedisce a lotti).
     */
    public function up(): void
    {
        Schema::table('quizzes', function (Blueprint $table) {
            $table->string('midalario_prize', 150)->nullable()->after('midalario_scheduled_at');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('midalario_emails')->default(true)->after('accepts_challenges');
        });

        Schema::create('midalario_announcements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_id')->constrained('quizzes')->cascadeOnDelete();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('subject', 150);
            $table->text('body');
            $table->string('status', 20)->default('pending'); // pending | sending | done
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('sent')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->unsignedBigInteger('last_user_id')->default(0);
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('midalario_announcements');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('midalario_emails'));
        Schema::table('quizzes', fn (Blueprint $table) => $table->dropColumn('midalario_prize'));
    }
};
