<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Essais de PIN comptés dans la base (sous verrou de la ligne) : insensibles aux requêtes
            // parallèles et aux redémarrages du serveur, contrairement à un compteur en cache
            $table->unsignedSmallInteger('pin_attempts')->default(0);
            $table->timestampTz('pin_locked_until')->nullable();

            // Litige et traçabilité des décisions
            $table->text('dispute_reason')->nullable();
            $table->timestampTz('disputed_at')->nullable();
            $table->string('resolution_note', 255)->nullable();
        });

        // « cancelled » : commande abandonnée (le paiement n'a pas pu être initialisé)
        DB::statement('ALTER TABLE orders DROP CONSTRAINT orders_status_check');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_status_check
            CHECK (status IN ('pending_payment', 'paid_in_escrow', 'shipped', 'delivered', 'completed', 'disputed', 'refunded', 'cancelled'))");
    }

    public function down(): void
    {
        DB::table('orders')->where('status', 'cancelled')->update(['status' => 'refunded']);

        DB::statement('ALTER TABLE orders DROP CONSTRAINT orders_status_check');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_status_check
            CHECK (status IN ('pending_payment', 'paid_in_escrow', 'shipped', 'delivered', 'completed', 'disputed', 'refunded'))");

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['pin_attempts', 'pin_locked_until', 'dispute_reason', 'disputed_at', 'resolution_note']);
        });
    }
};
