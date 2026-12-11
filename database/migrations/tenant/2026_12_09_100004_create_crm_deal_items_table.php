<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * specs/002-crm-funil-vendas (P15): itens da oportunidade, com cópia do nome e
 * do preço da época. Produto e serviço viram nulo quando excluídos de vez.
 * `quantity` vai até 99.999,99, para a conta do valor caber em `int`.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('crm_deal_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crm_deal_id')->constrained('crm_deals')->cascadeOnDelete();
            $table->string('item_type', 10);
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->foreignId('service_id')->nullable()->constrained('services')->nullOnDelete();
            $table->string('name', 150);
            $table->unsignedBigInteger('unit_price');
            $table->decimal('quantity', 7, 2);
            $table->unsignedBigInteger('discount')->default(0);
            $table->unsignedBigInteger('total_price');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('crm_deal_items');
    }
};
