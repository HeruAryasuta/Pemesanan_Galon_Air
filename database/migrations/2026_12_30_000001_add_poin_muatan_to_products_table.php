<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->decimal('poin_muatan', 4, 2)->default(1)->after('unit');
        });

        DB::table('products')->update(['poin_muatan' => 1]);

        DB::table('products')
            ->whereIn('slug', [
                'aqua-gelas-220ml-48',
                'vit-gelas-200ml-48',
                'aqua-botol-330ml-24',
                'vit-botol-330ml-24',
                'aqua-dus-600ml-24',
                'vit-botol-550ml-24',
            ])
            ->update(['poin_muatan' => 0.5]);

        DB::table('products')
            ->where('slug', 'lpg-pertamina-3kg-refill')
            ->update(['poin_muatan' => 0.65]);

        DB::table('products')
            ->where('slug', 'bright-gas-12kg-isi')
            ->update(['poin_muatan' => 1.4]);
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn('poin_muatan');
        });
    }
};
