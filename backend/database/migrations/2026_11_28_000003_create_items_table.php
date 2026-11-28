<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('items', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('seller_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('category_id')->constrained('categories');
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->decimal('price', 10, 2);
            $table->string('currency', 10)->default('XOF');
            $table->string('condition', 30); // new_with_tags, like_new, good, fair
            $table->string('size', 30)->nullable();
            $table->string('brand', 80)->nullable();
            $table->string('city', 80);
            $table->string('commune', 80)->nullable();
            $table->string('status', 20)->default('available'); // available, reserved, sold
            $table->jsonb('images'); // [{"thumb_url": "...", "full_url": "..."}]
            $table->unsignedInteger('likes_count')->default(0);
            $table->unsignedInteger('views_count')->default(0);
            $table->timestampsTz();
        });

        // Tableau PostgreSQL natif (non supporté par le Schema builder)
        DB::statement("ALTER TABLE items ADD COLUMN tags TEXT[] NOT NULL DEFAULT '{}'");

        // Contraintes de valeurs autorisées
        DB::statement("ALTER TABLE items ADD CONSTRAINT items_condition_check
            CHECK (condition IN ('new_with_tags', 'like_new', 'good', 'fair'))");
        DB::statement("ALTER TABLE items ADD CONSTRAINT items_status_check
            CHECK (status IN ('available', 'reserved', 'sold'))");
        DB::statement('ALTER TABLE items ADD CONSTRAINT items_price_check CHECK (price > 0)');

        // Index du feed et des tags
        DB::statement('CREATE INDEX idx_items_feed ON items (status, category_id, city, price, created_at DESC)');
        DB::statement('CREATE INDEX idx_items_tags ON items USING GIN (tags)');
        DB::statement('CREATE INDEX idx_items_seller ON items (seller_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('items');
    }
};
