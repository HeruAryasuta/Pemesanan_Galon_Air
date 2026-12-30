<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PRODUCT_DIMENSIONS = [
        'galon-aqua-19-liter' => [
            'length_cm' => 26.5,
            'width_cm' => 26.5,
            'height_cm' => 49,
            'weight_grams' => 19700,
        ],
        'lpg-pertamina-3kg-refill' => [
            'length_cm' => 26,
            'width_cm' => 26,
            'height_cm' => 30,
            'weight_grams' => 8000,
        ],
        'galon-cleo-19-liter' => [
            'length_cm' => 27,
            'width_cm' => 27,
            'height_cm' => 49,
            'weight_grams' => 19700,
        ],
        'lpg-pertamina-12kg-biru' => [
            'length_cm' => 28,
            'width_cm' => 28,
            'height_cm' => 58,
            'weight_grams' => 27100,
        ],
        'aqua-dus-600ml-24' => [
            'length_cm' => 38,
            'width_cm' => 25,
            'height_cm' => 24,
            'weight_grams' => 15000,
        ],
    ];

    public function up(): void
    {
        foreach (self::PRODUCT_DIMENSIONS as $slug => $dimensions) {
            DB::table('products')
                ->where('slug', $slug)
                ->whereNull('length_cm')
                ->whereNull('width_cm')
                ->whereNull('height_cm')
                ->whereNull('weight_grams')
                ->update($dimensions);
        }
    }

    public function down(): void {}
};
