<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * specs/002-crm-funil-vendas (P21): histórico da oportunidade. Só tem
 * `created_at`, porque o histórico não muda; o ator pode ser o sistema
 * (`user_id` nulo).
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('crm_deal_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crm_deal_id')->constrained('crm_deals')->cascadeOnDelete();
            $table->string('event', 30);
            $table->string('source', 10);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('from_value', 255)->nullable();
            $table->string('to_value', 255)->nullable();
            $table->string('loss_reason_code', 50)->nullable();
            $table->string('loss_reason_name', 100)->nullable();
            $table->string('trigger_type', 100)->nullable();
            $table->unsignedBigInteger('trigger_id')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['crm_deal_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('crm_deal_histories');
    }
};
