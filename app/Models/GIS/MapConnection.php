<?php

namespace App\Models\GIS;

use Illuminate\Database\Eloquent\Model;

class MapConnection extends Model
{
    protected $table = 'map_connections';

    protected $fillable = [
        'from_type',
        'from_id',
        'to_type',
        'to_id',
        'waypoints',
        'branch_id',
        'updated_by',
    ];

    protected $casts = [
        'waypoints' => 'array',
    ];
}
