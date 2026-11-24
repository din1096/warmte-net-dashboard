<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ModelObject extends Model
{
    protected $guarded = [];

    protected $casts = [
        'properties' => 'array',
        'x' => 'float',
        'y' => 'float',
        'lat' => 'float',
        'lng' => 'float',
    ];

    public function measurements()
    {
        return $this->hasMany(ModelMeasurement::class);
    }
}
