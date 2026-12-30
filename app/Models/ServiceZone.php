<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServiceZone extends Model
{
    protected $fillable = [
        'code',
        'name',
        'area_description',
        'region_label',
        'area_aliases',
        'slot_count',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'slot_count' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function couriers()
    {
        return $this->hasMany(Courier::class);
    }

    public function addresses()
    {
        return $this->hasMany(Address::class);
    }

    public function orders()
    {
        return $this->hasMany(Order::class, 'order_service_zone_id');
    }
}
