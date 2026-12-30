<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Delivery extends Model
{
    protected $fillable = [
        'order_id',
        'shipment_number',
        'courier_id',
        'status',
        'delivered_at',
    ];

    protected function casts(): array
    {
        return [
            'delivered_at' => 'datetime',
        ];
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function courier()
    {
        return $this->belongsTo(Courier::class);
    }

    public function routeStop()
    {
        return $this->hasOne(RouteStop::class);
    }

    public function items()
    {
        return $this->hasMany(DeliveryItem::class);
    }

    public function loadSummaryLabel(): string
    {
        $items = $this->items->isNotEmpty()
            ? $this->items
            : $this->order->items;

        $quantitiesByUnit = $items
            ->groupBy(function ($item): string {
                $product = $item instanceof DeliveryItem
                    ? $item->orderItem?->product
                    : $item->product;

                return $product?->unit ?: 'unit';
            })
            ->map(fn ($group): int => (int) $group->sum('quantity'));

        return $quantitiesByUnit
            ->map(fn (int $quantity, string $unit): string => number_format($quantity, 0, ',', '.').' '.ucfirst($unit))
            ->implode(' · ');
    }
}
