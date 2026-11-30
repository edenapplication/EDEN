<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use App\Traits\Auditable;

class User extends Authenticatable
{
    use Auditable;
    use HasFactory, Notifiable;

    protected $fillable = [
        'name', 'email', 'password', 'role', 'actif', 'reference',
        'agence_id', 'acces_toutes_agences',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at'    => 'datetime',
            'password'             => 'hashed',
            'actif'                => 'boolean',
            'acces_toutes_agences' => 'boolean',
        ];
    }

    // ═══════════════════════════════════════════════════════════════
    // ✅ RELATIONS
    // ═══════════════════════════════════════════════════════════════
    public function agence()
    {
        return $this->belongsTo(Agence::class);
    }

    // ═══════════════════════════════════════════════════════════════
    // ✅ MÉTHODES DE RÔLE
    // ═══════════════════════════════════════════════════════════════
    public function isAdmin()      { return $this->role === 'admin'; }
    public function isRH()         { return $this->role === 'rh'; }
    public function isCommercial() { return $this->role === 'commercial'; }
    public function isGeometre()   { return $this->role === 'geometre'; }
    public function isComptable()  { return $this->role === 'comptable'; }

    // ═══════════════════════════════════════════════════════════════
    // ✅ ACCÈS AUX MODULES
    // ═══════════════════════════════════════════════════════════════
    public function canAccess(string $module): bool
    {
        return match($this->role) {
            'admin'      => true,
            'rh'         => in_array($module, ['rh']),
            'commercial' => in_array($module, ['commercial', 'suivi', 'visites']),
            'geometre'   => in_array($module, ['affectation-rapide', 'affectations', 'suivi', 'visites']),
            'comptable'  => in_array($module, ['comptable', 'paiement-technique', 'rapport-technique']),
            default      => false,
        };
    }

    // ═══════════════════════════════════════════════════════════════
    // ✅ LABEL DU RÔLE
    // ═══════════════════════════════════════════════════════════════
    public function getRoleLabel(): string
    {
        return match($this->role) {
            'admin'      => '👑 Administrateur',
            'rh'         => '👥 RH',
            'commercial' => '💼 Commercial',
            'geometre'   => '📐 Géomètre',
            'comptable'  => '💰 Comptable',
            default      => 'Utilisateur',
        };
    }

    // ═══════════════════════════════════════════════════════════════
    // ✅ COULEUR DU RÔLE
    // ═══════════════════════════════════════════════════════════════
    public function getRoleColor(): string
    {
        return match($this->role) {
            'admin'      => '#7c3aed',
            'rh'         => '#0891b2',
            'commercial' => '#16a34a',
            'geometre'   => '#ea580c',
            'comptable'  => '#dc2626',
            default      => '#64748b',
        };
    }

    // ═══════════════════════════════════════════════════════════════
    // ✅ ACCÈS GLOBAL (Direction Générale / admin)
    // ═══════════════════════════════════════════════════════════════
    public function aAccesGlobal(): bool
    {
        return $this->isAdmin()
            || $this->acces_toutes_agences
            || is_null($this->agence_id);
    }

    // ═══════════════════════════════════════════════════════════════
    // ✅ SCOPE : filtre par agence selon l'utilisateur connecté
    // ═══════════════════════════════════════════════════════════════
    public function scopeVisiblePour($query, User $user)
    {
        if ($user->aAccesGlobal()) {
            return $query;
        }
        return $query->where('agence_id', $user->agence_id);
    }
}