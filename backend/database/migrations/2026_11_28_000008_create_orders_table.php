<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('item_id')->constrained('items');
            $table->foreignUuid('buyer_id')->constrained('users');
            $table->foreignUuid('seller_id')->constrained('users');
            $table->decimal('item_price', 10, 2);
            $table->decimal('buyer_protection_fee', 10, 2);
            $table->decimal('delivery_fee', 10, 2)->default(0);
            $table->decimal('total_paid', 10, 2);
            $table->string('status', 30)->default('pending_payment');
            $table->string('delivery_pin', 4)->nullable(); // code à 4 chiffres remis à la livraison
            $table->string('paystack_reference', 120)->nullable()->unique();
            $table->timestampsTz();
            $table->timestampTz('completed_at')->nullable();

            $table->index(['buyer_id', 'created_at']);
            $table->index(['seller_id', 'created_at']);
            $table->index('item_id');
        });

        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_status_check
            CHECK (status IN ('pending_payment', 'paid_in_escrow', 'shipped', 'delivered', 'completed', 'disputed', 'refunded'))");
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_amounts_check
            CHECK (item_price > 0 AND buyer_protection_fee >= 0 AND delivery_fee >= 0 AND total_paid > 0)');
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_participants_check
            CHECK (buyer_id <> seller_id)');

        // Garde-fou contre le double achat : un article n'a qu'une seule commande payée.
        // Les commandes 'pending_payment' (paiement non terminé) ne bloquent pas les autres acheteurs.
        DB::statement("CREATE UNIQUE INDEX idx_orders_paid_item ON orders (item_id)
            WHERE status IN ('paid_in_escrow', 'shipped', 'delivered', 'completed', 'disputed')");
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
