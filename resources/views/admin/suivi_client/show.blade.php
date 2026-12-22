@extends('admin.layout')
@section('content')

<style>
.section-card { background:white; border-radius:12px; box-shadow:0 2px 10px rgba(0,0,0,0.06); padding:20px; margin-bottom:16px; }
.section-card h5 { font-weight:700; color:#1e3a5f; border-bottom:2px solid #e2e8f0; padding-bottom:8px; margin-bottom:14px; }
.info-row { display:flex; justify-content:space-between; padding:5px 0; border-bottom:1px solid #f8fafc; font-size:13px; }
.info-row span:first-child { color:#64748b; }
.info-row span:last-child  { font-weight:600; color:#1e3a5f; }
.pay-row { display:flex; justify-content:space-between; font-size:12px; padding:4px 0; border-bottom:1px solid #f8fafc; }
.pay-amt { font-weight:700; }
.dossier-tab { 
    cursor:pointer; padding:10px 18px; border-radius:8px; 
    font-size:13px; font-weight:700; background:#f1f5f9; color:#64748b;
    transition:all 0.2s; border:2px solid transparent;
}
.dossier-tab:hover { background:#e2e8f0; }
.dossier-tab.active { background:#0d6efd; color:white; border-color:#0d6efd; }
.modal-overlay { display:none; position:fixed; inset:0; background:rgba(0,0,0,0.4); z-index:9998; }
.modal-box { display:none; position:fixed; top:50%; left:50%; transform:translate(-50%,-50%); background:white; padding:20px; border-radius:12px; box-shadow:0 10px 30px rgba(0,0,0,0.2); z-index:9999; width:400px; max-height:90vh; overflow-y:auto; }

/* ✅ GRILLE 4 COLONNES POUR LES BLOCS DE PAIEMENT */
.paiement-blocs { display:grid; grid-template-columns:repeat(4, 1fr); gap:12px; margin-top:16px; }
.paiement-bloc {
    border-radius:12px; padding:14px;
    border:1px solid #e2e8f0;
    display:flex; flex-direction:column;
}
.paiement-bloc.bloc-dossier     { background:#eff6ff; border-left:4px solid #0d6efd; }
.paiement-bloc.bloc-technique   { background:#fff7ed; border-left:4px solid #ea580c; }
.paiement-bloc.bloc-logistique  { background:#eef2ff; border-left:4px solid #6366f1; }
.paiement-bloc.bloc-morcel      { background:#fefce8; border-left:4px solid #ca8a04; }

.paiement-bloc h6 { font-weight:700; font-size:12px; margin-bottom:10px; display:flex; align-items:center; justify-content:space-between; }
.pay-total-row { display:flex; justify-content:space-between; font-size:11px; padding:3px 0; }
.pay-historique { margin-top:10px; max-height:150px; overflow-y:auto; }

.badge-new {
    background: #10b981; color: #fff;
    padding: 4px 12px; border-radius: 50px;
    font-size: 11px; font-weight: 700;
    text-transform: uppercase;
    animation: pulse-new 2s ease-in-out infinite;
    display: inline-block; margin-left: 10px;
}
.badge-old {
    background: #e2e8f0; color: #64748b;
    padding: 4px 12px; border-radius: 50px;
    font-size: 11px; font-weight: 600;
    display: inline-block; margin-left: 10px;
}
@keyframes pulse-new {
    0%, 100% { transform: scale(1); opacity: 1; }
    50% { transform: scale(1.05); opacity: 0.8; }
}
.btn-toggle-new {
    font-size: 11px; padding: 4px 12px;
    border-radius: 6px; border: 1px solid #e2e8f0;
    background: #f8fafc; cursor: pointer;
    transition: all 0.2s; font-weight: 600;
}
.btn-toggle-new:hover { background: #f1f5f9; }
.btn-toggle-new.is-new {
    background: #10b981; color: #fff; border-color: #10b981;
}

.toast-notification {
    position: fixed; bottom: 20px; right: 20px;
    background: #1f2937; color: #fff;
    padding: 12px 20px; border-radius: 8px;
    font-size: 14px; box-shadow: 0 4px 12px rgba(0,0,0,0.3);
    z-index: 99999; max-width: 400px;
    animation: slideInToast 0.3s ease;
}
@keyframes slideInToast {
    from { transform: translateY(20px); opacity: 0; }
    to { transform: translateY(0); opacity: 1; }
}

/* ─── SÉLECTEUR DE BÉNÉFICIAIRES (numéros) ─── */
.benef-selector {
    display:flex; flex-wrap:wrap; gap:8px; margin-bottom:14px;
    padding:10px; background:#faf5ff; border:1px solid #e9d5ff; border-radius:10px;
}
.benef-num-btn {
    display:flex; align-items:center; justify-content:center;
    width:42px; height:42px; border-radius:10px;
    border:2px solid #c4b5fd; background:white;
    cursor:pointer; transition:all 0.2s;
    font-size:15px; font-weight:800; color:#7c3aed;
    position:relative;
}
.benef-num-btn:hover { background:#f5f3ff; border-color:#7c3aed; transform:translateY(-2px); }
.benef-num-btn.active {
    background:#7c3aed; color:white; border-color:#7c3aed;
    box-shadow:0 4px 12px rgba(124,58,237,0.35);
}
.benef-num-btn .tooltip {
    position:absolute; bottom:-28px; left:50%; transform:translateX(-50%);
    background:#1e3a5f; color:white; padding:3px 8px; border-radius:6px;
    font-size:10px; font-weight:600; white-space:nowrap;
    opacity:0; pointer-events:none; transition:opacity 0.2s;
    z-index:10;
}
.benef-num-btn:hover .tooltip { opacity:1; }

/* ─── LÉGENDE BÉNÉFICIAIRES ─── */
.benef-legende {
    display:flex; flex-direction:column; gap:6px;
    margin-bottom:14px; padding:10px;
    background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px;
}
.benef-legende-item {
    display:flex; align-items:center; gap:10px;
    padding:6px 10px; border-radius:8px;
    font-size:12px; background:white;
    border:1px solid #f1f5f9;
}
.benef-legende-item .num-badge {
    width:24px; height:24px; border-radius:50%;
    background:#7c3aed; color:white;
    display:flex; align-items:center; justify-content:center;
    font-size:11px; font-weight:800; flex-shrink:0;
}
.benef-legende-item .nom { font-weight:700; color:#1e3a5f; flex:1; }
.benef-legende-item .sup {
    font-weight:700; color:#16a34a; font-size:11px;
    background:#f0fdf4; padding:2px 8px; border-radius:6px;
}
.benef-legende-item .date-creation {
    font-size:10px; color:#94a3b8;
}

.benef-panel { display:none; }
.benef-panel.active { display:block; }

/* ─── HISTORIQUE VISITES SCROLLABLE ─── */
.visites-scroll {
    max-height: 220px;
    overflow-y: auto;
    padding-right: 4px;
}
.visites-scroll::-webkit-scrollbar { width: 6px; }
.visites-scroll::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 3px; }
.visites-scroll::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 3px; }
.visites-scroll::-webkit-scrollbar-thumb:hover { background: #94a3b8; }

/* ─── HISTORIQUE BÉNÉFICIAIRES SCROLLABLE ─── */
.benef-histo-scroll {
    max-height: 260px;
    overflow-y: auto;
    padding-right: 4px;
}
.benef-histo-scroll::-webkit-scrollbar { width: 6px; }
.benef-histo-scroll::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 3px; }
.benef-histo-scroll::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 3px; }
.benef-histo-scroll::-webkit-scrollbar-thumb:hover { background: #94a3b8; }

@media (max-width: 1200px) {
    .paiement-blocs { grid-template-columns:repeat(2, 1fr); }
}
@media (max-width: 768px) {
    .paiement-blocs { grid-template-columns:1fr; }
}
</style>

{{-- ═══════════════════════════════════════════════════════════
     EN-TÊTE CLIENT
     ═══════════════════════════════════════════════════════════ --}}
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <a href="{{ route('suivi-client.index') }}" class="btn btn-outline-secondary btn-sm">← Retour</a>
        <h2 class="d-inline ms-2">
            👤 {{ $client->name }}
            @if($client->is_new)
                <span class="badge-new" id="badge-detail-{{ $client->id }}">🆕 Nouveau</span>
            @else
                <span class="badge-old" id="badge-detail-{{ $client->id }}">Ancien</span>
            @endif
        </h2>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <button class="btn-toggle-new {{ $client->is_new ? 'is-new' : '' }}"
                onclick="toggleNew({{ $client->id }})"
                id="btn-new-detail-{{ $client->id }}">
            @if($client->is_new) ✅ Nouveau @else 🔄 Marquer nouveau @endif
        </button>
        @if($dossier)
            <a href="{{ route('suivi-client.create') }}?client_id={{ $client->id }}"
               class="btn btn-primary btn-sm">📂 Nouveau dossier</a>
        @endif
        <a href="{{ route('suivi-client.edit', $client->id) }}" class="btn btn-warning btn-sm">✏️ Modifier</a>
    </div>
</div>

{{-- ═══════════════════════════════════════════════════════════
     ONGLETS DES DOSSIERS
     ═══════════════════════════════════════════════════════════ --}}
@if($client->dossiers->count() > 1)
<div style="background:white;border-radius:12px;padding:10px;margin-bottom:16px;box-shadow:0 2px 8px rgba(0,0,0,0.06);">
    <div style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;margin-bottom:8px;">
        📂 Sélectionnez un dossier ({{ $client->dossiers->count() }})
    </div>
    <div class="d-flex gap-2 flex-wrap">
        @foreach($client->dossiers as $i => $d)
            <div class="dossier-tab {{ $i === 0 ? 'active' : '' }}"
                 onclick="showDossier('dossier-{{ $d->id }}', this, event)">
                📂 {{ $d->nom_dossier }}
                @if($d->grandSite)
                    <span style="font-weight:400;font-size:10px;">({{ $d->grandSite->nom }})</span>
                @endif
            </div>
        @endforeach
    </div>
</div>
@endif

<div class="row g-3">

    {{-- ═══════════════════════════════════════════════════════════
         COLONNE GAUCHE : INFOS CLIENT + VISITES + HISTORIQUE
         ═══════════════════════════════════════════════════════════ --}}
    <div class="col-md-4">
        
        {{-- INFOS CLIENT --}}
        <div class="section-card">
            <h5>📋 Informations client</h5>
            <div class="info-row"><span>Téléphone</span><span>{{ $client->phone ?? '-' }}</span></div>
            <div class="info-row"><span>Lots attribués</span><span>{{ $client->lots->count() }}</span></div>
            <div class="info-row"><span>Dossiers</span><span>{{ $client->dossiers->count() }}</span></div>
            <div class="info-row">
                <span>Statut</span>
                <span>
                    @if($client->is_new)
                        <span style="color:#10b981;font-weight:700;">🆕 Nouveau client</span>
                    @else
                        <span style="color:#64748b;">Client existant</span>
                    @endif
                </span>
            </div>
            <div class="info-row"><span>Date création</span><span>{{ $client->created_at?->format('d/m/Y H:i') ?? '-' }}</span></div>
        </div>

        {{-- VISITES --}}
<div style="background:white;border-radius:12px;padding:16px;margin-top:14px;
            border-left:4px solid #0d6efd;">
    <div style="display:flex;justify-content:space-between;align-items:center;
                margin-bottom:10px;">
        <div style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;">
            🚶 Historique des visites ({{ $client->visites->count() }})
        </div>
        <a href="{{ route('visites.index', ['nom' => $client->name]) }}"
           style="font-size:10px;color:#0d6efd;font-weight:600;text-decoration:none;">
            Voir tout →
        </a>
    </div>

    @php
        $typeColors = ['client'=>'#1d4ed8','proprietaire'=>'#15803d','autre'=>'#475569'];
        $typeLabels = ['client'=>'Client','proprietaire'=>'Propriétaire','autre'=>'Autre'];
    @endphp

    @if($client->visites->count() > 0)
        <div class="visites-scroll">
            @foreach($client->visites->sortByDesc('date_visite') as $visite)
                @php
                    $estPaiement = $visite->paiement_lie;
                    $color = $estPaiement
                        ? '#7c3aed'
                        : ($typeColors[$visite->type_personne] ?? '#475569');
                @endphp

                <div style="border-left:3px solid {{ $color }};
                            padding:10px 12px;margin-bottom:8px;
                            background:{{ $estPaiement ? '#faf5ff' : '#f8fafc' }};
                            border-radius:6px;font-size:11px;">

                    {{-- En-tête : Nom + badges --}}
                    <div style="display:flex;justify-content:space-between;align-items:center;
                                flex-wrap:wrap;gap:6px;">
                        <strong style="color:#1e3a5f;font-size:12px;">
                            {{ $visite->visiteur?->nom ?? $visite->nom ?? 'Inconnu' }}
                        </strong>

                        <div style="display:flex;gap:4px;">
                            {{-- Badge type personne --}}
                            <span style="background:{{ $color }}22;color:{{ $color }};
                                         font-size:9px;padding:2px 6px;border-radius:4px;
                                         font-weight:600;">
                                {{ $typeLabels[$visite->type_personne] ?? $visite->type_personne }}
                            </span>

                            {{-- Badge paiement si applicable --}}
                            @if($estPaiement)
                                <span style="background:#7c3aed;color:white;
                                             font-size:9px;padding:2px 6px;border-radius:4px;
                                             font-weight:700;">
                                    💳 Paiement
                                </span>
                            @endif
                        </div>
                    </div>

                    {{-- Date + heure --}}
                    <div style="color:#64748b;margin-top:4px;font-size:10.5px;">
                        📅 {{ \Carbon\Carbon::parse($visite->date_visite)->format('d/m/Y') }}
                        @if($visite->heure_arrivee)
                            · 🕐 {{ substr($visite->heure_arrivee, 0, 5) }}
                        @endif
                        @if($visite->heure_depart)
                            → {{ substr($visite->heure_depart, 0, 5) }}
                        @endif
                    </div>

                    {{-- Note / motif : affichage naturel avec sauts de ligne --}}
                    @if($visite->note)
                        <div style="color:#334155;margin-top:6px;font-size:11.5px;
                                    line-height:1.6;padding:8px 10px;
                                    background:{{ $estPaiement ? '#ffffff' : '#ffffff' }};
                                    border-radius:5px;
                                    border-left:2px solid {{ $color }}33;">
                            {!! nl2br(e($visite->note)) !!}
                        </div>
                    @endif

                    {{-- Lien vers le bon si paiement --}}
                    @if($estPaiement && $visite->bon_id && $visite->bon)
                        <div style="margin-top:6px;">
                            <a href="{{ route('bons.show', $visite->bon_id) }}"
                               style="font-size:10px;color:#7c3aed;font-weight:700;
                                      text-decoration:none;display:inline-flex;
                                      align-items:center;gap:4px;
                                      padding:3px 8px;background:#f3e8ff;
                                      border-radius:5px;">
                                🧾 Voir le bon {{ $visite->bon->numero_bon }}
                            </a>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @else
        <div style="text-align:center;color:#94a3b8;font-size:11px;padding:12px;">
            Aucune visite enregistrée
        </div>
    @endif
</div>

        {{-- HISTORIQUE GÉNÉRAL DES BÉNÉFICIAIRES --}}
        @php
            $benefHistoGlobal = collect();
            if ($dossier) {
                $benefIds = $dossier->beneficiaires->pluck('id')->toArray();
                $benefHistoGlobal = $dossier->historiques
                    ->whereIn('beneficiaire_id', $benefIds)
                    ->sortByDesc('created_at');
            }
        @endphp

        <div style="background:white;border-radius:12px;padding:16px;margin-top:14px;
                    border-left:4px solid #7c3aed;">
            <div style="display:flex;justify-content:space-between;align-items:center;
                        margin-bottom:10px;">
                <div style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;">
                    📜 Historique Général des Affectations ({{ $benefHistoGlobal->count() }})
                </div>
            </div>

            @if($benefHistoGlobal->count() > 0)
                <div class="benef-histo-scroll">
                    @foreach($benefHistoGlobal as $h)
                        @php
                            $iconeH = match($h->type_action) {
                                'ajout_beneficiaire'         => '➕',
                                'modification_beneficiaire'  => '✏️',
                                'suppression_beneficiaire'   => '🗑️',
                                'affectation_lot'            => '📦',
                                'modification_affectation'   => '✏️',
                                'annulation_affectation'     => '↩️',
                                'etape_beneficiaire'         => '📊',
                                default                      => '📌',
                            };
                            $couleurH = match($h->type_action) {
                                'ajout_beneficiaire'         => '#16a34a',
                                'modification_beneficiaire'  => '#f59e0b',
                                'suppression_beneficiaire'   => '#dc2626',
                                'affectation_lot'            => '#0d6efd',
                                'modification_affectation'   => '#f59e0b',
                                'annulation_affectation'     => '#7c3aed',
                                'etape_beneficiaire'         => '#0891b2',
                                default                      => '#64748b',
                            };
                        @endphp
                        <div style="border-left:3px solid {{ $couleurH }};
                                    padding:8px 10px;margin-bottom:6px;
                                    background:#f8fafc;border-radius:6px;font-size:11px;">
                            <div style="color:#1e3a5f;font-weight:600;line-height:1.4;">
                                {{ $iconeH }} {!! $h->resume !!}
                            </div>
                            <div style="color:#94a3b8;font-size:9px;margin-top:3px;">
                                📅 {{ $h->created_at->format('d/m/Y H:i') }}
                                @if($h->user)
                                    · 👤 {{ $h->user->name }}
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div style="text-align:center;color:#94a3b8;font-size:11px;padding:12px;">
                    Aucun historique de bénéficiaire
                </div>
            @endif
        </div>

    </div>

    {{-- ═══════════════════════════════════════════════════════════
         COLONNE DROITE : DOSSIERS
         ═══════════════════════════════════════════════════════════ --}}
    <div class="col-md-8">
        @if($dossier)
            @foreach($client->dossiers as $i => $dossier)
            <div id="dossier-{{ $dossier->id }}" 
                 class="dossier-panel" 
                 style="{{ $i > 0 ? 'display:none;' : '' }}">

                <div class="section-card">
                    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                        <h5 class="mb-0">📂 {{ $dossier->nom_dossier }}</h5>
                        <div class="d-flex gap-1 flex-wrap">
                            <a href="{{ route('bons.index', $dossier->id) }}"
                               class="btn btn-outline-primary btn-sm" style="font-size:11px;">
                                🧾 {{ $dossier->bons->count() }} bon(s)
                            </a>
                            <button onclick="envoyerWhatsAppDossier({{ $dossier->id }})"
                                    class="btn btn-success btn-sm" style="font-size:11px;">
                                💬 WhatsApp
                            </button>
                            <button onclick="ouvrirHistoriqueAffectations({{ $dossier->id }})"
                                    class="btn btn-info btn-sm" style="font-size:11px;color:white;">
                                📜 Hist. affectations
                            </button>
                            <a href="#" 
                               class="btn btn-primary btn-sm" style="font-size:11px;"
                               onclick="demanderReferenceCreate({{ $dossier->id }})">
                                + Nouveau paiement
                            </a>
                            <form action="{{ route('suivi-client.dossiers.destroy', $dossier->id) }}"
                                  method="POST"
                                  onsubmit="return confirm('Supprimer ce dossier ?')"
                                  style="display:inline;">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-danger btn-sm">🗑 Supprimer</button>
                            </form>
                        </div>
                    </div>

                    <div class="info-row"><span>🔗 Facilitateur</span>
                        <span>{{ $dossier->facilitateur?->nom ?? '-' }}</span>
                    </div>
                    <div class="info-row"><span>🏢 Agence</span>
    <span>{{ $dossier->agence->nom ?? '—' }}</span>
</div>
                    <div class="info-row">
                        <span>📎 CNI</span>
                        <span>
                            @php $cnis = $dossier->cni_images ?? []; @endphp
                            @if(count($cnis) > 0)
                                <div style="display:flex; gap:4px; flex-wrap:wrap; align-items:center;">
                                    @foreach($cnis as $img)
                                        <a href="{{ asset('storage/' . $img) }}" target="_blank" 
                                           style="display:inline-block; width:30px; height:30px; border-radius:4px; overflow:hidden; border:1px solid #e2e8f0;">
                                            <img src="{{ asset('storage/' . $img) }}" 
                                                 alt="CNI" 
                                                 style="width:100%; height:100%; object-fit:cover;">
                                        </a>
                                    @endforeach
                                    <span style="font-size:11px; color:#64748b; margin-left:4px;">
                                        ({{ count($cnis) }})
                                    </span>
                                </div>
                            @else
                                <span style="color:#94a3b8;">Aucune</span>
                            @endif
                        </span>
                    </div>
                    <div class="info-row"><span>🧑‍💼 Commercial</span>
                        <span>{{ $dossier->commercial?->name ?? '-' }}</span>
                    </div>
                    <div class="info-row"><span>🤝 Agent commercial</span>
                        <span>{{ $dossier->agentCommercial?->nom ?? '-' }}</span>
                    </div>
                    <div class="info-row"><span>🚗 Chauffeur</span>
                        <span>{{ $dossier->conducteur?->nom ?? '-' }}</span>
                    </div>
                    <div class="info-row"><span>🏢 Grand Site souhaité</span>
                        <span>{{ $dossier->grandSite?->nom ?? '-' }}</span>
                    </div>
                    <div class="info-row"><span>📐 Superficie voulue</span>
                        <span>{{ $dossier->superficie_voulue ? number_format($dossier->superficie_voulue, 0, ',', ' ') . ' m²' : '-' }}</span>
                    </div>

                    @php
                        // ✅ PAIEMENTS — 4 types
                        $totalDossier   = $dossier->paiements->sum('montant');
                        $totalTechnique = $dossier->paiementsTechniques->sum('montant');
                        $totalMorcel    = $dossier->paiementsMorcellements->sum('montant');
                        $totalLogistique = $dossier->paiementsLogistiques?->sum('montant') ?? 0;

                        // ✅ PRIX DE RÉFÉRENCE — 4 types
                        $prixRef        = $dossier->prix_superficie    ?? 0;
                        $prixTech       = $dossier->prix_technique     ?? 0;
                        $prixLogistique = $dossier->prix_logistique    ?? 0;
                        $prixMorcel     = $dossier->prix_morcellement  ?? 0;

                        // ✅ RESTES
                        $resteDossier   = max(0, $prixRef - $totalDossier);
                        $resteTech      = max(0, $prixTech - $totalTechnique);
                        $resteLogistique = max(0, $prixLogistique - $totalLogistique);
                        $resteMorcel    = max(0, $prixMorcel - $totalMorcel);
                    @endphp

                    {{-- Prix configurables --}}
                    <div style="background:#f8fafc;border-radius:10px;padding:14px;margin-top:14px;margin-bottom:14px;border:1px solid #e2e8f0;">
                        <div style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;margin-bottom:10px;">
                            💰 Prix de référence du dossier
                        </div>
                        <div class="row g-2">
                            <div class="col-md-3">
                                <label style="font-size:11px;color:#0d6efd;">📁 Prix superficie (FCFA)</label>
                                <div style="display:flex;gap:6px;">
                                    <input type="number" id="prix-superficie-{{ $dossier->id }}"
                                           class="form-control form-control-sm" value="{{ $prixRef }}">
                                    <button onclick="majPrix({{ $dossier->id }})"
                                            class="btn btn-primary btn-sm" style="font-size:11px;">✓</button>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <label style="font-size:11px;color:#ea580c;">🛠️ Prix technique (FCFA)</label>
                                <div style="display:flex;gap:6px;">
                                    <input type="number" id="prix-technique-{{ $dossier->id }}"
                                           class="form-control form-control-sm" value="{{ $prixTech }}">
                                    <button onclick="majPrix({{ $dossier->id }})"
                                            class="btn btn-warning btn-sm" style="font-size:11px;">✓</button>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <label style="font-size:11px;color:#6366f1;">🚗 Prix logistique (FCFA)</label>
                                <div style="display:flex;gap:6px;">
                                    <input type="number" id="prix-logistique-{{ $dossier->id }}"
                                           class="form-control form-control-sm" value="{{ $prixLogistique }}">
                                    <button onclick="majPrix({{ $dossier->id }})"
                                            class="btn btn-sm" style="background:#6366f1;color:white;font-size:11px;">✓</button>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <label style="font-size:11px;color:#ca8a04;">✂️ Prix morcellement (FCFA)</label>
                                <div style="display:flex;gap:6px;">
                                    <input type="number" id="prix-morcellement-{{ $dossier->id }}"
                                           class="form-control form-control-sm" value="{{ $prixMorcel }}">
                                    <button onclick="majPrix({{ $dossier->id }})"
                                            class="btn btn-sm" style="background:#ca8a04;color:white;font-size:11px;">✓</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- ✅ 4 BLOCS DE PAIEMENT : DOSSIER / TECHNIQUE / LOGISTIQUE / MORCELLEMENT --}}
                    <div class="paiement-blocs">

                        {{-- BLOC 1 : DOSSIER --}}
                        <div class="paiement-bloc bloc-dossier">
                            <h6 style="color:#0d6efd;">📁 Paiement Parcelle</h6>
                            @if($prixRef > 0)
                            <div class="pay-total-row">
                                <span style="color:#64748b;">Référence</span>
                                <span style="font-weight:600;">{{ number_format($prixRef, 0, ',', ' ') }} FCFA</span>
                            </div>
                            @endif
                            <div class="pay-total-row">
                                <span style="color:#64748b;">Payé</span>
                                <span class="pay-amt" style="color:#16a34a;">{{ number_format($totalDossier, 0, ',', ' ') }} FCFA</span>
                            </div>
                            <div class="pay-total-row">
                                <span style="color:#64748b;">Reste</span>
                                <span style="font-weight:700;color:{{ $resteDossier > 0 ? '#dc2626' : '#16a34a' }};">
                                    {{ number_format($resteDossier, 0, ',', ' ') }} FCFA
                                </span>
                            </div>
                            @if($prixRef > 0)
                            <div style="height:6px;background:#e2e8f0;border-radius:3px;margin:8px 0;">
                                @php $pct = $prixRef > 0 ? min(100, round(($totalDossier/$prixRef)*100)) : 0; @endphp
                                <div style="width:{{ $pct }}%;height:100%;background:#0d6efd;border-radius:3px;"></div>
                            </div>
                            <div style="font-size:10px;text-align:right;color:#0d6efd;font-weight:700;">{{ $pct }}%</div>
                            @endif
                            <div class="pay-historique">
                                @forelse($dossier->paiements->sortByDesc('date_paiement') as $p)
                                <div class="pay-row" style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;">
                                    <div style="flex:1;min-width:0;">
                                        <div style="font-size:11px;">{{ $p->date_paiement }}</div>
                                        @if($p->note)
                                            <div style="font-size:10px;color:#64748b;word-break:break-word;">{{ $p->note }}</div>
                                        @endif
                                    </div>
                                    <div style="display:flex;align-items:center;gap:6px;flex-shrink:0;">
                                        <span class="pay-amt" style="color:#16a34a;font-size:11px;">
                                            {{ number_format($p->montant,0,',',' ') }}
                                        </span>
                                        <form action="{{ route('paiements-dossiers.destroy', $p->id) }}" method="POST">
                                            @csrf @method('DELETE')
                                            <button type="submit" onclick="return confirm('Supprimer ?')"
                                                    style="background:none;border:none;color:#dc2626;cursor:pointer;font-size:11px;">🗑</button>
                                        </form>
                                    </div>
                                </div>
                                @empty
                                <div style="color:#94a3b8;font-size:11px;">Aucun paiement</div>
                                @endforelse
                            </div>
                        </div>

                        {{-- BLOC 2 : TECHNIQUE --}}
                        <div class="paiement-bloc bloc-technique">
                            <h6 style="color:#ea580c;">🛠️ Paiement Technique</h6>
                            @if($prixTech > 0)
                            <div class="pay-total-row">
                                <span style="color:#64748b;">Référence</span>
                                <span style="font-weight:600;">{{ number_format($prixTech, 0, ',', ' ') }} FCFA</span>
                            </div>
                            @endif
                            <div class="pay-total-row">
                                <span style="color:#64748b;">Payé</span>
                                <span class="pay-amt" style="color:#ea580c;">{{ number_format($totalTechnique, 0, ',', ' ') }} FCFA</span>
                            </div>
                            <div class="pay-total-row">
                                <span style="color:#64748b;">Reste</span>
                                <span style="font-weight:700;color:{{ $resteTech > 0 ? '#dc2626' : '#16a34a' }};">
                                    {{ number_format($resteTech, 0, ',', ' ') }} FCFA
                                </span>
                            </div>
                            @if($prixTech > 0)
                            <div style="height:6px;background:#e2e8f0;border-radius:3px;margin:8px 0;">
                                @php $pctT = $prixTech > 0 ? min(100, round(($totalTechnique/$prixTech)*100)) : 0; @endphp
                                <div style="width:{{ $pctT }}%;height:100%;background:#ea580c;border-radius:3px;"></div>
                            </div>
                            <div style="font-size:10px;text-align:right;color:#ea580c;font-weight:700;">{{ $pctT }}%</div>
                            @endif
                            <div class="pay-historique">
                                @forelse($dossier->paiementsTechniques->sortByDesc('date_paiement') as $p)
                                <div class="pay-row" style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;">
                                    <div style="flex:1;min-width:0;">
                                        <div style="font-size:11px;">{{ $p->date_paiement }}</div>
                                        @if($p->note)
                                            <div style="font-size:10px;color:#64748b;word-break:break-word;">{{ $p->note }}</div>
                                        @endif
                                    </div>
                                    <div style="display:flex;align-items:center;gap:6px;flex-shrink:0;">
                                        <span class="pay-amt" style="color:#16a34a;font-size:11px;">
                                            {{ number_format($p->montant,0,',',' ') }}
                                        </span>
                                        <form action="{{ route('paiements-techniques.destroy', $p->id) }}" method="POST">
                                            @csrf @method('DELETE')
                                            <button type="submit" onclick="return confirm('Supprimer ?')"
                                                    style="background:none;border:none;color:#dc2626;cursor:pointer;font-size:11px;">🗑</button>
                                        </form>
                                    </div>
                                </div>
                                @empty
                                <div style="color:#94a3b8;font-size:11px;">Aucun paiement</div>
                                @endforelse
                            </div>
                        </div>

                        {{-- ✅ BLOC 3 : LOGISTIQUE (NOUVEAU) --}}
                        <div class="paiement-bloc bloc-logistique">
                            <h6 style="color:#6366f1;">🚗 Paiement Logistique</h6>
                            @if($prixLogistique > 0)
                            <div class="pay-total-row">
                                <span style="color:#64748b;">Référence</span>
                                <span style="font-weight:600;">{{ number_format($prixLogistique, 0, ',', ' ') }} FCFA</span>
                            </div>
                            @endif
                            <div class="pay-total-row">
                                <span style="color:#64748b;">Payé</span>
                                <span class="pay-amt" style="color:#6366f1;">{{ number_format($totalLogistique, 0, ',', ' ') }} FCFA</span>
                            </div>
                            <div class="pay-total-row">
                                <span style="color:#64748b;">Reste</span>
                                <span style="font-weight:700;color:{{ $resteLogistique > 0 ? '#dc2626' : '#16a34a' }};">
                                    {{ number_format($resteLogistique, 0, ',', ' ') }} FCFA
                                </span>
                            </div>
                            @if($prixLogistique > 0)
                            <div style="height:6px;background:#e2e8f0;border-radius:3px;margin:8px 0;">
                                @php $pctL = $prixLogistique > 0 ? min(100, round(($totalLogistique/$prixLogistique)*100)) : 0; @endphp
                                <div style="width:{{ $pctL }}%;height:100%;background:#6366f1;border-radius:3px;"></div>
                            </div>
                            <div style="font-size:10px;text-align:right;color:#6366f1;font-weight:700;">{{ $pctL }}%</div>
                            @endif
                            <div class="pay-historique">
                                @forelse(($dossier->paiementsLogistiques ?? collect())->sortByDesc('date_paiement') as $p)
                                <div class="pay-row" style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;">
                                    <div style="flex:1;min-width:0;">
                                        <div style="font-size:11px;">{{ $p->date_paiement }}</div>
                                        @if($p->note)
                                            <div style="font-size:10px;color:#64748b;word-break:break-word;">{{ $p->note }}</div>
                                        @endif
                                    </div>
                                    <div style="display:flex;align-items:center;gap:6px;flex-shrink:0;">
                                        <span class="pay-amt" style="color:#16a34a;font-size:11px;">
                                            {{ number_format($p->montant,0,',',' ') }}
                                        </span>
            
                                    </div>
                                </div>
                                @empty
                                <div style="color:#94a3b8;font-size:11px;">Aucun paiement</div>
                                @endforelse
                            </div>
                        </div>

                        {{-- BLOC 4 : MORCELLEMENT --}}
                        <div class="paiement-bloc bloc-morcel">
                            <h6 style="color:#ca8a04;">✂️ Paiement Morcellement</h6>
                            @if($prixMorcel > 0)
                            <div class="pay-total-row">
                                <span style="color:#64748b;">Référence</span>
                                <span style="font-weight:600;">{{ number_format($prixMorcel, 0, ',', ' ') }} FCFA</span>
                            </div>
                            @endif
                            <div class="pay-total-row">
                                <span style="color:#64748b;">Payé</span>
                                <span class="pay-amt" style="color:#ca8a04;">{{ number_format($totalMorcel, 0, ',', ' ') }} FCFA</span>
                            </div>
                            <div class="pay-total-row">
                                <span style="color:#64748b;">Reste</span>
                                <span style="font-weight:700;color:{{ $resteMorcel > 0 ? '#dc2626' : '#16a34a' }};">
                                    {{ number_format($resteMorcel, 0, ',', ' ') }} FCFA
                                </span>
                            </div>
                            @if($prixMorcel > 0)
                            <div style="height:6px;background:#e2e8f0;border-radius:3px;margin:8px 0;">
                                @php $pctM = $prixMorcel > 0 ? min(100, round(($totalMorcel/$prixMorcel)*100)) : 0; @endphp
                                <div style="width:{{ $pctM }}%;height:100%;background:#ca8a04;border-radius:3px;"></div>
                            </div>
                            <div style="font-size:10px;text-align:right;color:#ca8a04;font-weight:700;">{{ $pctM }}%</div>
                            @endif
                            <div class="pay-historique">
                                @forelse($dossier->paiementsMorcellements->sortByDesc('date_paiement') as $p)
                                <div class="pay-row" style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;">
                                    <div style="flex:1;min-width:0;">
                                        <div style="font-size:11px;">{{ $p->date_paiement }}</div>
                                        @if($p->note)
                                            <div style="font-size:10px;color:#64748b;word-break:break-word;">{{ $p->note }}</div>
                                        @endif
                                    </div>
                                    <div style="display:flex;align-items:center;gap:6px;flex-shrink:0;">
                                        <span class="pay-amt" style="color:#16a34a;font-size:11px;">
                                            {{ number_format($p->montant,0,',',' ') }}
                                        </span>
                                        <form action="{{ route('paiements-morcellements.destroy', $p->id) }}" method="POST">
                                            @csrf @method('DELETE')
                                            <button type="submit" onclick="return confirm('Supprimer ?')"
                                                    style="background:none;border:none;color:#dc2626;cursor:pointer;font-size:11px;">🗑</button>
                                        </form>
                                    </div>
                                </div>
                                @empty
                                <div style="color:#94a3b8;font-size:11px;">Aucun paiement</div>
                                @endforelse
                            </div>
                        </div>
                    </div>

                    {{-- BÉNÉFICIAIRES --}}
                    @php
                        $beneficiaires = $dossier->beneficiaires->sortBy('created_at')->values();
                    @endphp

                    <div style="background:white;border-radius:12px;padding:16px;margin-top:14px;
                                border-left:4px solid #7c3aed;" id="bloc-beneficiaires-{{ $dossier->id }}">

                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
                            <div style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;">
                                👥 Bénéficiaires ({{ $beneficiaires->count() }})
                            </div>
                            <button onclick="ouvrirModalBenef({{ $dossier->id }}, null)"
                                    class="btn btn-sm"
                                    style="background:#7c3aed;color:white;font-size:11px;font-weight:600;">
                                + Ajouter un bénéficiaire
                            </button>
                        </div>

                        @php
    $benefData = [];
    foreach ($beneficiaires as $index => $b) {
        $affs = $b->affectations()
            ->with(['lot', 'bloc', 'grandSite'])
            ->where('statut', 'actif')
            ->get();

        // ✅ Utilise l'accesseur superficie_effective qui gère :
        //    - les lots affectés
        //    - le fallback "superficie du dossier" pour le porteur sans lot
        //    - 0 pour les non-porteurs sans lot
        $supTotale = $b->superficie_effective;

        $benefData[] = [
            'index' => $index + 1,
            'benef' => $b,
            'superficie_totale' => $supTotale,
            'affectations' => $affs,
        ];
    }
@endphp

                        @if(count($benefData) > 0)

                        {{-- LÉGENDE --}}
                        <div class="benef-legende">
                            @foreach($benefData as $bd)
                                <div class="benef-legende-item">
                                    <span class="num-badge">{{ $bd['index'] }}</span>
                                    <span class="nom">
    <span style="color:#7c3aed;font-weight:800;">
         {{ $bd['benef']->nom }} —
    </span>
    {{ number_format($bd['benef']->superficie_theorique ?? 0, 0, ',', ' ') }} m²
</span>
                                    <span class="date-creation">
                                        📅 {{ $bd['benef']->created_at?->format('d/m/Y') }}
                                    </span>
                                    <span class="sup">
                                        📐 {{ number_format($bd['superficie_totale'], 0, ',', ' ') }} m²
                                    </span>
                                </div>
                            @endforeach
                        </div>

                        {{-- SÉLECTEUR DE NUMÉROS --}}
                        <div class="benef-selector" id="benef-selector-{{ $dossier->id }}">
                            @foreach($benefData as $bd)
                                <div class="benef-num-btn {{ $bd['index'] === 1 ? 'active' : '' }}"
                                     onclick="showBenef({{ $dossier->id }}, {{ $bd['benef']->id }}, this)"
                                     id="benef-btn-{{ $dossier->id }}-{{ $bd['benef']->id }}">
                                    {{ $bd['index'] }}
                                    <span class="tooltip">{{ $bd['benef']->nom }}</span>
                                </div>
                            @endforeach
                        </div>

                        {{-- PANNEAUX DÉTAILLÉS --}}
                        <div id="benef-panels-{{ $dossier->id }}">
                            @foreach($benefData as $bd)
                                @php
                                    $b = $bd['benef'];
                                    $benefAffectations = $bd['affectations'];
                                    $benefEtapesConfig = \App\Models\Beneficiaire::etapesConfig();
                                    $benefEtapesOrdre  = \App\Models\Beneficiaire::etapesOrdre();
                                    $benefEtapeActuelle = $b->etape_actuelle;
                                @endphp

                                <div class="benef-panel {{ $bd['index'] === 1 ? 'active' : '' }}"
                                     id="benef-panel-{{ $dossier->id }}-{{ $b->id }}">

                                    <div style="background:white;border:1px solid #e2e8f0;border-radius:10px;
                                                padding:14px;margin-bottom:14px;"
                                         id="benef-{{ $b->id }}">

                                        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;margin-bottom:10px;">
                                            <div style="flex:1;min-width:0;">
                                                <div style="font-weight:700;font-size:14px;color:#1e3a5f;">
                                                    <span style="background:#7c3aed;color:white;width:24px;height:24px;
                                                                 border-radius:50%;display:inline-flex;align-items:center;
                                                                 justify-content:center;font-size:12px;font-weight:800;
                                                                 margin-right:6px;">
                                                        {{ $bd['index'] }}
                                                    </span>
                                                    👤 {{ $b->nom_avec_civilite }}
                                                    @if($b->telephone)
                                                        <span style="font-weight:400;color:#64748b;font-size:11px;">
                                                            · 📞 {{ $b->telephone }}
                                                        </span>
                                                    @endif
                                                    @if($b->client_id)
                                                        <span style="background:#dbeafe;color:#1d4ed8;font-size:9px;
                                                                     padding:2px 8px;border-radius:6px;font-weight:700;
                                                                     margin-left:6px;">
                                                            🔗 Client existant
                                                        </span>
                                                    @endif
                                                </div>

                                                <div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:6px;">
                                                    <span style="background:#f1f5f9;color:#64748b;font-size:10px;
                                                                 padding:3px 8px;border-radius:6px;font-weight:600;">
                                                        📅 Créé le {{ $b->created_at?->format('d/m/Y H:i') }}
                                                    </span>
                                                    @if($b->lots_texte)
                                                        <span style="background:#f5f3ff;color:#7c3aed;font-size:10px;
                                                                     padding:3px 8px;border-radius:6px;font-weight:600;">
                                                            🏷️ {{ $b->lots_texte }}
                                                        </span>
                                                    @endif
                                                    <span style="background:#f0fdf4;color:#16a34a;font-size:10px;
                                                                 padding:3px 8px;border-radius:6px;font-weight:700;">
                                                        📐 {{ number_format($bd['superficie_totale'], 0, ',', ' ') }} m²
                                                    </span>
                                                    @if($b->cni_url)
                                                        <a href="{{ $b->cni_url }}" target="_blank"
                                                           style="background:#eff6ff;color:#1d4ed8;font-size:10px;
                                                                  padding:3px 8px;border-radius:6px;font-weight:600;
                                                                  text-decoration:none;">
                                                            📎 CNI
                                                        </a>
                                                    @else
                                                        <span style="background:#f1f5f9;color:#64748b;font-size:10px;
                                                                     padding:3px 8px;border-radius:6px;font-weight:600;">
                                                            📎 Pas de CNI
                                                        </span>
                                                    @endif
                                                </div>

                                                @if($b->notes)
                                                    <div style="font-size:10px;color:#64748b;margin-top:6px;
                                                                background:#f1f5f9;padding:4px 8px;border-radius:4px;">
                                                        📝 {{ $b->notes }}
                                                    </div>
                                                @endif
                                            </div>

                                            <div style="display:flex;gap:4px;flex-shrink:0;">
                                                <button onclick='ouvrirModalBenef({{ $dossier->id }}, @json($b))'
                                                        style="background:none;border:none;color:#f59e0b;cursor:pointer;font-size:13px;"
                                                        title="Modifier">✏️</button>
                                                <button onclick="supprimerBenef({{ $b->id }}, {{ $dossier->id }})"
                                                        style="background:none;border:none;color:#dc2626;cursor:pointer;font-size:13px;"
                                                        title="Supprimer">🗑</button>
                                            </div>
                                        </div>

                                        {{-- LOTS AFFECTÉS --}}
                                        @if($benefAffectations->count() > 0)
                                        <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;
                                                    padding:10px;margin-bottom:10px;">
                                            <div style="font-size:10px;font-weight:700;color:#16a34a;
                                                        text-transform:uppercase;margin-bottom:8px;">
                                                📦 Lots affectés ({{ $benefAffectations->count() }})
                                            </div>

                                            @php
                                                $benefGroupes = $benefAffectations->groupBy(function($aff) {
                                                    return $aff->bloc_id . '-' . $aff->date_affectation?->format('Y-m-d');
                                                });
                                            @endphp

                                            <div style="display:flex;flex-wrap:wrap;gap:6px;">
                                                @foreach($benefGroupes as $grp)
                                                    @php
                                                        $premier  = $grp->first();
                                                        $nbLots   = $grp->count();
                                                        $lotsList = $grp->pluck('lot.numero')->implode(', ');
                                                        $ids      = $grp->pluck('id')->implode(',');
                                                        $dateGrp  = $premier->date_affectation?->format('Y-m-d');
                                                        $notesGrp = $premier->notes;
                                                        $lotsData = $grp->map(function($a) {
                                                            return [
                                                                'id'         => $a->id,
                                                                'lot_id'     => $a->lot_affectation_id,
                                                                'numero'     => $a->lot?->numero,
                                                                'superficie' => $a->lot?->superficie,
                                                            ];
                                                        })->values();
                                                    @endphp

                                                    <div style="background:white;border:1px solid #86efac;border-radius:6px;
                                                                padding:5px 10px;display:inline-flex;align-items:center;gap:6px;"
                                                         id="benef-groupe-{{ $premier->id }}">

                                                        <span style="font-weight:600;font-size:11px;color:#1e3a5f;">
                                                            {{ $premier->grandSite?->nom ?? '-' }}
                                                            — Bloc <strong>{{ $premier->bloc?->code ?? '-' }}</strong>
                                                            — (Lot {{ $lotsList }})
                                                        </span>

                                                        <span style="font-size:9px;color:#64748b;">
                                                            📅 {{ $premier->date_affectation?->format('d/m/Y') }}
                                                        </span>

                                                        <span style="font-size:9px;color:#94a3b8;background:#f1f5f9;
                                                                     padding:0 6px;border-radius:4px;">
                                                            {{ $nbLots }} lot(s)
                                                        </span>

                                                        <button onclick='ouvrirModalModifierGroupe(
                                                                    {{ $b->id }},
                                                                    {{ $dossier->id }},
                                                                    {{ $premier->bloc_id }},
                                                                    @json($premier->bloc?->code),
                                                                    @json($premier->grandSite?->nom),
                                                                    @json($lotsData),
                                                                    @json($dateGrp),
                                                                    @json($notesGrp)
                                                                )'
                                                                style="background:none;border:none;color:#f59e0b;
                                                                       cursor:pointer;font-size:13px;padding:0 4px;"
                                                                title="Modifier les lots de ce groupe">✏️</button>

                                                        <button onclick="annulerGroupeBenefAffectation('{{ $ids }}', this)"
                                                                style="background:none;border:none;color:#dc2626;
                                                                       cursor:pointer;font-size:11px;padding:0 4px;"
                                                                title="Annuler toutes les affectations du groupe">✕</button>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                        @endif

                                        {{-- FORMULAIRE AFFECTATION --}}
                                        <div style="background:#f8fafc;border-radius:8px;padding:10px;margin-bottom:10px;
                                                    border:1px solid #e2e8f0;">
                                            <div style="font-size:10px;font-weight:700;color:#64748b;
                                                        text-transform:uppercase;margin-bottom:8px;">
                                                ➕ Affecter des lots à ce bénéficiaire
                                            </div>

                                            <div class="row g-2 align-items-end">
                                                <div class="col-md-3">
                                                    <label style="font-size:9px;font-weight:600;color:#374151;">Grand Site</label>
                                                    <select class="form-control form-control-sm"
                                                            id="benef-aff-gs-{{ $b->id }}"
                                                            onchange="benefAffChargerSites(this.value, {{ $b->id }})">
                                                        <option value="">-- Choisir --</option>
                                                        @foreach(\App\Models\GrandSite::orderBy('nom')->get() as $gs)
                                                            <option value="{{ $gs->id }}">{{ $gs->nom }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div class="col-md-2">
                                                    <label style="font-size:9px;font-weight:600;color:#374151;">Site</label>
                                                    <select class="form-control form-control-sm"
                                                            id="benef-aff-site-{{ $b->id }}"
                                                            onchange="benefAffChargerTfs(this.value, {{ $b->id }})">
                                                        <option value="">-- Choisir --</option>
                                                    </select>
                                                </div>
                                                <div class="col-md-2">
                                                    <label style="font-size:9px;font-weight:600;color:#374151;">TF</label>
                                                    <select class="form-control form-control-sm"
                                                            id="benef-aff-tf-{{ $b->id }}"
                                                            onchange="benefAffChargerBlocs(this.value, {{ $b->id }})">
                                                        <option value="">-- Choisir --</option>
                                                    </select>
                                                </div>
                                                <div class="col-md-2">
                                                    <label style="font-size:9px;font-weight:600;color:#374151;">Bloc</label>
                                                    <select class="form-control form-control-sm"
                                                            id="benef-aff-bloc-{{ $b->id }}"
                                                            onchange="benefAffChargerLots(this.value, {{ $b->id }})">
                                                        <option value="">-- Choisir --</option>
                                                    </select>
                                                </div>
                                                <div class="col-md-1">
                                                    <label style="font-size:9px;font-weight:600;color:#374151;">Date</label>
                                                    <input type="date" class="form-control form-control-sm"
                                                           id="benef-aff-date-{{ $b->id }}"
                                                           value="{{ now()->format('Y-m-d') }}">
                                                </div>
                                                <div class="col-md-2">
                                                    <label style="font-size:9px;font-weight:600;color:#374151;">Notes</label>
                                                    <input type="text" class="form-control form-control-sm"
                                                           id="benef-aff-notes-{{ $b->id }}"
                                                           placeholder="Optionnel">
                                                </div>
                                            </div>

                                            <div style="margin-top:8px;" id="benef-aff-lots-container-{{ $b->id }}">
                                                <div style="color:#94a3b8;font-size:11px;padding:4px 0;">
                                                    ℹ️ Sélectionnez un Grand Site, Site, TF et Bloc pour voir les lots disponibles
                                                </div>
                                            </div>

                                            <div style="margin-top:8px;display:flex;gap:10px;align-items:center;">
                                                <button onclick="validerBenefAffectation({{ $b->id }})"
                                                        class="btn btn-success btn-sm" style="font-size:11px;"
                                                        id="benef-aff-btn-{{ $b->id }}" disabled>
                                                    ✅ Affecter les lots sélectionnés
                                                </button>
                                                <span style="font-size:10px;color:#94a3b8;"
                                                      id="benef-aff-compteur-{{ $b->id }}">
                                                    0 lot(s) sélectionné(s)
                                                </span>
                                            </div>
                                        </div>

                                        {{-- ÉTAPES BÉNÉFICIAIRE --}}
                                        <div style="background:#f8fafc;border-radius:8px;padding:10px;
                                                    border:1px solid #e2e8f0;margin-bottom:10px;">
                                            <div style="font-size:10px;font-weight:700;color:#64748b;
                                                        text-transform:uppercase;margin-bottom:8px;">
                                                📊 Étapes du bénéficiaire
                                            </div>

                                            <div style="display:flex;gap:6px;flex-wrap:wrap;">
                                                @foreach($benefEtapesConfig as $cle => $cfg)
                                                    @php
                                                        $ordreEtape  = $benefEtapesOrdre[$cle];
                                                        $ordreActuel = $benefEtapeActuelle ? ($benefEtapesOrdre[$benefEtapeActuelle] ?? 0) : 0;
                                                        $estFait     = $ordreEtape <= $ordreActuel;
                                                        $champ       = $cfg['champ'];
                                                        $dateEtape   = $b->$champ;
                                                    @endphp

                                                    <div onclick="ouvrirModalEtapeBenef({{ $b->id }}, '{{ $cle }}', '{{ $cfg['label'] }}', {{ $estFait ? 'true' : 'false' }}, '{{ $dateEtape ? \Carbon\Carbon::parse($dateEtape)->format('Y-m-d') : '' }}')"
                                                         style="
                                                            display:flex;align-items:center;gap:5px;
                                                            padding:6px 12px;border-radius:16px;
                                                            border:2px solid {{ $estFait ? $cfg['color'] : '#e2e8f0' }};
                                                            background:{{ $estFait ? $cfg['bg'] : 'white' }};
                                                            font-size:11px;font-weight:700;
                                                            color:{{ $estFait ? $cfg['color'] : '#94a3b8' }};
                                                            cursor:pointer;transition:all 0.2s;
                                                         ">
                                                        <span style="font-size:13px;">{{ $cfg['icon'] }}</span>
                                                        {{ $cfg['label'] }}
                                                        @if($estFait && $dateEtape)
                                                            <span style="font-size:9px;font-weight:400;color:#64748b;
                                                                         background:white;padding:0 6px;border-radius:8px;
                                                                         border:1px solid #e2e8f0;">
                                                                {{ \Carbon\Carbon::parse($dateEtape)->format('d/m/Y') }}
                                                            </span>
                                                            <span style="color:#16a34a;">✓</span>
                                                        @else
                                                            <span style="font-size:9px;font-weight:400;color:#94a3b8;">(à définir)</span>
                                                        @endif
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>

                                        {{-- HISTORIQUE GÉNÉRAL DU BÉNÉFICIAIRE --}}
                                        @php
                                            $benefHistoriquesGeneraux = $dossier->historiques
                                                ->where('beneficiaire_id', $b->id)
                                                ->sortByDesc('created_at');
                                        @endphp

                                        <div style="background:#f8fafc;border-radius:8px;
                                                    border:1px solid #e2e8f0;margin-bottom:10px;
                                                    overflow:hidden;">

                                            <div onclick="toggleBenefHistoriqueGeneral({{ $b->id }})"
                                                 style="background:#eef2ff;padding:8px 12px;
                                                        display:flex;justify-content:space-between;
                                                        align-items:center;cursor:pointer;">
                                                <div style="font-size:10px;font-weight:700;color:#4f46e5;
                                                            text-transform:uppercase;display:flex;
                                                            align-items:center;gap:6px;">
                                                    <span id="benef-histo-gen-icon-{{ $b->id }}"
                                                          style="font-size:12px;transition:transform 0.2s;">▶</span>
                                                    📜 Historique des affectations de ce bénéficiaire
                                                    <span style="background:#4f46e5;color:white;
                                                                 padding:1px 8px;border-radius:10px;
                                                                 font-size:9px;font-weight:700;">
                                                        {{ $benefHistoriquesGeneraux->count() }}
                                                    </span>
                                                </div>
                                                <span style="font-size:9px;color:#4f46e5;font-weight:600;">
                                                    Cliquer pour afficher/masquer
                                                </span>
                                            </div>

                                            <div id="benef-histo-gen-content-{{ $b->id }}"
                                                 style="display:none;padding:10px;max-height:400px;
                                                        overflow-y:auto;">
                                                @forelse($benefHistoriquesGeneraux as $h)
                                                    @php
                                                        $iconeH = match($h->type_action) {
                                                            'ajout_beneficiaire'         => '➕',
                                                            'modification_beneficiaire'  => '✏️',
                                                            'suppression_beneficiaire'   => '🗑️',
                                                            'affectation_lot'            => '📦',
                                                            'modification_affectation'   => '✏️',
                                                            'annulation_affectation'     => '↩️',
                                                            'etape_beneficiaire'         => '📊',
                                                            default                      => '📌',
                                                        };
                                                        $couleurH = match($h->type_action) {
                                                            'ajout_beneficiaire'         => '#16a34a',
                                                            'modification_beneficiaire'  => '#f59e0b',
                                                            'suppression_beneficiaire'   => '#dc2626',
                                                            'affectation_lot'            => '#0d6efd',
                                                            'modification_affectation'   => '#f59e0b',
                                                            'annulation_affectation'     => '#7c3aed',
                                                            'etape_beneficiaire'         => '#0891b2',
                                                            default                      => '#64748b',
                                                        };
                                                    @endphp
                                                    <div style="background:white;border-left:3px solid {{ $couleurH }};
                                                                border-radius:6px;padding:8px 10px;margin-bottom:5px;
                                                                font-size:11px;">
                                                        <div style="color:#1e3a5f;font-weight:600;line-height:1.4;">
                                                            {{ $iconeH }} {!! $h->resume !!}
                                                        </div>
                                                        <div style="font-size:9px;color:#94a3b8;margin-top:2px;">
                                                            📅 {{ $h->created_at->format('d/m/Y H:i') }}
                                                            @if($h->user)
                                                                · 👤 {{ $h->user->name }}
                                                            @endif
                                                        </div>
                                                    </div>
                                                @empty
                                                    <div style="text-align:center;color:#94a3b8;
                                                                font-size:11px;padding:12px;">
                                                        Aucun historique pour ce bénéficiaire
                                                    </div>
                                                @endforelse
                                            </div>
                                        </div>

                                    </div>
                                </div>
                            @endforeach
                        </div>
                        @else
                        <div style="text-align:center;color:#94a3b8;font-size:12px;padding:16px;
                                    background:#f8fafc;border-radius:8px;">
                            Aucun bénéficiaire pour ce dossier.
                        </div>
                        @endif
                    </div>

                </div>
            </div>
            @endforeach
        @else
            <div class="section-card" style="text-align:center;padding:40px;">
                <div style="font-size:48px;margin-bottom:16px;">📂</div>
                <h4 style="color:#1e3a5f;">Aucun dossier pour ce client</h4>
                <p style="color:#64748b;margin-bottom:16px;">
                    Ce client n'a pas encore de dossier. Créez-lui un dossier pour commencer le suivi.
                </p>
                <a href="{{ route('suivi-client.create') }}?client_id={{ $client->id }}" 
                   class="btn btn-primary">
                    📂 Créer un dossier
                </a>
            </div>
        @endif
    </div>
</div>

{{-- ═══════════════════════════════════════════════════════════
     MODALES
     ═══════════════════════════════════════════════════════════ --}}

{{-- MODAL PAIEMENT --}}
<div class="modal-overlay" id="paiementOverlay" onclick="closePaiement()"></div>
<div class="modal-box" id="paiementModal">
    <h5 id="paiementTitre">💰 Ajouter un paiement — <span id="dossierNom"></span></h5>
    <input type="number" id="montant"  class="form-control mt-3" placeholder="Montant (FCFA)">
    <input type="date"   id="datePaie" class="form-control mt-2">
    <input type="text"   id="note"     class="form-control mt-2" placeholder="Note (optionnel)">
    <div class="d-flex justify-content-between mt-3">
        <button class="btn btn-secondary" onclick="closePaiement()">Annuler</button>
        <button class="btn btn-success"   onclick="savePaiement()">Ajouter</button>
    </div>
</div>

{{-- MODAL ÉTAPE DOSSIER --}}
<div class="modal-overlay" id="modalEtapeOverlay" onclick="fermerModalEtape()"></div>
<div class="modal-box" id="modalEtape">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 style="color:#1e3a5f;font-weight:800;margin:0;" id="modalEtapeTitre">📅 Définir la date</h5>
        <button onclick="fermerModalEtape()" style="background:none;border:none;font-size:18px;cursor:pointer;">✕</button>
    </div>
    <div class="mb-3">
        <p id="modalEtapeLabel" style="font-size:13px;color:#64748b;margin-bottom:10px;"></p>
        <input type="date" id="modalEtapeDate" class="form-control">
    </div>
    <div style="display:flex;justify-content:space-between;gap:10px;margin-top:10px;">
        <button onclick="supprimerEtape()" class="btn btn-danger btn-sm" id="btnSupprimerEtape" style="display:none;">
            🗑 Supprimer
        </button>
        <div style="display:flex;gap:10px;margin-left:auto;">
            <button onclick="fermerModalEtape()" class="btn btn-light">Annuler</button>
            <button onclick="validerEtape()" class="btn btn-primary">✅ Valider</button>
        </div>
    </div>
</div>

{{-- MODAL ÉTAPE BÉNÉFICIAIRE --}}
<div class="modal-overlay" id="modalEtapeBenefOverlay" onclick="fermerModalEtapeBenef()"></div>
<div class="modal-box" id="modalEtapeBenef">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 style="color:#1e3a5f;font-weight:800;margin:0;" id="modalEtapeBenefTitre">📅 Définir la date</h5>
        <button onclick="fermerModalEtapeBenef()" style="background:none;border:none;font-size:18px;cursor:pointer;">✕</button>
    </div>
    <div class="mb-3">
        <p id="modalEtapeBenefLabel" style="font-size:13px;color:#64748b;margin-bottom:10px;"></p>
        <input type="date" id="modalEtapeBenefDate" class="form-control">
    </div>
    <div style="display:flex;justify-content:space-between;gap:10px;margin-top:10px;">
        <button onclick="supprimerEtapeBenef()" class="btn btn-danger btn-sm" id="btnSupprimerEtapeBenef" style="display:none;">
            🗑 Supprimer
        </button>
        <div style="display:flex;gap:10px;margin-left:auto;">
            <button onclick="fermerModalEtapeBenef()" class="btn btn-light">Annuler</button>
            <button onclick="validerEtapeBenef()" class="btn btn-primary">✅ Valider</button>
        </div>
    </div>
</div>

{{-- MODAL MODIFIER GROUPE --}}
<div class="modal-overlay" id="modalModifAffectOverlay" onclick="fermerModalModifAffect()"></div>
<div class="modal-box" id="modalModifAffect" style="width:800px; max-width:95%;">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 style="color:#f59e0b;font-weight:800;margin:0;">✏️ Modifier les affectations</h5>
        <button onclick="fermerModalModifAffect()"
                style="background:none;border:none;font-size:18px;cursor:pointer;">✕</button>
    </div>

    <input type="hidden" id="modifAffectBenefId">
    <input type="hidden" id="modifAffectDossierId">

    <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;
                padding:14px;margin-bottom:16px;">
        <div style="font-size:12px;font-weight:700;color:#16a34a;
                    text-transform:uppercase;margin-bottom:10px;">
            📦 Lots actuellement affectés
        </div>
        <div id="modifAffectLotsActuels"
             style="display:flex;flex-wrap:wrap;gap:8px;min-height:40px;">
        </div>
    </div>

    <div style="background:#eff6ff;border:1px solid #93c5fd;border-radius:8px;
                padding:14px;margin-bottom:16px;">
        <div style="font-size:12px;font-weight:700;color:#1d4ed8;
                    text-transform:uppercase;margin-bottom:10px;">
            ➕ Ajouter des lots (n'importe quel site)
        </div>

        <div class="row g-2 align-items-end">
            <div class="col-md-3">
                <label style="font-size:10px;font-weight:600;color:#374151;">Grand Site</label>
                <select class="form-control form-control-sm" id="modifAffectGs"
                        onchange="modifAffChargerSites(this.value)">
                    <option value="">-- Choisir --</option>
                    @foreach(\App\Models\GrandSite::orderBy('nom')->get() as $gs)
                        <option value="{{ $gs->id }}">{{ $gs->nom }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label style="font-size:10px;font-weight:600;color:#374151;">Site</label>
                <select class="form-control form-control-sm" id="modifAffectSite"
                        onchange="modifAffChargerTfs(this.value)">
                    <option value="">-- Choisir --</option>
                </select>
            </div>
            <div class="col-md-2">
                <label style="font-size:10px;font-weight:600;color:#374151;">TF</label>
                <select class="form-control form-control-sm" id="modifAffectTf"
                        onchange="modifAffChargerBlocs(this.value)">
                    <option value="">-- Choisir --</option>
                </select>
            </div>
            <div class="col-md-2">
                <label style="font-size:10px;font-weight:600;color:#374151;">Bloc</label>
                <select class="form-control form-control-sm" id="modifAffectBloc"
                        onchange="modifAffChargerLots(this.value)">
                    <option value="">-- Choisir --</option>
                </select>
            </div>
            <div class="col-md-2">
                <label style="font-size:10px;font-weight:600;color:#374151;">&nbsp;</label>
                <button onclick="modifAffReset()" class="btn btn-outline-secondary btn-sm w-100"
                        style="font-size:10px;">
                    🔄 Reset
                </button>
            </div>
        </div>

        <div id="modifAffectLotsDisponibles" style="margin-top:10px;">
            <div style="color:#94a3b8;font-size:11px;text-align:center;padding:10px;">
                ℹ️ Sélectionnez Grand Site → Site → TF → Bloc pour voir les lots
            </div>
        </div>
    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:16px;">
        <div>
            <label style="font-size:11px;font-weight:700;color:#64748b;">📅 Date *</label>
            <input type="date" id="modifAffectDate" class="form-control form-control-sm">
        </div>
        <div>
            <label style="font-size:11px;font-weight:700;color:#64748b;">📝 Notes</label>
            <input type="text" id="modifAffectNotes" class="form-control form-control-sm"
                   placeholder="Optionnel">
        </div>
    </div>

    <div id="modifAffectResume"
         style="background:#fef3c7;border:1px solid #fcd34d;border-radius:8px;
                padding:12px;margin-bottom:14px;font-size:12px;
                color:#78350f;display:none;">
    </div>

    <div class="d-flex justify-content-end gap-2 mt-3">
        <button onclick="fermerModalModifAffect()" class="btn btn-light btn-sm">Annuler</button>
        <button onclick="sauvegarderModifAffect()" class="btn btn-warning btn-sm" style="font-weight:700;">
            💾 Enregistrer les modifications
        </button>
    </div>
</div>

{{-- MODAL HISTORIQUE AFFECTATIONS --}}
<div class="modal-overlay" id="modalHistoAffectOverlay" onclick="fermerHistoAffect()"></div>
<div class="modal-box" id="modalHistoAffect" style="width:800px; max-width:95%;">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 style="color:#0d6efd;font-weight:800;margin:0;">
            📜 Historique des affectations
        </h5>
        <button onclick="fermerHistoAffect()"
                style="background:none;border:none;font-size:18px;cursor:pointer;">✕</button>
    </div>

    <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:10px;">
        <button onclick="filtrerHistoAffect('tous')" class="btn btn-sm btn-primary"
                id="btn-histo-tous" style="font-size:11px;">Tous</button>
        <button onclick="filtrerHistoAffect('affectation_lot')" class="btn btn-sm btn-outline-primary"
                id="btn-histo-affect" style="font-size:11px;">📦 Affectations</button>
        <button onclick="filtrerHistoAffect('modification_affectation')" class="btn btn-sm btn-outline-warning"
                id="btn-histo-modif" style="font-size:11px;">✏️ Modifications</button>
        <button onclick="filtrerHistoAffect('annulation_affectation')" class="btn btn-sm btn-outline-danger"
                id="btn-histo-annul" style="font-size:11px;">↩️ Annulations</button>
    </div>

    <div id="histoAffectContent" style="max-height:550px;overflow-y:auto;
                                          padding:10px;background:#f8fafc;border-radius:8px;">
        <div style="text-align:center;color:#94a3b8;padding:20px;">⏳ Chargement...</div>
    </div>
</div>

{{-- MODAL BÉNÉFICIAIRE --}}
<div class="modal-overlay" id="benefOverlay" onclick="fermerModalBenef()"></div>
<div class="modal-box" id="benefModal" style="width:750px; max-width:95%;">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 style="color:#1e3a5f;font-weight:800;margin:0;" id="benefTitre">👥 Ajouter un bénéficiaire</h5>
        <button onclick="fermerModalBenef()"
                style="background:none;border:none;font-size:18px;cursor:pointer;">✕</button>
    </div>

    <input type="hidden" id="benefId">
    <input type="hidden" id="benefDossierId">

    <div style="display:grid;gap:10px;">
        <div id="benefClientWrapper">
            <label style="font-size:11px;font-weight:700;color:#64748b;">
                🔗 Utiliser le client du dossier comme bénéficiaire
            </label>
            <select id="benefClientId" class="form-control form-control-sm"
                    onchange="prefillBenefFromClient(this)">
                <option value="">-- Nouveau bénéficiaire --</option>
                @if($client)
                    <option value="{{ $client->id }}"
                            data-nom="{{ $client->name }}"
                            data-phone="{{ $client->phone }}"
                            data-sexe="{{ $client->sexe }}">
                        👤 {{ $client->name }} ({{ $client->phone }})
                    </option>
                @endif
            </select>
            <div id="benefClientInfo" style="font-size:10px;color:#7c3aed;margin-top:4px;"></div>
        </div>

        <div>
            <label style="font-size:11px;font-weight:700;color:#64748b;">Nom et prénom(s) *</label>
            <input type="text" id="benefNom" class="form-control form-control-sm">
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
            <div>
                <label style="font-size:11px;font-weight:700;color:#64748b;">Téléphone</label>
                <input type="text" id="benefTelephone" class="form-control form-control-sm">
            </div>
            <div>
    <label style="font-size:11px;font-weight:700;color:#64748b;">Sexe</label>
    <select name="sexe" id="benefSexe" class="form-select form-select-sm">
        <option value="">— Non renseigné —</option>
        <option value="masculin">👨 Masculin</option>
        <option value="feminin">👩 Féminin</option>
    </select>
</div>
            <div>
                <label style="font-size:11px;font-weight:700;color:#64748b;">
                    CNI <span style="color:#94a3b8;font-weight:400;">(optionnelle)</span>
                </label>
                <input type="file" id="benefCni" class="form-control form-control-sm"
                       accept="image/*,application/pdf">
                <div id="benefCniActuelle" style="font-size:10px;margin-top:4px;"></div>
            </div>
            <div>
    <label style="font-size:11px;font-weight:700;color:#64748b;">
        Superficie théorique (m²) <span style="color:#dc2626;">*</span>
    </label>
    <input type="number" step="0.01" min="0"
           id="benefSuperficieTheorique"
           class="form-control form-control-sm"
           placeholder="Ex : 500">
</div>
        </div>

        {{-- SECTION LOTS --}}
        @if(auth()->check() && auth()->user()->aAccesGlobal())
        <div id="benefLotsSection" style="background:#f0fdf4;border:1px solid #bbf7d0;
                                            border-radius:8px;padding:12px;">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
                <div style="font-size:11px;font-weight:700;color:#16a34a;
                            text-transform:uppercase;">
                    📦 Sélection des lots <span style="color:#64748b;font-weight:400;text-transform:none;">(optionnel)</span>
                </div>
            </div>

            <div class="row g-2 align-items-end">
                <div class="col-md-4">
                    <label style="font-size:10px;font-weight:600;color:#374151;">Grand Site</label>
                    <select class="form-control form-control-sm" id="benefLotGs"
                            onchange="benefLotChargerSites(this.value)">
                        <option value="">-- Choisir --</option>
                        @foreach(\App\Models\GrandSite::orderBy('nom')->get() as $gs)
                            <option value="{{ $gs->id }}">{{ $gs->nom }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label style="font-size:10px;font-weight:600;color:#374151;">Site</label>
                    <select class="form-control form-control-sm" id="benefLotSite"
                            onchange="benefLotChargerTfs(this.value)">
                        <option value="">-- Choisir --</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label style="font-size:10px;font-weight:600;color:#374151;">TF</label>
                    <select class="form-control form-control-sm" id="benefLotTf"
                            onchange="benefLotChargerBlocs(this.value)">
                        <option value="">-- Choisir --</option>
                    </select>
                </div>
            </div>

            <div class="row g-2 align-items-end" style="margin-top:8px;">
                <div class="col-md-4">
                    <label style="font-size:10px;font-weight:600;color:#374151;">Bloc</label>
                    <select class="form-control form-control-sm" id="benefLotBloc"
                            onchange="benefLotChargerLots(this.value)">
                        <option value="">-- Choisir --</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label style="font-size:10px;font-weight:600;color:#374151;">Date d'affectation</label>
                    <input type="date" class="form-control form-control-sm" id="benefLotDate"
                           value="{{ now()->format('Y-m-d') }}">
                </div>
                <div class="col-md-4">
                    <label style="font-size:10px;font-weight:600;color:#374151;">Notes</label>
                    <input type="text" class="form-control form-control-sm" id="benefNotes"
                           placeholder="Optionnel">
                </div>
            </div>

            <div id="benefLotListe" style="margin-top:10px;max-height:200px;overflow-y:auto;
                                            background:white;border-radius:6px;padding:8px;
                                            border:1px solid #e2e8f0;">
                <div style="color:#94a3b8;font-size:11px;text-align:center;padding:10px;">
                    ℹ️ Sélectionnez un Bloc pour voir les lots disponibles
                </div>
            </div>

            <div id="benefLotResume" style="margin-top:10px;background:#dcfce7;
                                             border:1px solid #86efac;border-radius:6px;
                                             padding:8px;font-size:11px;color:#166534;
                                             display:none;">
            </div>
        </div>
        @endif
    </div>

    <div class="d-flex justify-content-end gap-2 mt-3">
        <button onclick="fermerModalBenef()" class="btn btn-light btn-sm">Annuler</button>
        <button onclick="sauvegarderBenef()" class="btn btn-sm"
                style="background:#7c3aed;color:white;font-weight:600;">
            💾 Enregistrer
        </button>
    </div>
</div>

@endsection

@section('scripts')
<script>
const CSRF = window.CSRF || '{{ csrf_token() }}';

// VARIABLES GLOBALES
let modalDossierId = null;
let modalEtapeKey = null;
let modalBenefId = null;
let modalEtapeBenefKey = null;
let modifAffectGroupe = {
    benefId: null, dossierId: null,
    lotsActuels: [],
    lotsSelectionnes: new Set(),
    lotsAAjouter: new Set(),
};
let histoAffectData = [];
let histoAffectFiltre = 'tous';
let benefEditId = null;
let benefLotsSelectionnes = new Set();

// ════════════════════════════════════════════════════════════════
// NAVIGATION ENTRE DOSSIERS
// ════════════════════════════════════════════════════════════════
function showDossier(id, tab, event) {
    if (event) event.preventDefault();
    document.querySelectorAll('.dossier-panel').forEach(p => { p.style.display = 'none'; });
    document.querySelectorAll('.dossier-tab').forEach(t => { t.classList.remove('active'); });
    const panel = document.getElementById(id);
    if (panel) panel.style.display = 'block';
    if (tab) tab.classList.add('active');
}

// ════════════════════════════════════════════════════════════════
// NAVIGATION ENTRE BÉNÉFICIAIRES
// ════════════════════════════════════════════════════════════════
function showBenef(dossierId, benefId, btn) {
    const selector = document.getElementById('benef-selector-' + dossierId);
    if (selector) {
        selector.querySelectorAll('.benef-num-btn').forEach(b => { b.classList.remove('active'); });
    }
    if (btn) btn.classList.add('active');
    const panels = document.getElementById('benef-panels-' + dossierId);
    if (panels) {
        panels.querySelectorAll('.benef-panel').forEach(p => { p.classList.remove('active'); });
    }
    const target = document.getElementById('benef-panel-' + dossierId + '-' + benefId);
    if (target) target.classList.add('active');
}

// ════════════════════════════════════════════════════════════════
// TOAST
// ════════════════════════════════════════════════════════════════
function showToast(message) {
    const toast = document.createElement('div');
    toast.className = 'toast-notification';
    toast.textContent = message;
    document.body.appendChild(toast);
    setTimeout(() => {
        toast.style.opacity = '0';
        toast.style.transition = 'opacity 0.3s ease';
        setTimeout(() => toast.remove(), 300);
    }, 3000);
}

function afficherNotification(message, couleur = '#16a34a') {
    const anciennes = document.querySelectorAll('.toast-notification');
    anciennes.forEach(el => el.remove());
    const toast = document.createElement('div');
    toast.className = 'toast-notification';
    toast.style.background = couleur;
    toast.textContent = message;
    document.body.appendChild(toast);
    setTimeout(() => {
        toast.style.opacity = '0';
        setTimeout(() => toast.remove(), 400);
    }, 3000);
}

// ════════════════════════════════════════════════════════════════
// TOGGLE NEW
// ════════════════════════════════════════════════════════════════
function toggleNew(clientId) {
    const btn = document.getElementById('btn-new-detail-' + clientId);
    const badge = document.getElementById('badge-detail-' + clientId);
    if (!btn) return;
    btn.disabled = true;
    btn.textContent = '⏳ ...';

    fetch(`/admin/suivi-client/toggle-new/${clientId}`, {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': CSRF, 'Content-Type': 'application/json' },
        body: JSON.stringify({})
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            if (data.is_new) {
                btn.className = 'btn-toggle-new is-new';
                btn.innerHTML = '✅ Nouveau';
                badge.className = 'badge-new';
                badge.textContent = '🆕 Nouveau';
                showToast('✅ Client marqué comme nouveau');
            } else {
                btn.className = 'btn-toggle-new';
                btn.innerHTML = '🔄 Marquer nouveau';
                badge.className = 'badge-old';
                badge.textContent = 'Ancien';
                showToast('✅ Statut retiré');
            }
        } else showToast('❌ ' + data.message);
    })
    .catch(e => showToast('❌ Erreur réseau'))
    .finally(() => btn.disabled = false);
}

// ════════════════════════════════════════════════════════════════
// WHATSAPP DOSSIER
// ════════════════════════════════════════════════════════════════
function envoyerWhatsAppDossier(dossierId) {
    if (window.EdenLoader) window.EdenLoader.show();
    fetch(`/admin/dossiers/${dossierId}/whatsapp`, {
        headers: { 'X-CSRF-TOKEN': CSRF }
    })
    .then(r => r.json())
    .then(data => {
        if (window.EdenLoader) window.EdenLoader.hide();
        if (data.success) window.open(data.whatsapp_url, '_blank');
        else showToast('❌ ' + data.message);
    })
    .catch(e => { if (window.EdenLoader) window.EdenLoader.hide(); showToast('❌ Erreur réseau'); });
}

// ════════════════════════════════════════════════════════════════
// ÉTAPES DOSSIER
// ════════════════════════════════════════════════════════════════
function ouvrirModalEtape(dossierId, etape, label, estFait, dateActuelle) {
    modalDossierId = dossierId;
    modalEtapeKey = etape;
    document.getElementById('modalEtapeTitre').textContent = '📅 ' + label;
    document.getElementById('modalEtapeLabel').textContent = 'Sélectionnez la date pour "' + label + '"';
    document.getElementById('modalEtapeDate').value = dateActuelle || new Date().toISOString().split('T')[0];
    document.getElementById('btnSupprimerEtape').style.display = estFait ? 'inline-block' : 'none';
    document.getElementById('modalEtapeOverlay').style.display = 'block';
    document.getElementById('modalEtape').style.display = 'block';
}

function fermerModalEtape() {
    document.getElementById('modalEtapeOverlay').style.display = 'none';
    document.getElementById('modalEtape').style.display = 'none';
}

function supprimerEtape() {
    if (!confirm('Supprimer cette étape ?')) return;
    fermerModalEtape();
    if (window.EdenLoader) window.EdenLoader.show();
    fetch(`/admin/dossiers/${modalDossierId}/maj-etape`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF },
        body: JSON.stringify({ etape: modalEtapeKey, date: null, active: false }),
    })
    .then(r => r.json())
    .then(data => {
        if (window.EdenLoader) window.EdenLoader.hide();
        if (data.success) { afficherNotification('🗑️ Étape supprimée !', '#dc2626'); setTimeout(() => location.reload(), 800); }
        else afficherNotification(data.message || 'Erreur', '#dc2626');
    })
    .catch(e => { if (window.EdenLoader) window.EdenLoader.hide(); afficherNotification('Erreur réseau', '#dc2626'); });
}

function validerEtape() {
    const date = document.getElementById('modalEtapeDate').value;
    if (!date) { afficherNotification('⚠️ Date requise', '#dc2626'); return; }
    fermerModalEtape();
    if (window.EdenLoader) window.EdenLoader.show();
    fetch(`/admin/dossiers/${modalDossierId}/maj-etape`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF },
        body: JSON.stringify({ etape: modalEtapeKey, date: date, active: true }),
    })
    .then(r => r.json())
    .then(data => {
        if (window.EdenLoader) window.EdenLoader.hide();
        if (data.success) { afficherNotification('✅ Étape mise à jour !', '#16a34a'); setTimeout(() => location.reload(), 800); }
        else afficherNotification(data.message || 'Erreur', '#dc2626');
    })
    .catch(e => { if (window.EdenLoader) window.EdenLoader.hide(); afficherNotification('Erreur réseau', '#dc2626'); });
}

// ════════════════════════════════════════════════════════════════
// ÉTAPES BÉNÉFICIAIRE
// ════════════════════════════════════════════════════════════════
function ouvrirModalEtapeBenef(benefId, etape, label, estFait, dateActuelle) {
    modalBenefId = benefId;
    modalEtapeBenefKey = etape;
    document.getElementById('modalEtapeBenefTitre').textContent = '📅 ' + label;
    document.getElementById('modalEtapeBenefLabel').textContent = 'Sélectionnez la date pour "' + label + '"';
    document.getElementById('modalEtapeBenefDate').value = dateActuelle || new Date().toISOString().split('T')[0];
    document.getElementById('btnSupprimerEtapeBenef').style.display = estFait ? 'inline-block' : 'none';
    document.getElementById('modalEtapeBenefOverlay').style.display = 'block';
    document.getElementById('modalEtapeBenef').style.display = 'block';
}

function fermerModalEtapeBenef() {
    document.getElementById('modalEtapeBenefOverlay').style.display = 'none';
    document.getElementById('modalEtapeBenef').style.display = 'none';
}

function validerEtapeBenef() {
    const date = document.getElementById('modalEtapeBenefDate').value;
    if (!date) { afficherNotification('⚠️ Date requise', '#dc2626'); return; }
    fermerModalEtapeBenef();
    if (window.EdenLoader) window.EdenLoader.show();
    fetch(`/admin/beneficiaires/${modalBenefId}/maj-etape`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF },
        body: JSON.stringify({ etape: modalEtapeBenefKey, date: date, active: true }),
    })
    .then(r => r.json())
    .then(data => {
        if (window.EdenLoader) window.EdenLoader.hide();
        if (data.success) { afficherNotification('✅ Étape mise à jour !', '#16a34a'); setTimeout(() => location.reload(), 800); }
        else afficherNotification(data.message || 'Erreur', '#dc2626');
    })
    .catch(e => { if (window.EdenLoader) window.EdenLoader.hide(); afficherNotification('Erreur réseau', '#dc2626'); });
}

function supprimerEtapeBenef() {
    if (!confirm('Supprimer cette étape ?')) return;
    fermerModalEtapeBenef();
    if (window.EdenLoader) window.EdenLoader.show();
    fetch(`/admin/beneficiaires/${modalBenefId}/maj-etape`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF },
        body: JSON.stringify({ etape: modalEtapeBenefKey, date: null, active: false }),
    })
    .then(r => r.json())
    .then(data => {
        if (window.EdenLoader) window.EdenLoader.hide();
        if (data.success) { afficherNotification('🗑️ Étape supprimée !', '#dc2626'); setTimeout(() => location.reload(), 800); }
        else afficherNotification(data.message || 'Erreur', '#dc2626');
    })
    .catch(e => { if (window.EdenLoader) window.EdenLoader.hide(); afficherNotification('Erreur réseau', '#dc2626'); });
}

// ════════════════════════════════════════════════════════════════
// TOGGLE HISTORIQUE
// ════════════════════════════════════════════════════════════════
function toggleBenefHistoriqueGeneral(benefId) {
    const content = document.getElementById('benef-histo-gen-content-' + benefId);
    const icon    = document.getElementById('benef-histo-gen-icon-' + benefId);
    if (!content) return;
    if (content.style.display === 'none' || content.style.display === '') {
        content.style.display = 'block';
        if (icon) icon.style.transform = 'rotate(90deg)';
    } else {
        content.style.display = 'none';
        if (icon) icon.style.transform = 'rotate(0deg)';
    }
}

// ════════════════════════════════════════════════════════════════
// MODIFIER GROUPE
// ════════════════════════════════════════════════════════════════
function ouvrirModalModifierGroupe(benefId, dossierId, blocId, blocCode, grandSiteNom,
                                    lotsActuels, dateAffectation, notes) {
    modifAffectGroupe = {
        benefId, dossierId,
        lotsActuels: lotsActuels || [],
        lotsSelectionnes: new Set((lotsActuels || []).map(l => l.id)),
        lotsAAjouter: new Set(),
    };

    document.getElementById('modifAffectBenefId').value   = benefId;
    document.getElementById('modifAffectDossierId').value = dossierId;

    modifAffReset();

    document.getElementById('modifAffectDate').value = dateAffectation || new Date().toISOString().split('T')[0];
    document.getElementById('modifAffectNotes').value = notes || '';

    afficherLotsActuels();
    document.getElementById('modifAffectResume').style.display = 'none';

    document.getElementById('modalModifAffectOverlay').style.display = 'block';
    document.getElementById('modalModifAffect').style.display = 'block';
}

function modifAffReset() {
    document.getElementById('modifAffectGs').value = '';
    document.getElementById('modifAffectSite').innerHTML = '<option value="">-- Choisir --</option>';
    document.getElementById('modifAffectTf').innerHTML = '<option value="">-- Choisir --</option>';
    document.getElementById('modifAffectBloc').innerHTML = '<option value="">-- Choisir --</option>';
    document.getElementById('modifAffectLotsDisponibles').innerHTML =
        '<div style="color:#94a3b8;font-size:11px;text-align:center;padding:10px;">' +
        'ℹ️ Sélectionnez Grand Site → Site → TF → Bloc pour voir les lots</div>';
}

function fermerModalModifAffect() {
    document.getElementById('modalModifAffectOverlay').style.display = 'none';
    document.getElementById('modalModifAffect').style.display = 'none';
}

function afficherLotsActuels() {
    const container = document.getElementById('modifAffectLotsActuels');
    const lots = modifAffectGroupe.lotsActuels;

    if (!lots.length) {
        container.innerHTML = `<div style="color:#94a3b8;font-size:11px;text-align:center;padding:10px;width:100%;">
            Aucun lot actuellement affecté
        </div>`;
        return;
    }

    container.innerHTML = lots.map(lot => {
        const checked = modifAffectGroupe.lotsSelectionnes.has(lot.id);
        return `
            <label style="display:inline-flex;align-items:center;gap:6px;
                          background:${checked ? '#dcfce7' : '#fee2e2'};
                          border:2px solid ${checked ? '#16a34a' : '#dc2626'};
                          border-radius:8px;padding:6px 12px;cursor:pointer;
                          font-size:11px;font-weight:700;
                          color:${checked ? '#16a34a' : '#dc2626'};"
                   id="modif-lot-actuel-${lot.id}">
                <input type="checkbox" ${checked ? 'checked' : ''}
                       style="width:14px;height:14px;"
                       onchange="toggleLotActuel(${lot.id}, this.checked)">
                📦 Lot ${lot.numero}
                ${lot.superficie
                    ? '<span style="color:#64748b;font-size:9px;font-weight:normal;">'
                      + parseInt(lot.superficie).toLocaleString('fr-FR') + ' m²</span>'
                    : ''}
                ${checked
                    ? '<span style="color:#16a34a;font-size:10px;">✓ Gardé</span>'
                    : '<span style="color:#dc2626;font-size:10px;">✕ Retiré</span>'}
            </label>
        `;
    }).join('');
}

function toggleLotActuel(affectationId, checked) {
    if (checked) modifAffectGroupe.lotsSelectionnes.add(affectationId);
    else modifAffectGroupe.lotsSelectionnes.delete(affectationId);
    afficherLotsActuels();
    updateResume();
}

function modifAffChargerSites(gsId) {
    const sel = document.getElementById('modifAffectSite');
    sel.innerHTML = '<option value="">-- Choisir --</option>';
    document.getElementById('modifAffectTf').innerHTML = '<option value="">-- Choisir --</option>';
    document.getElementById('modifAffectBloc').innerHTML = '<option value="">-- Choisir --</option>';
    document.getElementById('modifAffectLotsDisponibles').innerHTML = '';
    if (!gsId) return;
    fetch(`/admin/affectations/api/sites/${gsId}`)
        .then(r => r.json())
        .then(sites => {
            sel.innerHTML = '<option value="">-- Choisir --</option>' +
                sites.map(s => `<option value="${s.id}">${s.name}</option>`).join('');
        });
}

function modifAffChargerTfs(siteId) {
    const sel = document.getElementById('modifAffectTf');
    sel.innerHTML = '<option value="">-- Choisir --</option>';
    document.getElementById('modifAffectBloc').innerHTML = '<option value="">-- Choisir --</option>';
    document.getElementById('modifAffectLotsDisponibles').innerHTML = '';
    if (!siteId) return;
    fetch(`/admin/affectations/api/tfs/${siteId}`)
        .then(r => r.json())
        .then(tfs => {
            sel.innerHTML = '<option value="">-- Choisir --</option>' +
                tfs.map(t => `<option value="${t.id}">${t.title}</option>`).join('');
        });
}

function modifAffChargerBlocs(tfId) {
    const sel = document.getElementById('modifAffectBloc');
    sel.innerHTML = '<option value="">-- Choisir --</option>';
    document.getElementById('modifAffectLotsDisponibles').innerHTML = '';
    if (!tfId) return;
    fetch(`/admin/affectations/api/blocs/${tfId}`)
        .then(r => r.json())
        .then(blocs => {
            sel.innerHTML = '<option value="">-- Choisir --</option>' +
                blocs.map(b => `<option value="${b.id}">Bloc ${b.code}</option>`).join('');
        });
}

function modifAffChargerLots(blocId) {
    const container = document.getElementById('modifAffectLotsDisponibles');
    if (!blocId) { container.innerHTML = ''; return; }

    container.innerHTML = '<div style="color:#94a3b8;font-size:11px;text-align:center;padding:10px;">⏳ Chargement...</div>';

    fetch(`/admin/affectations/api/lots/${blocId}`)
        .then(r => r.json())
        .then(lots => {
            const lotsActuelsIds = modifAffectGroupe.lotsActuels.map(l => l.lot_id);
            const lotsFiltres = lots.filter(l => !lotsActuelsIds.includes(l.id));

            if (!lotsFiltres.length) {
                container.innerHTML = '<div style="color:#94a3b8;font-size:11px;text-align:center;padding:10px;">Aucun lot disponible</div>';
                return;
            }

            container.innerHTML = `
                <div style="font-size:11px;font-weight:700;color:#64748b;margin-bottom:6px;">
                    Cochez les lots à ajouter :
                </div>
                <div style="display:flex;flex-wrap:wrap;gap:6px;">
                    ${lotsFiltres.map(lot => {
                        const checked = modifAffectGroupe.lotsAAjouter.has(lot.id);
                        return `
                            <label style="display:inline-flex;align-items:center;gap:4px;
                                          background:${checked ? '#dbeafe' : 'white'};
                                          border:2px solid ${checked ? '#1d4ed8' : '#e2e8f0'};
                                          border-radius:6px;padding:4px 10px;cursor:pointer;
                                          font-size:11px;font-weight:600;
                                          color:${checked ? '#1d4ed8' : '#1e3a5f'};"
                                   id="modif-lot-ajout-${lot.id}">
                                <input type="checkbox" ${checked ? 'checked' : ''}
                                       style="width:14px;height:14px;"
                                       onchange="toggleLotAjouter(${lot.id}, this.checked)">
                                📦 Lot ${lot.numero}
                                ${lot.superficie
                                    ? '<span style="color:#64748b;font-size:9px;font-weight:normal;">'
                                      + parseInt(lot.superficie).toLocaleString('fr-FR') + ' m²</span>'
                                    : ''}
                            </label>
                        `;
                    }).join('')}
                </div>
            `;
        });
}

function toggleLotAjouter(lotId, checked) {
    if (checked) modifAffectGroupe.lotsAAjouter.add(lotId);
    else modifAffectGroupe.lotsAAjouter.delete(lotId);
    updateResume();
}

function updateResume() {
    const resume = document.getElementById('modifAffectResume');
    const totalActuels = modifAffectGroupe.lotsActuels.length;
    const totalGardes  = modifAffectGroupe.lotsSelectionnes.size;
    const totalRetires = totalActuels - totalGardes;
    const totalAjoutes = modifAffectGroupe.lotsAAjouter.size;

    if (totalRetires === 0 && totalAjoutes === 0) {
        resume.style.display = 'none';
        return;
    }

    resume.style.display = 'block';
    resume.innerHTML = `
        <div style="font-weight:700;margin-bottom:6px;">📊 Résumé :</div>
        <div style="display:flex;gap:12px;flex-wrap:wrap;">
            ${totalGardes > 0 ? `<span style="background:#dcfce7;color:#16a34a;padding:3px 10px;border-radius:6px;font-weight:700;">
                ✓ ${totalGardes} conservé(s)
            </span>` : ''}
            ${totalRetires > 0 ? `<span style="background:#fee2e2;color:#dc2626;padding:3px 10px;border-radius:6px;font-weight:700;">
                ✕ ${totalRetires} retiré(s)
            </span>` : ''}
            ${totalAjoutes > 0 ? `<span style="background:#dbeafe;color:#1d4ed8;padding:3px 10px;border-radius:6px;font-weight:700;">
                ➕ ${totalAjoutes} à ajouter
            </span>` : ''}
        </div>
    `;
}

function sauvegarderModifAffect() {
    const benefId = modifAffectGroupe.benefId;
    const date    = document.getElementById('modifAffectDate').value;
    const notes   = document.getElementById('modifAffectNotes').value;

    if (!date) { alert('⚠️ La date est obligatoire.'); return; }

    const lotsARetirer = modifAffectGroupe.lotsActuels
        .filter(l => !modifAffectGroupe.lotsSelectionnes.has(l.id))
        .map(l => l.id);
    const lotsAAjouter = Array.from(modifAffectGroupe.lotsAAjouter);

    if (window.EdenLoader) window.EdenLoader.show();

    fetch(`/admin/beneficiaires/${benefId}/modifier-lots`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF },
        body: JSON.stringify({
            date_affectation: date,
            notes: notes,
            lots_a_retirer: lotsARetirer,
            lots_a_ajouter: lotsAAjouter,
        }),
    })
    .then(r => r.json())
    .then(data => {
        if (window.EdenLoader) window.EdenLoader.hide();
        if (data.success) {
            showToast('✅ ' + (data.message || 'Modifications enregistrées'));
            fermerModalModifAffect();
            setTimeout(() => location.reload(), 900);
        } else {
            let msg = data.message || 'Erreur';
            if (data.errors) msg = Object.values(data.errors).flat().join('\n');
            alert('❌ ' + msg);
        }
    })
    .catch(e => {
        if (window.EdenLoader) window.EdenLoader.hide();
        alert('Erreur réseau : ' + e.message);
    });
}

// ════════════════════════════════════════════════════════════════
// HISTORIQUE AFFECTATIONS
// ════════════════════════════════════════════════════════════════
function ouvrirHistoriqueAffectations(dossierId) {
    document.getElementById('modalHistoAffectOverlay').style.display = 'block';
    document.getElementById('modalHistoAffect').style.display = 'block';
    document.getElementById('histoAffectContent').innerHTML =
        '<div style="text-align:center;color:#94a3b8;padding:20px;">⏳ Chargement...</div>';

    filtrerHistoAffect('tous');

    fetch(`/admin/dossiers/${dossierId}/historique`, {
        headers: { 'X-CSRF-TOKEN': CSRF }
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            histoAffectData = (data.historiques || []).filter(h =>
                ['affectation_lot', 'modification_affectation', 'annulation_affectation'].includes(h.type_action)
            );
            afficherHistoriqueAffectations();
        } else {
            document.getElementById('histoAffectContent').innerHTML =
                '<div style="text-align:center;color:#dc2626;padding:20px;">Erreur</div>';
        }
    })
    .catch(e => {
        document.getElementById('histoAffectContent').innerHTML =
            '<div style="text-align:center;color:#dc2626;padding:20px;">Erreur réseau</div>';
    });
}

function fermerHistoAffect() {
    document.getElementById('modalHistoAffectOverlay').style.display = 'none';
    document.getElementById('modalHistoAffect').style.display = 'none';
    histoAffectData = [];
}

function filtrerHistoAffect(type) {
    histoAffectFiltre = type;
    const buttons = {
        'tous': 'btn-histo-tous',
        'affectation_lot': 'btn-histo-affect',
        'modification_affectation': 'btn-histo-modif',
        'annulation_affectation': 'btn-histo-annul',
    };
    Object.entries(buttons).forEach(([key, id]) => {
        const btn = document.getElementById(id);
        if (!btn) return;
        if (key === 'tous') btn.className = 'btn btn-sm ' + (key === histoAffectFiltre ? 'btn-primary' : 'btn-outline-primary');
        else if (key === 'affectation_lot') btn.className = 'btn btn-sm ' + (key === histoAffectFiltre ? 'btn-primary' : 'btn-outline-primary');
        else if (key === 'modification_affectation') btn.className = 'btn btn-sm ' + (key === histoAffectFiltre ? 'btn-warning' : 'btn-outline-warning');
        else if (key === 'annulation_affectation') btn.className = 'btn btn-sm ' + (key === histoAffectFiltre ? 'btn-danger' : 'btn-outline-danger');
    });
    afficherHistoriqueAffectations();
}

function afficherHistoriqueAffectations() {
    const container = document.getElementById('histoAffectContent');
    let filtered = histoAffectData;
    if (histoAffectFiltre !== 'tous') {
        filtered = histoAffectData.filter(h => h.type_action === histoAffectFiltre);
    }
    if (!filtered.length) {
        container.innerHTML = '<div style="text-align:center;color:#94a3b8;padding:30px;">Aucun historique</div>';
        return;
    }
    const icones = {'affectation_lot':'📦','modification_affectation':'✏️','annulation_affectation':'↩️'};
    const couleurs = {'affectation_lot':'#0d6efd','modification_affectation':'#f59e0b','annulation_affectation':'#dc2626'};
    container.innerHTML = filtered.map(h => `
        <div style="background:white;border-left:4px solid ${couleurs[h.type_action] || '#64748b'};border-radius:8px;padding:12px 14px;margin-bottom:10px;">
            <div style="font-size:13px;color:#1e3a5f;font-weight:700;line-height:1.4;">${icones[h.type_action] || '📌'} ${h.resume}</div>
            <div style="font-size:10px;color:#94a3b8;margin-top:4px;">📅 ${h.date} ${h.user ? '· 👤 ' + h.user : ''}</div>
        </div>
    `).join('');
}

// ════════════════════════════════════════════════════════════════
// AFFECTATION LOTS BÉNÉFICIAIRE
// ════════════════════════════════════════════════════════════════
function benefAffChargerSites(gsId, benefId) {
    const sel = document.getElementById('benef-aff-site-' + benefId);
    sel.innerHTML = '<option value="">-- Choisir --</option>';
    document.getElementById('benef-aff-tf-' + benefId).innerHTML = '<option value="">-- Choisir --</option>';
    document.getElementById('benef-aff-bloc-' + benefId).innerHTML = '<option value="">-- Choisir --</option>';
    document.getElementById('benef-aff-lots-container-' + benefId).innerHTML = '';
    if (!gsId) return;
    fetch(`/admin/affectations/api/sites/${gsId}`)
        .then(r => r.json()).then(sites => {
            sel.innerHTML = '<option value="">-- Choisir --</option>' +
                sites.map(s => `<option value="${s.id}">${s.name}</option>`).join('');
        });
}

function benefAffChargerTfs(siteId, benefId) {
    const sel = document.getElementById('benef-aff-tf-' + benefId);
    sel.innerHTML = '<option value="">-- Choisir --</option>';
    document.getElementById('benef-aff-bloc-' + benefId).innerHTML = '<option value="">-- Choisir --</option>';
    document.getElementById('benef-aff-lots-container-' + benefId).innerHTML = '';
    if (!siteId) return;
    fetch(`/admin/affectations/api/tfs/${siteId}`)
        .then(r => r.json()).then(tfs => {
            sel.innerHTML = '<option value="">-- Choisir --</option>' +
                tfs.map(t => `<option value="${t.id}">${t.title}</option>`).join('');
        });
}

function benefAffChargerBlocs(tfId, benefId) {
    const sel = document.getElementById('benef-aff-bloc-' + benefId);
    sel.innerHTML = '<option value="">-- Choisir --</option>';
    document.getElementById('benef-aff-lots-container-' + benefId).innerHTML = '';
    if (!tfId) return;
    fetch(`/admin/affectations/api/blocs/${tfId}`)
        .then(r => r.json()).then(blocs => {
            sel.innerHTML = '<option value="">-- Choisir --</option>' +
                blocs.map(b => `<option value="${b.id}">Bloc ${b.code}</option>`).join('');
        });
}

function benefAffChargerLots(blocId, benefId) {
    const container = document.getElementById('benef-aff-lots-container-' + benefId);
    const btn       = document.getElementById('benef-aff-btn-' + benefId);
    const compteur  = document.getElementById('benef-aff-compteur-' + benefId);
    container.innerHTML = '';
    btn.disabled = true;
    compteur.textContent = '0 lot(s) sélectionné(s)';
    if (!blocId) return;

    fetch(`/admin/affectations/api/lots/${blocId}`)
        .then(r => r.json()).then(lots => {
            if (!lots.length) {
                container.innerHTML = '<div style="color:#94a3b8;font-size:11px;padding:4px 0;">Aucun lot disponible.</div>';
                return;
            }
            container.innerHTML = `
                <div style="font-size:10px;font-weight:700;color:#64748b;margin-bottom:6px;">Lots disponibles :</div>
                <div style="display:flex;flex-wrap:wrap;gap:6px;">
                    ${lots.map(l => `
                        <label style="display:inline-flex;align-items:center;gap:4px;background:white;border:2px solid #e2e8f0;border-radius:6px;padding:3px 8px;cursor:pointer;font-size:10px;font-weight:600;"
                               id="benef-label-lot-${benefId}-${l.id}">
                            <input type="checkbox" value="${l.id}" class="benef-aff-lot-cb-${benefId}"
                                   style="width:13px;height:13px;"
                                   onchange="benefMajBoutonAff(${benefId}); benefToggleLotLabel(${benefId}, ${l.id})">
                            Lot ${l.numero}
                            ${l.superficie ? '<span style="color:#64748b;font-size:9px;">' + parseInt(l.superficie).toLocaleString('fr-FR') + ' m²</span>' : ''}
                        </label>
                    `).join('')}
                </div>
            `;
        });
}

function benefToggleLotLabel(benefId, lotId) {
    const label = document.getElementById('benef-label-lot-' + benefId + '-' + lotId);
    const cb = label.querySelector('input[type=checkbox]');
    if (cb.checked) {
        label.style.background = '#dcfce7';
        label.style.borderColor = '#16a34a';
        label.style.color = '#16a34a';
    } else {
        label.style.background = 'white';
        label.style.borderColor = '#e2e8f0';
        label.style.color = '';
    }
}

function benefMajBoutonAff(benefId) {
    const cbs = document.querySelectorAll('.benef-aff-lot-cb-' + benefId + ':checked');
    const compteur = document.getElementById('benef-aff-compteur-' + benefId);
    document.getElementById('benef-aff-btn-' + benefId).disabled = cbs.length === 0;
    compteur.textContent = cbs.length + ' lot(s) sélectionné(s)';
}

function validerBenefAffectation(benefId) {
    const cbs = document.querySelectorAll('.benef-aff-lot-cb-' + benefId + ':checked');
    const lotIds = Array.from(cbs).map(cb => cb.value);
    const date = document.getElementById('benef-aff-date-' + benefId).value;
    const notes = document.getElementById('benef-aff-notes-' + benefId).value;

    if (!lotIds.length) { alert('Sélectionnez au moins un lot.'); return; }
    if (!date) { alert('Date obligatoire.'); return; }

    if (window.EdenLoader) window.EdenLoader.show();
    fetch(`/admin/beneficiaires/${benefId}/affecter-lots`, {
        method: 'POST',
        headers: { 'Content-Type':'application/json', 'X-CSRF-TOKEN': CSRF },
        body: JSON.stringify({ lot_ids: lotIds, date_affectation: date, notes }),
    })
    .then(r => r.json())
    .then(data => {
        if (window.EdenLoader) window.EdenLoader.hide();
        if (data.success) { alert(data.message); location.reload(); }
        else alert(data.message || 'Erreur');
    })
    .catch(e => { if (window.EdenLoader) window.EdenLoader.hide(); alert('Erreur réseau : ' + e.message); });
}

function annulerGroupeBenefAffectation(ids, btn) {
    if (!confirm('Supprimer toutes ces affectations ?')) return;

    const idArray = ids.split(',').map(id => parseInt(id.trim()));

    if (idArray.length === 0) {
        alert('⚠️ Aucun lot à supprimer.');
        return;
    }

    if (window.EdenLoader) window.EdenLoader.show();

    // ✅ UN SEUL appel pour toute l'action
    fetch('{{ route("affectations.destroy-groupe") }}', {
        method: 'DELETE',
        headers: {
            'X-CSRF-TOKEN': CSRF,
            'Content-Type': 'application/json',
            'Accept': 'application/json',
        },
        body: JSON.stringify({ affectation_ids: idArray }),
    })
    .then(r => r.json())
    .then(data => {
        if (window.EdenLoader) window.EdenLoader.hide();

        if (data.success) {
            showToast('✅ ' + data.message);
            setTimeout(() => location.reload(), 800);
        } else {
            alert('❌ ' + (data.message || 'Erreur'));
        }
    })
    .catch(e => {
        if (window.EdenLoader) window.EdenLoader.hide();
        alert('Erreur réseau : ' + e.message);
    });
}

// ════════════════════════════════════════════════════════════════
// BÉNÉFICIAIRES CRUD
// ════════════════════════════════════════════════════════════════

function ouvrirModalBenef(dossierId, benef) {
    benefEditId = benef?.id ?? null;
    benefLotsSelectionnes = new Set();

    // Informations du bénéficiaire
    document.getElementById('benefId').value = benef?.id ?? '';
    document.getElementById('benefDossierId').value = dossierId;
    document.getElementById('benefNom').value = benef?.nom ?? '';
    document.getElementById('benefTelephone').value = benef?.telephone ?? '';
    document.getElementById('benefSuperficieTheorique').value = benef ? (benef.superficie_theorique ?? '') : '';

    // Notes : le champ peut être absent du formulaire
    const notesInput = document.getElementById('benefNotes');
    if (notesInput) {
        notesInput.value = benef?.notes ?? '';
    }

    // Sexe
    const sexeSelect = document.getElementById('benefSexe');
    if (sexeSelect) {
        sexeSelect.value = benef?.sexe ?? '';
    }

    // Titre du modal
    document.getElementById('benefTitre').textContent = benef
        ? '✏️ Modifier un bénéficiaire'
        : '👥 Ajouter un bénéficiaire';

    // CNI toujours optionnelle
    const cniInput = document.getElementById('benefCni');
    if (cniInput) {
        cniInput.required = false;
    }

    // Client associé
    const clientWrapper = document.getElementById('benefClientWrapper');

    if (clientWrapper) {
        if (benef) {
            clientWrapper.style.display = 'none';
        } else {
            clientWrapper.style.display = 'block';

            const clientId = document.getElementById('benefClientId');
            const clientInfo = document.getElementById('benefClientInfo');

            if (clientId) clientId.value = '';
            if (clientInfo) clientInfo.textContent = '';
        }
    }

    // CNI actuelle
    const cniActuelle = document.getElementById('benefCniActuelle');

    if (cniActuelle) {
        cniActuelle.innerHTML = benef?.cni_url
            ? `📎 <a href="${benef.cni_url}" target="_blank">Voir CNI actuelle</a>`
            : '';
    }

    // SECTION LOTS : présente uniquement pour la Direction Générale
    const lotsSection = document.getElementById('benefLotsSection');

    if (lotsSection) {
        if (benef) {
            // Masquer la section lots lors de la modification
            lotsSection.style.display = 'none';
        } else {
            lotsSection.style.display = 'block';

            const lotGs = document.getElementById('benefLotGs');
            const lotSite = document.getElementById('benefLotSite');
            const lotTf = document.getElementById('benefLotTf');
            const lotBloc = document.getElementById('benefLotBloc');
            const lotDate = document.getElementById('benefLotDate');
            const lotListe = document.getElementById('benefLotListe');
            const lotResume = document.getElementById('benefLotResume');

            if (lotGs) lotGs.value = '';

            if (lotSite) {
                lotSite.innerHTML = '<option value="">-- Choisir --</option>';
            }

            if (lotTf) {
                lotTf.innerHTML = '<option value="">-- Choisir --</option>';
            }

            if (lotBloc) {
                lotBloc.innerHTML = '<option value="">-- Choisir --</option>';
            }

            if (lotDate) {
                lotDate.value = new Date().toISOString().split('T')[0];
            }

            if (lotListe) {
                lotListe.innerHTML =
                    '<div style="color:#94a3b8;font-size:11px;text-align:center;padding:10px;">' +
                    'ℹ️ Sélectionnez un Bloc pour voir les lots disponibles</div>';
            }

            if (lotResume) {
                lotResume.style.display = 'none';
            }

            benefLotsSelectionnes.clear();
        }
    }

    // Afficher le modal
    document.getElementById('benefOverlay').style.display = 'block';
    document.getElementById('benefModal').style.display = 'block';
}


function fermerModalBenef() {
    document.getElementById('benefOverlay').style.display = 'none';
    document.getElementById('benefModal').style.display = 'none';
    benefEditId = null;
    benefLotsSelectionnes.clear();
}

function prefillBenefFromClient(select) {
    const opt = select.options[select.selectedIndex];
    if (!opt.value) {
        document.getElementById('benefClientInfo').textContent = '';
        document.getElementById('benefSexe').value = '';   // ✅ reset
        return;
    }
    document.getElementById('benefNom').value = opt.dataset.nom || '';
    document.getElementById('benefTelephone').value = opt.dataset.phone || '';
    const sexe = opt.dataset.sexe || '';

    // ✅ Pré-remplir le select avec le sexe du client
    const sexeSelect = document.getElementById('benefSexe');
    if (sexeSelect) sexeSelect.value = sexe;

    document.getElementById('benefClientInfo').textContent =
        sexe ? '👤 Sexe : ' + (sexe === 'masculin' ? 'Masculin' : 'Féminin') : '⚠️ Sexe non renseigné';
}

function benefLotChargerSites(gsId) {
    const sel = document.getElementById('benefLotSite');
    sel.innerHTML = '<option value="">-- Choisir --</option>';
    document.getElementById('benefLotTf').innerHTML = '<option value="">-- Choisir --</option>';
    document.getElementById('benefLotBloc').innerHTML = '<option value="">-- Choisir --</option>';
    document.getElementById('benefLotListe').innerHTML = '<div style="color:#94a3b8;font-size:11px;text-align:center;padding:10px;">ℹ️ Sélectionnez un Bloc</div>';
    if (!gsId) return;
    fetch(`/admin/affectations/api/sites/${gsId}`)
        .then(r => r.json())
        .then(sites => {
            sel.innerHTML = '<option value="">-- Choisir --</option>' +
                sites.map(s => `<option value="${s.id}">${s.name}</option>`).join('');
        });
}

function benefLotChargerTfs(siteId) {
    const sel = document.getElementById('benefLotTf');
    sel.innerHTML = '<option value="">-- Choisir --</option>';
    document.getElementById('benefLotBloc').innerHTML = '<option value="">-- Choisir --</option>';
    document.getElementById('benefLotListe').innerHTML = '<div style="color:#94a3b8;font-size:11px;text-align:center;padding:10px;">ℹ️ Sélectionnez un Bloc</div>';
    if (!siteId) return;
    fetch(`/admin/affectations/api/tfs/${siteId}`)
        .then(r => r.json())
        .then(tfs => {
            sel.innerHTML = '<option value="">-- Choisir --</option>' +
                tfs.map(t => `<option value="${t.id}">${t.title}</option>`).join('');
        });
}

function benefLotChargerBlocs(tfId) {
    const sel = document.getElementById('benefLotBloc');
    sel.innerHTML = '<option value="">-- Choisir --</option>';
    document.getElementById('benefLotListe').innerHTML = '<div style="color:#94a3b8;font-size:11px;text-align:center;padding:10px;">ℹ️ Sélectionnez un Bloc</div>';
    if (!tfId) return;
    fetch(`/admin/affectations/api/blocs/${tfId}`)
        .then(r => r.json())
        .then(blocs => {
            sel.innerHTML = '<option value="">-- Choisir --</option>' +
                blocs.map(b => `<option value="${b.id}">Bloc ${b.code}</option>`).join('');
        });
}

function benefLotChargerLots(blocId) {
    const container = document.getElementById('benefLotListe');
    if (!blocId) {
        container.innerHTML = '<div style="color:#94a3b8;font-size:11px;text-align:center;padding:10px;">ℹ️ Sélectionnez un Bloc</div>';
        return;
    }
    container.innerHTML = '<div style="color:#94a3b8;font-size:11px;text-align:center;padding:10px;">⏳ Chargement...</div>';

    fetch(`/admin/affectations/api/lots/${blocId}`)
        .then(r => r.json())
        .then(lots => {
            if (!lots.length) {
                container.innerHTML = '<div style="color:#94a3b8;font-size:11px;text-align:center;padding:10px;">Aucun lot disponible</div>';
                return;
            }
            container.innerHTML = `
                <div style="font-size:10px;font-weight:700;color:#64748b;margin-bottom:6px;">Cochez les lots :</div>
                <div style="display:flex;flex-wrap:wrap;gap:6px;">
                    ${lots.map(l => `
                        <label style="display:inline-flex;align-items:center;gap:4px;background:white;border:2px solid #e2e8f0;border-radius:6px;padding:4px 10px;cursor:pointer;font-size:11px;font-weight:600;"
                               id="benef-lot-label-${l.id}">
                            <input type="checkbox" value="${l.id}" class="benef-lot-cb"
                                   data-superficie="${l.superficie ?? 0}"
                                   data-numero="${l.numero}"
                                   style="width:14px;height:14px;"
                                   onchange="benefToggleLot(${l.id}, this)">
                            Lot ${l.numero}
                            ${l.superficie ? '<span style="color:#64748b;font-size:9px;">' + parseInt(l.superficie).toLocaleString('fr-FR') + ' m²</span>' : ''}
                        </label>
                    `).join('')}
                </div>
            `;
        });
}

function benefToggleLot(lotId, checkbox) {
    const label = document.getElementById('benef-lot-label-' + lotId);
    if (checkbox.checked) {
        benefLotsSelectionnes.add(lotId);
        label.style.background = '#dcfce7';
        label.style.borderColor = '#16a34a';
        label.style.color = '#16a34a';
    } else {
        benefLotsSelectionnes.delete(lotId);
        label.style.background = 'white';
        label.style.borderColor = '#e2e8f0';
        label.style.color = '';
    }
    benefMajResume();
}

function benefMajResume() {
    const resume = document.getElementById('benefLotResume');
    if (benefLotsSelectionnes.size === 0) {
        resume.style.display = 'none';
        return;
    }
    let totalSuperficie = 0;
    const numeros = [];
    document.querySelectorAll('.benef-lot-cb:checked').forEach(cb => {
        totalSuperficie += parseFloat(cb.dataset.superficie) || 0;
        numeros.push(cb.dataset.numero);
    });
    resume.style.display = 'block';
    resume.innerHTML = `
        <div style="display:flex;justify-content:space-between;flex-wrap:wrap;gap:6px;">
            <span>✅ <strong>${benefLotsSelectionnes.size} lot(s)</strong> : ${numeros.join(', ')}</span>
            <span style="background:#166534;color:white;padding:3px 10px;border-radius:6px;font-weight:700;">
                📐 ${totalSuperficie.toLocaleString('fr-FR')} m²
            </span>
        </div>
    `;
}

function sauvegarderBenef() {
    const dossierId = document.getElementById('benefDossierId').value;
    const nom = document.getElementById('benefNom').value.trim();
    const cniFile = document.getElementById('benefCni').files[0];
    const clientId = document.getElementById('benefClientId')?.value || '';

    if (!nom) { showToast('⚠️ Le nom est obligatoire'); return; }

    const formData = new FormData();
    formData.append('nom', nom);
    formData.append('telephone', document.getElementById('benefTelephone').value);
    formData.append('notes', document.getElementById('benefNotes').value);
    formData.append('sexe', document.getElementById('benefSexe')?.value || '');
    formData.append('notes', document.getElementById('benefNotes').value); 
    formData.append('superficie_theorique',
    document.getElementById('benefSuperficieTheorique').value);
    if (cniFile) formData.append('cni', cniFile);
    if (clientId) formData.append('client_id', clientId);

    if (!benefEditId) {
        // ✅ CNI non obligatoire — vérification retirée
        // ✅ Lots optionnels
        if (benefLotsSelectionnes.size > 0) {
            benefLotsSelectionnes.forEach(id => formData.append('lot_ids[]', id));
            formData.append('date_affectation', document.getElementById('benefLotDate').value);
        }
    }

    const url = benefEditId
        ? `/admin/beneficiaires/${benefEditId}`
        : `/admin/dossiers/${dossierId}/beneficiaires`;
    const supTheo = document.getElementById('benefSuperficieTheorique').value.trim();
if (supTheo === '' || isNaN(supTheo) || parseFloat(supTheo) < 0) {
    alert('⚠️ La superficie théorique est obligatoire');
    document.getElementById('benefSuperficieTheorique').focus();
    return;
}

    if (benefEditId) formData.append('_method', 'PUT');

    if (window.EdenLoader) window.EdenLoader.show();

    fetch(url, {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
        body: formData,
    })
    .then(r => r.json())
    .then(data => {
        if (window.EdenLoader) window.EdenLoader.hide();
        if (data.success) {
            fermerModalBenef();
            showToast(data.message);
            setTimeout(() => location.reload(), 800);
        } else {
            let msg = data.message || 'Erreur';
            if (data.errors) msg = Object.values(data.errors).flat().join('\n');
            showToast('❌ ' + msg);
        }
    })
    .catch(err => {
        if (window.EdenLoader) window.EdenLoader.hide();
        showToast('❌ Erreur réseau');
    });
}

function supprimerBenef(benefId, dossierId) {
    if (!confirm('Supprimer ce bénéficiaire ?')) return;
    if (window.EdenLoader) window.EdenLoader.show();
    fetch(`/admin/beneficiaires/${benefId}`, {
        method: 'DELETE',
        headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
    })
    .then(r => r.json())
    .then(data => {
        if (window.EdenLoader) window.EdenLoader.hide();
        if (data.success) {
            showToast(data.message);
            setTimeout(() => location.reload(), 800);
        } else showToast(data.message || 'Erreur');
    })
    .catch(err => {
        if (window.EdenLoader) window.EdenLoader.hide();
        showToast('❌ Erreur réseau');
    });
}

// ════════════════════════════════════════════════════════════════
// UTILITAIRES
// ════════════════════════════════════════════════════════════════
function demanderReferenceCreate(dossierId) {
    const reference = prompt('🔑 Entrez votre numéro de référence :');
    if (reference === null) return false;
    const ref = reference.trim();
    if (ref === '') { alert('⚠️ La référence ne peut pas être vide.'); return false; }
    fetch('/admin/verifier-reference', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF },
        body: JSON.stringify({ reference: ref })
    })
    .then(r => r.json())
    .then(data => {
        if (data.existe) {
            window.location.href = '/admin/bons/' + dossierId + '/creer?reference=' + encodeURIComponent(ref);
        } else alert('❌ La référence n\'existe pas.');
    })
    .catch(e => alert('⚠️ Erreur de vérification.'));
}

