<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\Auditable;

class Beneficiaire extends Model
{
    use Auditable;

    protected $table = 'beneficiaires';

    protected $fillable = [
        'dossier_client_id',
        'nom',
        'telephone',
        'sexe',
        'cni_path',
        'lots_texte',
        'superficie_attribuee',
        'superficie_theorique',
        'notes',
        'client_id',
        'implantation_prevue',
        'deja_implante',
        'dossier_technique',
        'morcellement',
        'etape_actuelle',
    ];

    protected $casts = [
        'superficie_attribuee' => 'float',
        'superficie_theorique' => 'float',
        'implantation_prevue'  => 'date',
        'deja_implante'        => 'date',
        'dossier_technique'    => 'date',
        'morcellement'         => 'date',
    ];

    // ════════════════════════════════════════════════════════════
    // RELATIONS
    // ════════════════════════════════════════════════════════════
    public function dossier()
    {
        return $this->belongsTo(DossierClient::class, 'dossier_client_id');
    }

    public function getSuperficieTheoriqueFormateeAttribute(): string
{
    return number_format($this->superficie_theorique ?? 0, 0, ',', ' ') . ' m²';
}

    public function client()
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function affectations()
    {
        return $this->hasMany(Affectation::class, 'beneficiaire_id');
    }

    // ✅ Relations avec les paiements
    public function paiements()
    {
        return $this->hasMany(BeneficiairePaiement::class, 'beneficiaire_id');
    }

    public function paiementsTechniques()
    {
        return $this->hasMany(PaiementTechnique::class, 'beneficiaire_id');
    }

    public function paiementsLogistiques()
    {
        return $this->hasMany(PaiementLogistique::class, 'beneficiaire_id');
    }

    // ════════════════════════════════════════════════════════════
    // HELPERS — CNI / SUPERFICIE / SEXE
    // ════════════════════════════════════════════════════════════
    public function getCniUrlAttribute(): ?string
    {
        return $this->cni_path ? asset('storage/' . $this->cni_path) : null;
    }

    public function getSuperficieFormateeAttribute(): string
    {
        return number_format($this->superficie_attribuee, 0, ',', ' ') . ' m²';
    }

    // ✅ Helper pour afficher le sexe avec icône
    public function getSexeLabelAttribute(): string
    {
        return match($this->sexe) {
            'masculin' => '👨 Masculin',
            'feminin'  => '👩 Féminin',
            default    => '—',
        };
    }

    /**
     * ✅ Nom avec civilité : "M. NOM" ou "Mme NOM"
     */
    public function getNomAvecCiviliteAttribute(): string
    {
        $civilite = match($this->sexe) {
            'masculin' => 'M.',
            'feminin'  => 'Mme',
            default    => '',          // Pas de sexe → pas de préfixe
        };

        return trim($civilite . ' ' . $this->nom);
    }

    // ════════════════════════════════════════════════════════════
    // ✅ NOUVEAUX HELPERS — PORTEUR / SUPERFICIE EFFECTIVE
    // ════════════════════════════════════════════════════════════

    /**
     * Indique si ce bénéficiaire est le porteur du dossier
     * (= le client parent du dossier).
     */
    public function getEstPorteurAttribute(): bool
    {
        return $this->client_id
            && $this->dossier
            && ((int) $this->client_id === (int) $this->dossier->client_id);
    }

    /**
     * Superficie réellement affectée via des lots (hors fallback porteur).
     *
     * - Si le bénéficiaire a des affectations → somme des superficies des lots
     * - Sinon → 0
     *
     * Utile pour les calculs de répartition / pourcentage / morcellement :
     * le porteur sans lot ne doit PAS compter ici (sinon double comptage).
     */
    public function getSuperficieAffecteeLotsAttribute(): float
    {
        return (float) $this->affectations
            ->sum(fn($a) => $a->lot?->superficie ?? 0);
    }

    /**
     * Superficie "effective" (affichage côté bénéficiaire).
     *
     * - Si des lots sont affectés → somme des lots
     * - Sinon, si c'est le porteur du dossier → superficie du dossier
     * - Sinon → 0
     *
     * Utilise la colonne stockée `superficie_attribuee` (déjà correctement
     * calculée par le contrôleur store/update) comme source de vérité pour
     * le fallback porteur.
     */
    // app/Models/Beneficiaire.php

public function getSuperficieEffectiveAttribute(): float
{
    // ✅ Force le chargement si non chargé (lazy loading explicite)
    if (!$this->relationLoaded('affectations')) {
        $this->load('affectations.lot');
    }
    if (!$this->relationLoaded('dossier')) {
        $this->load('dossier');
    }

    // Cas 1 : lots affectés → somme des lots
    if ($this->affectations->isNotEmpty()) {
        return (float) $this->affectations
            ->sum(fn($a) => $a->lot?->superficie ?? 0);
    }

    // Cas 2 : porteur du dossier sans lot → superficie du dossier
    if ($this->est_porteur) {
        return (float) ($this->dossier?->superficie_dossier ?? 0);
    }

    // Cas 3 : non-porteur sans lot → 0
    return 0.0;
}

    /**
     * Libellé formaté de la superficie effective
     */
    public function getSuperficieEffectiveFormateeAttribute(): string
    {
        return number_format($this->superficie_effective, 0, ',', ' ') . ' m²';
    }

    // ════════════════════════════════════════════════════════════
    // ✅ TOTAUX PAIEMENTS
    // ════════════════════════════════════════════════════════════

    // Total payé par ce bénéficiaire (tous types)
    public function getTotalPayeAttribute(): float
    {
        return $this->paiements()->sum('montant');
    }

    // Total payé par type
    public function getTotalPayeTechniqueAttribute(): float
    {
        return $this->paiements()->where('paiement_type', 'technique')->sum('montant');
    }

    public function getTotalPayeLogistiqueAttribute(): float
    {
        return $this->paiements()->where('paiement_type', 'logistique')->sum('montant');
    }

    // ════════════════════════════════════════════════════════════
    // ÉTAPES
    // ════════════════════════════════════════════════════════════
    public static function etapesConfig(): array
    {
        return [
            'implantation_prevue' => [
                'champ' => 'implantation_prevue',
                'label' => 'Implantation prévue',
                'icon'  => '📍',
                'color' => '#7c3aed',
                'bg'    => '#f5f3ff',
            ],
            'deja_implante' => [
                'champ' => 'deja_implante',
                'label' => 'Déjà implanté',
                'icon'  => '✅',
                'color' => '#16a34a',
                'bg'    => '#f0fdf4',
            ],
            'dossier_technique' => [
                'champ' => 'dossier_technique',
                'label' => 'Dossier technique',
                'icon'  => '📁',
                'color' => '#dc2626',
                'bg'    => '#fff1f2',
            ],
            'morcellement' => [
                'champ' => 'morcellement',
                'label' => 'Morcellement',
                'icon'  => '✂️',
                'color' => '#ca8a04',
                'bg'    => '#fefce8',
            ],
        ];
    }

    public static function etapesOrdre(): array
    {
        return [
            'implantation_prevue' => 1,
            'deja_implante'       => 2,
            'dossier_technique'   => 3,
            'morcellement'        => 4,
        ];
    }
}