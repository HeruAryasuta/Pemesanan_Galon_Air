<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const CATALOG = [
        [
            'slug' => 'galon-aqua-19-liter',
            'category' => 'air-galon',
            'name' => 'Aqua Galon Refill',
            'price' => 22000,
            'unit' => 'galon',
            'length_cm' => 26.5,
            'width_cm' => 26.5,
            'height_cm' => 49,
            'weight_grams' => 19700,
        ],
        [
            'slug' => 'vit-galon-refill',
            'category' => 'air-galon',
            'name' => 'Vit Galon Refill',
            'price' => 16500,
            'unit' => 'galon',
            'length_cm' => 26.5,
            'width_cm' => 26.5,
            'height_cm' => 49,
            'weight_grams' => 19700,
        ],
        [
            'slug' => 'aqua-galon-refill-tabung',
            'category' => 'air-galon',
            'name' => 'Aqua Galon Refill + Tabung',
            'price' => 67000,
            'unit' => 'paket',
            'length_cm' => 26.5,
            'width_cm' => 26.5,
            'height_cm' => 49,
            'weight_grams' => 19700,
        ],
        [
            'slug' => 'vit-galon-refill-tabung',
            'category' => 'air-galon',
            'name' => 'Vit Galon Refill + Tabung',
            'price' => 61500,
            'unit' => 'paket',
            'length_cm' => 26.5,
            'width_cm' => 26.5,
            'height_cm' => 49,
            'weight_grams' => 19700,
        ],
        [
            'slug' => 'aqua-gelas-220ml-48',
            'category' => 'air-mineral',
            'name' => 'Aqua Gelas (220 ml x 48)',
            'price' => 38000,
            'unit' => 'dus',
            'length_cm' => 38,
            'width_cm' => 28,
            'height_cm' => 22,
            'weight_grams' => 11500,
        ],
        [
            'slug' => 'aqua-botol-330ml-24',
            'category' => 'air-mineral',
            'name' => 'Aqua Botol 330ml (x 24)',
            'price' => 43000,
            'unit' => 'dus',
            'length_cm' => 36,
            'width_cm' => 24,
            'height_cm' => 18,
            'weight_grams' => 8500,
        ],
        [
            'slug' => 'aqua-dus-600ml-24',
            'category' => 'air-mineral',
            'name' => 'Aqua Botol 600ml (x 24)',
            'price' => 52000,
            'unit' => 'dus',
            'length_cm' => 38,
            'width_cm' => 25,
            'height_cm' => 24,
            'weight_grams' => 15000,
        ],
        [
            'slug' => 'aqua-botol-15l-12',
            'category' => 'air-mineral',
            'name' => 'Aqua Botol 1.5L (x 12)',
            'price' => 58000,
            'unit' => 'dus',
            'length_cm' => 36,
            'width_cm' => 27,
            'height_cm' => 33,
            'weight_grams' => 18800,
        ],
        [
            'slug' => 'vit-gelas-200ml-48',
            'category' => 'air-mineral',
            'name' => 'Vit Gelas (200 ml x 48)',
            'price' => 28000,
            'unit' => 'dus',
            'length_cm' => 38,
            'width_cm' => 28,
            'height_cm' => 21,
            'weight_grams' => 10500,
        ],
        [
            'slug' => 'vit-botol-330ml-24',
            'category' => 'air-mineral',
            'name' => 'Vit Botol 330ml (x 24)',
            'price' => 36000,
            'unit' => 'dus',
            'length_cm' => 36,
            'width_cm' => 24,
            'height_cm' => 18,
            'weight_grams' => 8500,
        ],
        [
            'slug' => 'vit-botol-550ml-24',
            'category' => 'air-mineral',
            'name' => 'Vit Botol 550ml (x 24)',
            'price' => 38000,
            'unit' => 'dus',
            'length_cm' => 38,
            'width_cm' => 25,
            'height_cm' => 22,
            'weight_grams' => 14000,
        ],
        [
            'slug' => 'vit-botol-15l-12',
            'category' => 'air-mineral',
            'name' => 'Vit Botol 1.5L (x 12)',
            'price' => 39000,
            'unit' => 'dus',
            'length_cm' => 36,
            'width_cm' => 27,
            'height_cm' => 33,
            'weight_grams' => 18800,
        ],
        [
            'slug' => 'lpg-pertamina-3kg-refill',
            'category' => 'lpg',
            'name' => 'LPG 3Kg isi',
            'price' => 20000,
            'unit' => 'tabung',
            'length_cm' => 26,
            'width_cm' => 26,
            'height_cm' => 30,
            'weight_grams' => 8000,
        ],
        [
            'slug' => 'bright-gas-12kg-isi',
            'category' => 'lpg',
            'name' => 'BRIGHT GAS 12Kg isi',
            'price' => 230000,
            'unit' => 'tabung',
            'length_cm' => 28,
            'width_cm' => 28,
            'height_cm' => 58,
            'weight_grams' => 27100,
        ],
    ];

    public function up(): void
    {
        DB::table('product_units')->insertOrIgnore([
            'name' => 'paket',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if (! DB::table('products')->exists()) {
            return;
        }

        $categoryNames = [
            'air-galon' => 'Air Galon',
            'air-mineral' => 'Air Mineral',
            'lpg' => 'LPG',
        ];
        foreach ($categoryNames as $slug => $name) {
            DB::table('categories')->insertOrIgnore([
                'name' => $name,
                'slug' => $slug,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        $categoryIds = DB::table('categories')
            ->whereIn('slug', array_keys($categoryNames))
            ->pluck('id', 'slug');

        foreach (self::CATALOG as $item) {
            $values = [
                'category_id' => $categoryIds[$item['category']],
                'name' => $item['name'],
                'price' => $item['price'],
                'unit' => $item['unit'],
                'length_cm' => $item['length_cm'],
                'width_cm' => $item['width_cm'],
                'height_cm' => $item['height_cm'],
                'weight_grams' => $item['weight_grams'],
                'is_active' => true,
                'updated_at' => now(),
            ];
            $existingProduct = DB::table('products')->where('slug', $item['slug'])->first();

            if ($existingProduct) {
                DB::table('products')->where('id', $existingProduct->id)->update($values);

                continue;
            }

            DB::table('products')->insert([
                ...$values,
                'slug' => $item['slug'],
                'stock' => 0,
                'image_path' => null,
                'created_at' => now(),
            ]);
        }

        DB::table('products')
            ->whereIn('slug', ['galon-cleo-19-liter', 'lpg-pertamina-12kg-biru'])
            ->update(['is_active' => false, 'updated_at' => now()]);
    }

    public function down(): void {}
};
