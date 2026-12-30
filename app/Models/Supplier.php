<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Supplier extends Model
{
    protected $fillable = [
        'name',
        'contact_name',
        'phone',
        'email',
        'address',
        'notes',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function stockReceipts()
    {
        return $this->hasMany(StockReceipt::class);
    }

    public function stockMovements()
    {
        return $this->hasMany(StockMovement::class);
    }
}
