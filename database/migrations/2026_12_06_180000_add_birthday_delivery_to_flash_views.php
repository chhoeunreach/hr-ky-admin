<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('flash_views', function (Blueprint $table) {
            $table->unsignedBigInteger('birthday_company_id')->nullable()->index();
            $table->boolean('is_birthday_template')->default(false);
            $table->string('birthday_occurrence_key', 100)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('flash_views', function (Blueprint $table) {
            $table->dropUnique(['birthday_occurrence_key']);
            $table->dropIndex(['birthday_company_id']);
            $table->dropColumn(['birthday_company_id', 'is_birthday_template', 'birthday_occurrence_key']);
        });
    }
};
