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
            // Prestataire qui a encaissé la commande ; les commandes existantes sont Paystack
            $table->string('payment_provider', 20)->default('paystack');
            // Référence FeexPay (UUID renvoyé à l'initialisation) : sert à rapprocher webhook et statut
            $table->string('feexpay_reference', 120)->nullable()->unique();
            // Numéro et réseau de l'acheteur : le remboursement FeexPay se fait par transfert vers ce numéro
            $table->string('payer_phone', 20)->nullable();
            $table->string('payer_network', 20)->nullable();
            // Transfert de remboursement FeexPay : référence et issue (pending, successful, failed)
            $table->string('refund_reference', 120)->nullable()->unique();
            $table->string('refund_status', 20)->nullable();
        });

        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_payment_provider_check CHECK (payment_provider IN ('paystack', 'feexpay'))");

        // Envois de webhook FeexPay déjà traités : un même envoi (x-feexpay-delivery-id) ne s'applique qu'une fois
        Schema::create('feexpay_deliveries', function (Blueprint $table) {
            $table->string('delivery_id', 80)->primary();
            $table->string('event', 40)->nullable();
            $table->timestampTz('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feexpay_deliveries');
        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_payment_provider_check');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['payment_provider', 'feexpay_reference', 'payer_phone', 'payer_network', 'refund_reference', 'refund_status']);
        });
    }
};
