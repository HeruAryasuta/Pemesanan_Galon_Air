<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Route extends Model
{
    protected $fillable = [
        'courier_id',
        'service_zone_id',
        'route_date',
        'status',
        'is_cross_zone',
        'total_distance_meters',
        'total_duration_seconds',
        'route_geometry',
    ];

    protected function casts(): array
    {
        return [
            'route_date' => 'date',
            'service_zone_id' => 'integer',
            'is_cross_zone' => 'boolean',
            'total_distance_meters' => 'integer',
            'total_duration_seconds' => 'integer',
            'route_geometry' => 'array',
        ];
    }

    public function courier()
    {
        return $this->belongsTo(Courier::class);
    }

    public function serviceZone()
    {
        return $this->belongsTo(ServiceZone::class);
    }

    public function stops()
    {
        return $this->hasMany(RouteStop::class)->orderBy('visit_order');
    }
}
