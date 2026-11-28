<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discovery_collections', function (Blueprint $table) {
            $table->id();
            $table->string('title', 100);
            $table->string('subtitle', 150)->nullable();
            $table->string('slug', 100)->unique();
            $table->text('banner_image_url');
            $table->string('theme_color', 7)->default('#111827');
            // ex: {"category_ids": [2, 5], "max_price": 10000, "tags": ["vintage"], "conditions": ["like_new"]}
            $table->jsonb('filter_rules');
            $table->boolean('is_featured')->default(false);
            $table->timestampTz('expires_at')->nullable();
            $table->integer('sort_order')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discovery_collections');
    }
};