function majPrix(dossierId) {
    const superficie = document.getElementById('prix-superficie-' + dossierId)?.value ?? '';
    const technique = document.getElementById('prix-technique-' + dossierId)?.value ?? '';
    const morcellement = document.getElementById('prix-morcellement-' + dossierId)?.value ?? '';
    const logistique = document.getElementById('prix-logistique-' + dossierId)?.value ?? '';

    if (window.EdenLoader) window.EdenLoader.show();
    fetch(`/admin/dossiers/${dossierId}/maj-prix`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF },
        body: JSON.stringify({
            prix_superficie: superficie !== '' ? parseFloat(superficie) : null,
            prix_technique: technique !== '' ? parseFloat(technique) : null,
            prix_morcellement: morcellement !== '' ? parseFloat(morcellement) : null,
            prix_logistique: logistique !== '' ? parseFloat(logistique) : null,
        }),
    })
    .then(r => r.json())
    .then(data => {
        if (window.EdenLoader) window.EdenLoader.hide();
        if (data.success) location.reload();
        else alert(data.message || 'Erreur');
    })
    .catch(e => { if (window.EdenLoader) window.EdenLoader.hide(); alert('Erreur réseau'); });
}

function closePaiement() {
    document.getElementById('paiementOverlay').style.display = 'none';
    document.getElementById('paiementModal').style.display = 'none';
}

// ════════════════════════════════════════════════════════════════
// AU CHARGEMENT
// ════════════════════════════════════════════════════════════════
document.addEventListener('DOMContentLoaded', () => {
    const panels = document.querySelectorAll('.dossier-panel');
    if (panels.length > 0) {
        panels.forEach((p, i) => {
            p.style.display = i === 0 ? 'block' : 'none';
        });
    }

    const tabs = document.querySelectorAll('.dossier-tab');
    if (tabs.length > 0) {
        tabs.forEach((t, i) => {
            if (i === 0) t.classList.add('active');
            else t.classList.remove('active');
        });
    }

    document.querySelectorAll('[id^="benef-panels-"]').forEach(container => {
        const panels = container.querySelectorAll('.benef-panel');
        panels.forEach((p, i) => {
            if (i === 0) p.classList.add('active');
            else p.classList.remove('active');
        });
    });

    document.querySelectorAll('[id^="benef-selector-"]').forEach(container => {
        const btns = container.querySelectorAll('.benef-num-btn');
        btns.forEach((b, i) => {
            if (i === 0) b.classList.add('active');
            else b.classList.remove('active');
        });
    });
});
</script>
@endsection