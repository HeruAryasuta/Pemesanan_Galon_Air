<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('movement_type', 32);
            $table->bigInteger('quantity');
            $table->unsignedInteger('stock_before');
            $table->unsignedInteger('stock_after');
            $table->string('reference_type', 50)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('reference_label', 150)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['product_id', 'created_at']);
            $table->index(['reference_type', 'reference_id']);
        });

        Schema::create('stock_opnames', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_opname_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stock_opname_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('system_stock');
            $table->unsignedInteger('counted_stock');
            $table->bigInteger('stock_difference');
            $table->timestamps();
            $table->unique(['stock_opname_id', 'product_id']);
        });

        DB::table('products')->orderBy('id')->chunkById(100, function ($products): void {
            foreach ($products as $product) {
                $stock = (int) $product->stock;
                DB::table('stock_movements')->insert([
                    'product_id' => $product->id,
                    'recorded_by' => null,
                    'movement_type' => 'opening_balance',
                    'quantity' => $stock,
                    'stock_before' => 0,
                    'stock_after' => $stock,
                    'reference_type' => 'migration',
                    'reference_id' => $product->id,
                    'reference_label' => 'Saldo awal migrasi',
                    'notes' => 'Saldo stok saat kartu stok mulai digunakan; riwayat sebelum migrasi tidak tersedia.',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_opname_items');
        Schema::dropIfExists('stock_opnames');
        Schema::dropIfExists('stock_movements');
    }
};
