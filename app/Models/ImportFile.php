<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ImportFile extends Model
{
    protected $guarded = [];

    protected $casts = [
        'imported_at' => 'datetime',
    ];

    public function measurements()
    {
        return $this->hasMany(ModelMeasurement::class);
    }

    /** Voortgang voor de upload-pagina. */
    public function progress(): array
    {
        return [
            'id' => $this->id,
            'filename' => $this->filename,
            'status' => $this->status,
            'size' => (int) $this->size,
            'bytes_received' => (int) $this->bytes_received,
            'bytes_processed' => (int) $this->bytes_processed,
            'rows_read' => (int) $this->rows_read,
            'rows_imported' => (int) $this->rows_imported,
            'error' => $this->error,
        ];
    }
}
