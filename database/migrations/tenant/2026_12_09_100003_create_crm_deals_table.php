<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * specs/002-crm-funil-vendas (decisões 2, 3 e 6): oportunidades. As FKs são
 * `restrict` (P11, P17); dinheiro em centavos (P-04). `won_at` só é
 * preenchido com `status = won`, e `lost_at` só com `status = lost`.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('crm_deals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('contact_id')->constrained('contacts')->restrictOnDelete();
            $table->foreignId('crm_pipeline_id')->constrained('crm_pipelines')->restrictOnDelete();
            $table->foreignId('crm_stage_id')->constrained('crm_stages')->restrictOnDelete();
            $table->string('title', 150);
            $table->string('priority', 10)->default('medium');
            $table->date('expected_close_date')->nullable();
            $table->unsignedBigInteger('total_value')->default(0);
            $table->string('status', 10)->default('open');
            $table->timestamp('won_at')->nullable();
            $table->timestamp('lost_at')->nullable();
            $table->foreignId('crm_loss_reason_id')->nullable()->constrained('crm_loss_reasons')->restrictOnDelete();
            $table->string('lost_note', 500)->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->string('locked_reason', 255)->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['crm_pipeline_id', 'status']);
            $table->index(['user_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('crm_deals');
    }
};
