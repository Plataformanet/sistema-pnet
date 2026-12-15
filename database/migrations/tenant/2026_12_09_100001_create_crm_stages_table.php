<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * specs/002-crm-funil-vendas (P11): etapas de um funil. A FK para o funil é
 * `restrict`, e uma etapa usada é desativada (`is_active`). `probability` e
 * `color` não têm padrão: são obrigatórias nos requests.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('crm_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crm_pipeline_id')->constrained('crm_pipelines')->restrictOnDelete();
            $table->string('name', 100);
            $table->unsignedSmallInteger('order');
            $table->unsignedTinyInteger('probability');
            $table->string('color', 7);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['crm_pipeline_id', 'order']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('crm_stages');
    }
};
