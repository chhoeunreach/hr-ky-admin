<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('social_user_blocks')) return;

        Schema::create('social_user_blocks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->index();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('blocked_user_id')->index();
            $table->timestamps();
            $table->unique(['user_id', 'blocked_user_id'], 'social_user_block_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_user_blocks');
    }
};
