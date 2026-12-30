<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    public const GALLON_MINIMUM_ORDER = 50;

    public const CASE_MINIMUM_ORDER = 50;

    public const GALLON_WHOLESALE_THRESHOLD = 100;

    public const GALLON_WHOLESALE_DISCOUNT_PERCENT = 10;

    protected $fillable = [
        'category_id',
        'name',
        'description',
        'slug',
        'price',
        'stock',
        'min_order',
        'unit',
        'poin_muatan',
        'length_cm',
        'width_cm',
        'height_cm',
        'weight_grams',
        'image_path',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'stock' => 'integer',
            'min_order' => 'integer',
            'poin_muatan' => 'decimal:2',
            'is_active' => 'boolean',
            'length_cm' => 'decimal:2',
            'width_cm' => 'decimal:2',
            'height_cm' => 'decimal:2',
            'weight_grams' => 'decimal:2',
        ];
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function orderItems()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function stockReceiptItems()
    {
        return $this->hasMany(StockReceiptItem::class);
    }

    public function stockMovements()
    {
        return $this->hasMany(StockMovement::class);
    }

    public function usesGallonPricing(): bool
    {
        return $this->category?->slug === 'air-galon';
    }

    public function minimumOrderQuantity(): int
    {
        if ($this->usesGallonPricing()) {
            return max($this->min_order, self::GALLON_MINIMUM_ORDER);
        }

        return $this->unit === 'dus'
            ? max($this->min_order, self::CASE_MINIMUM_ORDER)
            : $this->min_order;
    }

    public function wholesaleUnitPrice(): int
    {
        return intdiv($this->price * (100 - self::GALLON_WHOLESALE_DISCOUNT_PERCENT), 100);
    }

    public function unitPriceForQuantity(int $quantity): int
    {
        return $this->usesGallonPricing() && $quantity >= self::GALLON_WHOLESALE_THRESHOLD
            ? $this->wholesaleUnitPrice()
            : $this->price;
    }

    public function pricingTierForQuantity(int $quantity): string
    {
        if (! $this->usesGallonPricing()) {
            return 'standard';
        }

        return $quantity >= self::GALLON_WHOLESALE_THRESHOLD ? 'wholesale' : 'retail';
    }

    public function maximumCartQuantity(): ?int
    {
        return null;
    }
}
