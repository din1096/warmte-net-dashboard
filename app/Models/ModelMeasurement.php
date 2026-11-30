<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ModelMeasurement extends Model
{
    protected $guarded = [];

    protected $casts = [
        'time' => 'datetime',
    ];

    public function modelObject()
    {
        return $this->belongsTo(ModelObject::class);
    }

    public function importFile()
    {
        return $this->belongsTo(ImportFile::class);
    }
}
