<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_units', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 50)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $unitNames = array_merge(
            ['pcs', 'galon', 'botol', 'tabung', 'dus'],
            DB::table('products')->distinct()->pluck('unit')->all(),
        );

        foreach (array_unique($unitNames) as $unitName) {
            if (is_string($unitName) && trim($unitName) !== '') {
                DB::table('product_units')->insertOrIgnore([
                    'name' => trim($unitName),
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        Schema::table('products', function (Blueprint $table): void {
            $table->decimal('length_cm', 8, 2)->nullable()->after('unit');
            $table->decimal('width_cm', 8, 2)->nullable()->after('length_cm');
            $table->decimal('height_cm', 8, 2)->nullable()->after('width_cm');
            $table->decimal('weight_grams', 10, 2)->nullable()->after('height_cm');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn(['length_cm', 'width_cm', 'height_cm', 'weight_grams']);
        });

        Schema::dropIfExists('product_units');
    }
};
