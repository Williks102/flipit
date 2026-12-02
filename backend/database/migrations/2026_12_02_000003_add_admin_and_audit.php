<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Rôle administrateur : jamais modifiable via l'API publique (absent de $fillable), uniquement par le seeder
            $table->boolean('is_admin')->default(false);
            // Compte suspendu : ne peut plus se connecter ni utiliser l'API
            $table->timestampTz('blocked_at')->nullable();
        });

        // Journal des décisions de l'administrateur (remboursements, suspensions…) : on doit pouvoir les retracer
        Schema::create('admin_audit_logs', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('admin_id')->constrained('users')->cascadeOnDelete();
            $table->string('action', 60);
            $table->string('target_type', 40);
            $table->string('target_id', 64);
            $table->jsonb('details')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['created_at']);
            $table->index(['target_type', 'target_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_audit_logs');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['is_admin', 'blocked_at']);
        });
    }
};
