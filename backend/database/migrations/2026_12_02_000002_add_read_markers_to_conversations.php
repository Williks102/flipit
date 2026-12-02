<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            // Jusqu'où chaque participant a lu : les messages de l'autre postérieurs à cette date sont « non lus »
            $table->timestampTz('buyer_last_read_at')->nullable();
            $table->timestampTz('seller_last_read_at')->nullable();
        });

        // Les conversations existantes sont considérées comme lues : pas de pastilles artificielles au déploiement
        DB::table('conversations')->update(['buyer_last_read_at' => now(), 'seller_last_read_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropColumn(['buyer_last_read_at', 'seller_last_read_at']);
        });
    }
};
