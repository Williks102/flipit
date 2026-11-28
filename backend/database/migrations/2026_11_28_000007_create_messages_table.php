<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->foreignUuid('conversation_id')->constrained('conversations')->cascadeOnDelete();
            $table->foreignUuid('sender_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 20)->default('text'); // text, offer, system
            $table->text('content')->nullable();
            $table->decimal('offer_amount', 10, 2)->nullable();
            $table->string('offer_status', 20)->nullable(); // pending, accepted, rejected
            $table->timestampsTz();

            $table->index(['conversation_id', 'created_at']);
        });

        DB::statement("ALTER TABLE messages ADD CONSTRAINT messages_type_check
            CHECK (type IN ('text', 'offer', 'system'))");
        DB::statement("ALTER TABLE messages ADD CONSTRAINT messages_offer_status_check
            CHECK (offer_status IS NULL OR offer_status IN ('pending', 'accepted', 'rejected'))");
        DB::statement('ALTER TABLE messages ADD CONSTRAINT messages_offer_amount_check
            CHECK (offer_amount IS NULL OR offer_amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
