<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('oauth_access_tokens') || Schema::hasColumn('oauth_access_tokens', 'last_activity_at')) {
            return;
        }

        Schema::table('oauth_access_tokens', function (Blueprint $table) {
            $table->timestamp('last_activity_at')->nullable();
            $table->index(['user_id', 'revoked', 'last_activity_at'], 'oauth_access_tokens_online_idx');
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('oauth_access_tokens') || !Schema::hasColumn('oauth_access_tokens', 'last_activity_at')) {
            return;
        }

        Schema::table('oauth_access_tokens', function (Blueprint $table) {
            $table->dropIndex('oauth_access_tokens_online_idx');
            $table->dropColumn('last_activity_at');
        });
    }
};
