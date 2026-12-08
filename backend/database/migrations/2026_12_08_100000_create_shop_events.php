<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Eventi del negozio (es. "Settimana dei supereroi" dal 16 al 24/12):
        // sconto su un gruppo di oggetti, esclusivi in vendita per un periodo,
        // eventuale regalo di monete a tutti quando l'evento comincia.
        Schema::create('shop_events', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('description', 255)->nullable();
            $table->string('icon', 40)->nullable(); // icona Bootstrap, es. bi-snow
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            // Sconto (%) sugli oggetti "in sconto" dell'evento, durante l'evento.
            $table->unsignedTinyInteger('discount')->default(0);
            // Fine della vendita degli esclusivi dell'evento (null = fine evento).
            $table->timestamp('exclusives_until')->nullable();
            // Monete regalate a tutti gli utenti all'inizio dell'evento (0 = nessun regalo).
            $table->unsignedInteger('gift_coins')->default(0);
            $table->timestamp('gift_sent_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('shop_event_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('avatar_item_id')->constrained()->cascadeOnDelete();
            $table->string('role', 12); // sale (in sconto) | exclusive (in vendita solo nel periodo)
            $table->timestamps();

            $table->unique(['shop_event_id', 'avatar_item_id']);
        });

        // Gli esclusivi possono avere anche una data di apertura: prima non si vedono.
        Schema::table('avatar_items', function (Blueprint $table) {
            $table->timestamp('exclusive_from')->nullable()->after('exclusive_open');
        });
    }

    public function down(): void
    {
        Schema::table('avatar_items', function (Blueprint $table) {
            $table->dropColumn('exclusive_from');
        });
        Schema::dropIfExists('shop_event_items');
        Schema::dropIfExists('shop_events');
    }
};
