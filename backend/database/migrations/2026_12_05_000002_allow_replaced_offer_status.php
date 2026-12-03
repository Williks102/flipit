<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // « replaced » : une nouvelle offre de l'autre partie a pris la place de cette offre en attente
        DB::statement('ALTER TABLE messages DROP CONSTRAINT IF EXISTS messages_offer_status_check');
        DB::statement("ALTER TABLE messages ADD CONSTRAINT messages_offer_status_check
            CHECK (offer_status IS NULL OR offer_status IN ('pending', 'accepted', 'rejected', 'replaced'))");
    }

    public function down(): void
    {
        DB::statement("UPDATE messages SET offer_status = 'rejected' WHERE offer_status = 'replaced'");
        DB::statement('ALTER TABLE messages DROP CONSTRAINT IF EXISTS messages_offer_status_check');
        DB::statement("ALTER TABLE messages ADD CONSTRAINT messages_offer_status_check
            CHECK (offer_status IS NULL OR offer_status IN ('pending', 'accepted', 'rejected'))");
    }
};
