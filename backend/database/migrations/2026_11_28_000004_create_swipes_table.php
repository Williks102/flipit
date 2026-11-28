<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('swipes', function (Blueprint $table) {
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('item_id')->constrained('items')->cascadeOnDelete();
            $table->string('action', 15); // like, pass, super_like
            $table->timestampTz('created_at')->useCurrent();

            $table->primary(['user_id', 'item_id']);
        });

        DB::statement("ALTER TABLE swipes ADD CONSTRAINT swipes_action_check
            CHECK (action IN ('like', 'pass', 'super_like'))");

        // Wishlist et rewind : derniers swipes d'un utilisateur par action
        DB::statement('CREATE INDEX idx_swipes_user_action ON swipes (user_id, action, created_at DESC)');
        DB::statement('CREATE INDEX idx_swipes_item ON swipes (item_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('swipes');
    }
};
