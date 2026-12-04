<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Signalements d'un article ou d'un utilisateur par un autre utilisateur, traités par l'administrateur
        Schema::create('reports', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('reporter_id')->constrained('users')->cascadeOnDelete();
            $table->string('target_type', 10);
            $table->uuid('target_id');
            $table->string('reason', 20);
            $table->text('details')->nullable();
            $table->string('status', 12)->default('open');
            $table->foreignUuid('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('handled_note')->nullable();
            $table->timestampTz('handled_at')->nullable();
            $table->timestampsTz();
            $table->index(['status', 'created_at']);
            $table->index(['target_type', 'target_id']);
        });
        DB::statement("ALTER TABLE reports ADD CONSTRAINT reports_target_type_check CHECK (target_type IN ('item', 'user'))");
        DB::statement("ALTER TABLE reports ADD CONSTRAINT reports_status_check CHECK (status IN ('open', 'resolved', 'dismissed'))");
        // Un utilisateur ne peut avoir qu'un signalement ouvert par cible
        DB::statement("CREATE UNIQUE INDEX reports_one_open_per_target ON reports (reporter_id, target_type, target_id) WHERE status = 'open'");

        // Avis laissés après une vente terminée : un par personne et par commande
        Schema::create('reviews', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('order_id')->constrained('orders')->cascadeOnDelete();
            $table->foreignUuid('reviewer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('reviewee_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedSmallInteger('rating');
            $table->text('comment')->nullable();
            $table->timestampsTz();
            $table->unique(['order_id', 'reviewer_id']);
            $table->index(['reviewee_id', 'created_at']);
        });
        DB::statement('ALTER TABLE reviews ADD CONSTRAINT reviews_rating_check CHECK (rating BETWEEN 1 AND 5)');
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
        Schema::dropIfExists('reports');
    }
};
