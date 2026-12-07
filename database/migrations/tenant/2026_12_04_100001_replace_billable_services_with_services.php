<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * specs/001-servicos-unificados (D1, D3): o orçamento passa a referenciar o
 * catálogo `services` pelo pivô `quote_service`, e o catálogo `billable_services`
 * sai junto com os pivôs e com o recibo por serviço.
 *
 * Pode rodar de novo depois de uma falha no meio: cada DDL do MySQL faz commit
 * implícito, então cada passo confere se já foi feito.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('quote_service')) {
            Schema::create('quote_service', function (Blueprint $table) {
                $table->id();
                $table->foreignId('quote_id')->constrained('quotes')->cascadeOnDelete();
                $table->foreignId('service_id')->constrained('services')->restrictOnDelete();
                $table->unsignedBigInteger('amount');

                $table->unique(['quote_id', 'service_id']);
            });
        }

        Schema::dropIfExists('proposal_billable_service');
        Schema::dropIfExists('quote_billable_service');
        Schema::dropIfExists('billable_services');

        if (Schema::hasColumn('proposal_cost_items', 'generates_receipt')) {
            Schema::table('proposal_cost_items', function (Blueprint $table) {
                $table->dropColumn('generates_receipt');
            });
        }
    }

    /**
     * Reverse the migrations.
     *
     * Recria as tabelas antigas vazias (D3) e apaga `quote_service`, com os
     * serviços dos orçamentos criados depois do deploy.
     */
    public function down(): void
    {
        if (! Schema::hasTable('billable_services')) {
            Schema::create('billable_services', function (Blueprint $table) {
                $table->id();
                $table->string('name', 191);
                $table->text('description');
                $table->unsignedBigInteger('price');
                $table->boolean('generates_receipt')->default(false);
                $table->softDeletes();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('quote_billable_service')) {
            Schema::create('quote_billable_service', function (Blueprint $table) {
                $table->id();
                $table->foreignId('quote_id')->constrained('quotes')->cascadeOnDelete();
                $table->foreignId('billable_service_id')->constrained('billable_services')->restrictOnDelete();
                $table->unsignedBigInteger('amount');

                $table->unique(['quote_id', 'billable_service_id']);
            });
        }

        if (! Schema::hasTable('proposal_billable_service')) {
            Schema::create('proposal_billable_service', function (Blueprint $table) {
                $table->id();
                $table->foreignId('proposal_id')->constrained('proposals')->cascadeOnDelete();
                $table->foreignId('billable_service_id')->constrained('billable_services')->restrictOnDelete();
                $table->unsignedBigInteger('amount');

                $table->unique(['proposal_id', 'billable_service_id']);
            });
        }

        if (! Schema::hasColumn('proposal_cost_items', 'generates_receipt')) {
            Schema::table('proposal_cost_items', function (Blueprint $table) {
                $table->boolean('generates_receipt')->default(false)->after('service_description');
            });
        }

        Schema::dropIfExists('quote_service');
    }
};
