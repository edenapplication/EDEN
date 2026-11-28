<?php
// app/Models/DjangoSync.php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DjangoSync extends Model
{
    protected $table = 'django_syncs';

    protected $fillable = [
        'imported_at',
        'file_name',
        'total_rows',
        'clients_created',
        'clients_updated',
        'dossiers_created',
        'dossiers_skipped',
        'errors_count',
        'created_by',
        'raw_data',
    ];

    protected $casts = [
        'imported_at' => 'datetime',
        'raw_data'    => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}