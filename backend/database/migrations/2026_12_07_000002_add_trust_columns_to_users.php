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
            // Vérification d'identité du vendeur : none, pending, approved, rejected
            $table->string('verification_status', 10)->default('none');
            // Identifiant Cloudinary (livraison « authenticated », jamais publique) de la pièce d'identité, supprimée après décision
            $table->text('verification_document_id')->nullable();
            $table->timestampTz('verification_submitted_at')->nullable();
            $table->timestampTz('verified_at')->nullable();
            $table->text('verification_note')->nullable();
            // Conditions d'utilisation acceptées (version et date)
            $table->string('terms_version', 20)->nullable();
            $table->timestampTz('terms_accepted_at')->nullable();
            // Compte supprimé (données personnelles anonymisées ; les commandes sont conservées)
            $table->timestampTz('deleted_at')->nullable();
        });
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_verification_status_check CHECK (verification_status IN ('none', 'pending', 'approved', 'rejected'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_verification_status_check');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['verification_status', 'verification_document_id', 'verification_submitted_at', 'verified_at', 'verification_note', 'terms_version', 'terms_accepted_at', 'deleted_at']);
        });
    }
};
