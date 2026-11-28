<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary()->default(DB::raw('gen_random_uuid()'));
            $table->string('full_name', 120);
            $table->string('email', 150)->unique();
            $table->string('phone', 30)->unique();
            $table->text('password_hash');
            $table->text('avatar_url')->nullable();
            $table->string('city', 80)->default('Abidjan');
            $table->string('commune', 80)->nullable(); // ex: Cocody, Yopougon, Marcory
            $table->decimal('rating', 2, 1)->default(5.0);
            $table->unsignedInteger('reviews_count')->default(0);
            $table->decimal('wallet_balance', 12, 2)->default(0);
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
