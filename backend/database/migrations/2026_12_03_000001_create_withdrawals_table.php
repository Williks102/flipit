<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('withdrawals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('currency', 3)->default('XOF');
            $table->string('method', 20);
            $table->string('phone', 30);
            $table->string('status', 20)->default('requested');
            // Référence de la transaction Mobile Money saisie par l'administrateur quand il a payé
            $table->string('reference', 100)->nullable();
            // Raison du refus (ou de l'annulation)
            $table->string('note', 255)->nullable();
            $table->foreignUuid('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('processed_at')->nullable();
            $table->timestampsTz();
            $table->index(['status', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });

        DB::statement("ALTER TABLE withdrawals ADD CONSTRAINT withdrawals_status_check CHECK (status IN ('requested','paid','rejected','cancelled'))");
        DB::statement('ALTER TABLE withdrawals ADD CONSTRAINT withdrawals_amount_check CHECK (amount > 0)');
        // Une seule demande en attente par vendeur : pas de double retrait du même solde
        DB::statement("CREATE UNIQUE INDEX withdrawals_one_open_per_user ON withdrawals (user_id) WHERE status = 'requested'");
        // Filet de sécurité : un solde ne peut jamais devenir négatif
        DB::statement('ALTER TABLE users ADD CONSTRAINT users_wallet_balance_check CHECK (wallet_balance >= 0)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_wallet_balance_check');
        Schema::dropIfExists('withdrawals');
    }
};
