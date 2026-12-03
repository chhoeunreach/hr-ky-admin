<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL commits CREATE TABLE immediately. If a later statement in this
        // migration fails, the first table remains while Laravel marks the
        // migration as pending. Guard each table so rerunning can recover.
        if (!Schema::hasTable('delivery_commission_rules')) {
            Schema::create('delivery_commission_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('calculation_method', 20)->default('per_delivery');
            $table->decimal('amount_per_delivery', 12, 2)->default(0);
            $table->decimal('amount_per_km', 12, 2)->default(0);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('delivery_type', 30)->nullable();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            // Avoid MySQL's 64-character identifier limit for Laravel's
            // generated name on this long table name.
            });
        }

        if (!Schema::hasTable('delivery_commissions')) {
            Schema::create('delivery_commissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_id')->unique()->constrained('deliveries')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('rule_id')->nullable()->constrained('delivery_commission_rules')->nullOnDelete();
            $table->string('rule_name', 150)->nullable();
            $table->decimal('distance_km', 10, 3)->default(0);
            $table->decimal('amount_per_delivery', 12, 2)->default(0);
            $table->decimal('amount_per_km', 12, 2)->default(0);
            $table->decimal('amount', 12, 2)->default(0);
            $table->string('status', 20)->default('pending');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('payment_reference', 100)->nullable();
            $table->decimal('adjustment_amount', 12, 2)->default(0);
            $table->text('adjustment_reason')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_commissions');
        Schema::dropIfExists('delivery_commission_rules');
    }
};
