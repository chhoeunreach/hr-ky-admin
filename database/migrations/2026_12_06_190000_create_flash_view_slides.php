<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flash_view_slides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('flash_view_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('position');
            $table->text('media_url');
            $table->unique(['flash_view_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('flash_view_slides');
    }
};
