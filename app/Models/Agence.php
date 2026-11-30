<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Agence extends Model
{
    use HasFactory;

    protected $fillable = ['nom', 'code', 'ville', 'telephone', 'actif'];

    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function scopeActif($query)
    {
        return $query->where('actif', true);
    }
    public function dossiers()
{
    return $this->hasMany(DossierClient::class, 'agence_id');
}
}