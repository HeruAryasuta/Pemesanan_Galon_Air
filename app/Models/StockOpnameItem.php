<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockOpnameItem extends Model
{
    protected $fillable = [
        'product_id',
        'system_stock',
        'counted_stock',
        'stock_difference',
    ];

    protected function casts(): array
    {
        return [
            'system_stock' => 'integer',
            'counted_stock' => 'integer',
            'stock_difference' => 'integer',
        ];
    }

    public function opname()
    {
        return $this->belongsTo(StockOpname::class, 'stock_opname_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
