@extends('admin.layout')

@section('content')

<style>
.sync-card {
    background: white;
    border-radius: 12px;
    padding: 20px;
    margin-bottom: 16px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.06);
}
.sync-stat {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 16px;
    margin-bottom: 20px;
}
.sync-stat-item {
    padding: 16px;
    border-radius: 10px;
    border-left: 4px solid;
}
.sync-stat-item h3 { margin: 0; font-size: 28px; }

/* TABLEAU */
.table-wrap {
    width: 100%;
    overflow-x: auto;
}
.sync-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13px;
    min-width: 900px;
}
.sync-table thead th {
    background: #f1f5f9;
    color: #1e3a5f;
    font-size: 11px;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: .4px;
    padding: 10px 12px;
    text-align: left;
    border-bottom: 2px solid #e2e8f0;
    white-space: nowrap;
}
.sync-table tbody td {
    padding: 10px 12px;
    border-bottom: 1px solid #f1f5f9;
    vertical-align: middle;
    color: #334155;
}
.sync-table tbody tr:hover { background: #faf5ff; }
.sync-table tbody tr:last-child td { border-bottom: none; }

.sync-table .td-num {
    width: 46px;
    text-align: center;
}
.num-badge {
    width: 28px;
    height: 28px;
    border-radius: 50%;
    background: #7c3aed;
    color: white;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-weight: 800;
    font-size: 11px;
}
.sync-table .td-check { width: 36px; text-align: center; }
.sync-table .td-nom {
    font-weight: 800;
    text-transform: uppercase;
    color: #1e3a5f;
    white-space: nowrap;
}
.sync-table .td-right { text-align: right; white-space: nowrap; }
.sync-table .td-center { text-align: center; }

.lots-list {
    display: flex;
    flex-wrap: wrap;
    gap: 4px;
}
.lot-badge {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    padding: 2px 8px;
    border-radius: 6px;
    font-size: 10px;
    font-weight: 700;
    background: #f0fdf4;
    color: #15803d;
    border: 1px solid #86efac;
    white-space: nowrap;
}
.lot-badge .sup { color: #64748b; font-weight: 400; }

.sans-lot-badge {
    background: #fef3c7;
    color: #92400e;
    padding: 3px 10px;
    border-radius: 6px;
    font-size: 10px;
    font-weight: 700;
    border: 1px solid #fcd34d;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    white-space: nowrap;
}

.django-user {
    color: #16a34a;
    font-size: 11px;
    white-space: nowrap;
}

.btn-affecter {
    background: #7c3aed;
    color: white;
    border: none;
    padding: 4px 12px;
    border-radius: 6px;
    font-size: 11px;
    font-weight: 700;
    cursor: pointer;
    white-space: nowrap;
}
.btn-affecter:hover { background: #6d28d9; }

.btn-pdf {
    background: #dc2626;
    color: white;
    border: none;
    padding: 8px 16px;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
    white-space: nowrap;
}
.btn-pdf:hover { background: #b91c1c; }

.muted { color: #94a3b8; }

.sync-empty {
    text-align: center;
    color: #94a3b8;
    padding: 20px;
}

/* MODAL */
.modal-overlay {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(0,0,0,0.5);
    z-index: 9998;
}
.modal-box {
    display: none;
    position: fixed;
    top: 50%;
    left: 50%;
    transform: translate(-50%,-50%);
    background: white;
    padding: 24px;
    border-radius: 14px;
    box-shadow: 0 10px 30px rgba(0,0,0,0.2);
    z-index: 9999;
    width: 700px;
    max-width: 95%;
    max-height: 90vh;
    overflow-y: auto;
}

@media(max-width: 768px) {
    .sync-stat { grid-template-columns: 1fr; }
}
</style>

<h2>🔄 Synchronisation Django</h2>

@if($djangoStatus === 'error')
    <div class="alert alert-danger">
        ❌ Connexion à Django impossible : {{ $djangoError }}
    </div>
@else
    <div class="alert alert-success">
        ✅ Connecté à Django —
        {{ $dansDjango->count() + $pasDansDjango->count() }} bénéficiaire(s) analysé(s)
    </div>
@endif

{{-- STATISTIQUES --}}
<div class="sync-stat">
    <div class="sync-stat-item" style="background:#dcfce7;border-color:#16a34a;">
        <h3 style="color:#16a34a;">{{ $dansDjango->count() }}</h3>
        <small>🟢 Déjà dans Django</small>
    </div>
    <div class="sync-stat-item" style="background:#fee2e2;border-color:#dc2626;">
        <h3 style="color:#dc2626;">{{ $pasDansDjango->count() }}</h3>
        <small>🔴 Pas encore dans Django</small>
    </div>
    <div class="sync-stat-item" style="background:#fef3c7;border-color:#f59e0b;">
        <h3 style="color:#f59e0b;font-size:16px;">
            {{ $derniereSync?->imported_at?->format('d/m/Y H:i') ?? 'Jamais' }}
        </h3>
        <small>📅 Dernière synchronisation</small>
    </div>
</div>

{{-- BOUTON D'ENVOI --}}
<div class="sync-card">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
        <div>
            <h5 style="margin:0;">🚀 Envoyer les bénéficiaires non synchronisés</h5>
            <small style="color:#64748b;">
                Les bénéficiaires cochés seront envoyés directement dans Django comme des clients.
            </small>
        </div>
        <button
            onclick="envoyerVersDjango()"
            class="btn btn-success"
            id="btn-envoyer"
            {{ $pasDansDjango->count() === 0 || $djangoStatus === 'error' ? 'disabled' : '' }}>
            📤 Envoyer {{ $pasDansDjango->count() }} bénéficiaire(s) vers Django
        </button>
    </div>
</div>

{{-- EXPORT PDF --}}
<div class="sync-card">
    <form method="GET" action="{{ route('admin.django-sync.pdf') }}"
          class="d-flex justify-content-between align-items-center flex-wrap gap-3">
        <div>
            <h5 style="margin:0;">📄 Télécharger la liste en PDF</h5>
            <small style="color:#64748b;">
                Nom, téléphone, date de création et présence de lots — du plus récent au plus ancien.
            </small>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <select name="lots" class="form-control form-control-sm" style="width:auto;min-width:200px;">
                <option value="tous">Tous (avec et sans lots)</option>
                <option value="avec">Avec lots uniquement</option>
                <option value="sans">Sans lots uniquement</option>
            </select>
            <button type="submit" class="btn-pdf">⬇️ Télécharger le PDF</button>
        </div>
    </form>
</div>

{{-- BÉNÉFICIAIRES NON SYNCHRONISÉS --}}
<div class="sync-card">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h5 style="color:#dc2626;margin:0;">
            🔴 Pas encore dans Django ({{ $pasDansDjango->count() }})
        </h5>
    </div>

    @if($pasDansDjango->count() > 0)
        <div class="table-wrap">
            <table class="sync-table">
                <thead>
                    <tr>
                        <th class="td-check">
                            <input type="checkbox" id="check-all" onchange="toggleTout(this.checked)" checked
                                   title="Tout cocher / décocher">
                        </th>
                        <th class="td-num">#</th>
                        <th>Nom</th>
                        <th>Téléphone</th>
                        <th>Grand site</th>
                        <th>Site</th>
                        <th>TF</th>
                        <th>Lots</th>
                        <th class="td-right">Superficie</th>
                        <th class="td-center">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($pasDansDjango as $index => $item)
                        @php
                            $beneficiaire = $item['beneficiaire'];
                            $aff = $item['affichage'];
                            $sansLot = ($aff['sans_lot'] ?? false) || (($aff['nb_lots'] ?? 0) === 0);
                            $source = $aff['source'] ?? ($sansLot ? 'dossier' : 'lots');
                        @endphp
                        <tr>
                            <td class="td-check">
                                <input type="checkbox" class="beneficiaire-checkbox"
                                       value="{{ $beneficiaire->id }}" checked
                                       onchange="majCheckAll()">
                            </td>
                            <td class="td-num"><span class="num-badge">{{ $index + 1 }}</span></td>
                            <td class="td-nom">{{ mb_strtoupper($beneficiaire->nom, 'UTF-8') }}</td>
                            <td>
                                @if($beneficiaire->telephone)
                                    📞 {{ $beneficiaire->telephone }}
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                            <td>
                                @if($aff['grand_sites']->isNotEmpty())
                                    <strong style="color:#1e3a5f;">{{ $aff['grand_sites']->implode(', ') }}</strong>
                                    @if($sansLot)
                                        <div style="font-size:9px;color:#94a3b8;font-weight:400;">(dossier)</div>
                                    @endif
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                            <td>
                                @if($aff['sites']->isNotEmpty())
                                    {{ $aff['sites']->implode(', ') }}
                                    @if($sansLot)
                                        <div style="font-size:9px;color:#94a3b8;">(dossier)</div>
                                    @endif
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                            <td>
                                @if($aff['tfs']->isNotEmpty())
                                    {{ $aff['tfs']->implode(', ') }}
                                    @if($sansLot)
                                        <div style="font-size:9px;color:#94a3b8;">(dossier)</div>
                                    @endif
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                            <td>
                                @if($sansLot)
                                    <span class="sans-lot-badge">⚠️ Aucun lot affecté</span>
                                @else
                                    <div class="lots-list">
                                        @foreach($aff['lots'] as $lot)
                                            <span class="lot-badge">
                                                📦 Lot {{ $lot['numero'] }}
                                                @if($lot['superficie'])
                                                    <span class="sup">({{ number_format($lot['superficie'], 0, ',', ' ') }} m²)</span>
                                                @endif
                                            </span>
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                            <td class="td-right">
                                @if(!$sansLot)
                                    <strong style="color:#1e3a5f;">{{ number_format($aff['superficie_totale'], 0, ',', ' ') }} m²</strong>
                                    <div style="font-size:10px;color:#64748b;">{{ $aff['nb_lots'] }} lot(s)</div>
                                @else
                                    <strong style="color:#7c3aed;">{{ number_format($aff['superficie_totale'], 0, ',', ' ') }} m²</strong>
                                    <div style="font-size:10px;color:#7c3aed;font-weight:600;">📐 Théorique</div>
                                @endif
                            </td>
                            <td class="td-center">
                                @if($sansLot)
                                    <button class="btn-affecter"
                                            onclick="ouvrirModalAffectation({{ $beneficiaire->id }}, '{{ addslashes($beneficiaire->nom) }}')">
                                        ➕ Affecter des lots
                                    </button>
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="sync-empty">✅ Tous les bénéficiaires sont déjà dans Django</div>
    @endif
</div>

{{-- BÉNÉFICIAIRES DÉJÀ SYNCHRONISÉS --}}
<div class="sync-card">
    <h5 style="color:#16a34a;">🟢 Déjà dans Django ({{ $dansDjango->count() }})</h5>

    @if($dansDjango->count() > 0)
        <div class="table-wrap">
            <table class="sync-table">
                <thead>
                    <tr>
                        <th class="td-num">#</th>
                        <th>Nom</th>
                        <th>Téléphone</th>
                        <th>Grand site</th>
                        <th>Site</th>
                        <th>TF</th>
                        <th>Compte Django</th>
                        <th>Lots</th>
                        <th class="td-right">Superficie</th>
                        <th class="td-center">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($dansDjango as $index => $item)
                        @php
                            $beneficiaire = $item['beneficiaire'];
                            $aff = $item['affichage'];
                            $sansLot = ($aff['sans_lot'] ?? false) || (($aff['nb_lots'] ?? 0) === 0);
                        @endphp
                        <tr>
                            <td class="td-num"><span class="num-badge">{{ $index + 1 }}</span></td>
                            <td class="td-nom">{{ mb_strtoupper($beneficiaire->nom, 'UTF-8') }}</td>
                            <td>
                                @if($beneficiaire->telephone)
                                    📞 {{ $beneficiaire->telephone }}
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                            <td>
                                @if($aff['grand_sites']->isNotEmpty())
                                    <strong style="color:#1e3a5f;">{{ $aff['grand_sites']->implode(', ') }}</strong>
                                    @if($sansLot)
                                        <div style="font-size:9px;color:#94a3b8;font-weight:400;">(dossier)</div>
                                    @endif
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                            <td>
                                @if($aff['sites']->isNotEmpty())
                                    {{ $aff['sites']->implode(', ') }}
                                    @if($sansLot)
                                        <div style="font-size:9px;color:#94a3b8;">(dossier)</div>
                                    @endif
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                            <td>
                                @if($aff['tfs']->isNotEmpty())
                                    {{ $aff['tfs']->implode(', ') }}
                                    @if($sansLot)
                                        <div style="font-size:9px;color:#94a3b8;">(dossier)</div>
                                    @endif
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                            <td>
                                <code class="django-user">
                                    🔗 {{ mb_strtoupper($item['django_username'], 'UTF-8') }}
                                </code>
                            </td>
                            <td>
                                @if($sansLot)
                                    <span class="sans-lot-badge">⚠️ Aucun lot affecté</span>
                                @else
                                    <div class="lots-list">
                                        @foreach($aff['lots'] as $lot)
                                            <span class="lot-badge">
                                                📦 Lot {{ $lot['numero'] }}
                                                @if($lot['superficie'])
                                                    <span class="sup">({{ number_format($lot['superficie'], 0, ',', ' ') }} m²)</span>
                                                @endif
                                            </span>
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                            <td class="td-right">
                                @if(!$sansLot)
                                    <strong style="color:#1e3a5f;">{{ number_format($aff['superficie_totale'], 0, ',', ' ') }} m²</strong>
                                    <div style="font-size:10px;color:#64748b;">{{ $aff['nb_lots'] }} lot(s)</div>
                                @else
                                    <strong style="color:#7c3aed;">{{ number_format($aff['superficie_totale'], 0, ',', ' ') }} m²</strong>
                                    <div style="font-size:10px;color:#7c3aed;font-weight:600;">📐 Théorique</div>
                                @endif
                            </td>
                            <td class="td-center">
                                @if($sansLot)
                                    <button class="btn-affecter"
                                            onclick="ouvrirModalAffectation({{ $beneficiaire->id }}, '{{ addslashes($beneficiaire->nom) }}')">
                                        ➕ Affecter des lots
                                    </button>
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="sync-empty">Aucun bénéficiaire dans Django</div>
    @endif
</div>

{{-- ═══════════════════════════════════════════════════════════ --}}
{{-- MODAL D'AFFECTATION DE LOTS                                 --}}
{{-- ═══════════════════════════════════════════════════════════ --}}
<div class="modal-overlay" id="modalAffectationOverlay" onclick="fermerModalAffectation()"></div>
<div class="modal-box" id="modalAffectation">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 style="color:#7c3aed;font-weight:800;margin:0;">
            ➕ Affecter des lots à <span id="modalBenefNom"></span>
        </h5>
        <button onclick="fermerModalAffectation()"
                style="background:none;border:none;font-size:20px;cursor:pointer;">✕</button>
    </div>

    <input type="hidden" id="modalBenefId">

    <div class="row g-2">
        <div class="col-md-6">
            <label style="font-size:11px;font-weight:700;color:#64748b;">🏢 Grand Site</label>
            <select class="form-control form-control-sm" id="modalGrandSite"
                    onchange="chargerSites(this.value)">
                <option value="">-- Choisir --</option>
            </select>
        </div>
        <div class="col-md-6">
            <label style="font-size:11px;font-weight:700;color:#64748b;">📍 Site</label>
            <select class="form-control form-control-sm" id="modalSite"
                    onchange="chargerTfs(this.value)">
                <option value="">-- Choisir --</option>
            </select>
        </div>
        <div class="col-md-6">
            <label style="font-size:11px;font-weight:700;color:#64748b;">📄 TF</label>
            <select class="form-control form-control-sm" id="modalTf"
                    onchange="chargerBlocs(this.value)">
                <option value="">-- Choisir --</option>
            </select>
        </div>
        <div class="col-md-6">
            <label style="font-size:11px;font-weight:700;color:#64748b;">🏗️ Bloc</label>
            <select class="form-control form-control-sm" id="modalBloc"
                    onchange="chargerLots(this.value)">
                <option value="">-- Choisir --</option>
            </select>
        </div>
        <div class="col-md-6">
            <label style="font-size:11px;font-weight:700;color:#64748b;">📅 Date d'affectation</label>
            <input type="date" class="form-control form-control-sm" id="modalDate"
                   value="{{ now()->format('Y-m-d') }}">
        </div>
        <div class="col-md-6">
            <label style="font-size:11px;font-weight:700;color:#64748b;">📝 Notes</label>
            <input type="text" class="form-control form-control-sm" id="modalNotes"
                   placeholder="Optionnel">
        </div>
    </div>

    <div style="margin-top:14px;">
        <div style="font-size:11px;font-weight:700;color:#64748b;margin-bottom:6px;">
            📦 Lots disponibles
        </div>
        <div id="modalLotsContainer"
             style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;
                    padding:10px;min-height:80px;max-height:250px;overflow-y:auto;">
            <div style="color:#94a3b8;font-size:11px;text-align:center;padding:20px;">
                ℹ️ Sélectionnez un Bloc pour voir les lots disponibles
            </div>
        </div>
    </div>

    <div class="d-flex justify-content-between align-items-center mt-3">
        <span style="font-size:11px;color:#64748b;" id="modalCountLots">0 lot(s) sélectionné(s)</span>
        <div class="d-flex gap-2">
            <button onclick="fermerModalAffectation()" class="btn btn-light btn-sm">Annuler</button>
            <button onclick="validerAffectation()" class="btn btn-sm"
                    style="background:#7c3aed;color:white;font-weight:700;"
                    id="btnValiderAffectation" disabled>
                ✅ Affecter les lots
            </button>
        </div>
    </div>
</div>

<script>
const CSRF      = @json(csrf_token());
const URL_ENVOI = @json(route('admin.django-sync.envoyer'));
const URL_API = {
    grandSites: @json(route('admin.django-sync.api.grand-sites')),
    sites:      @json(route('admin.django-sync.api.sites', ['grandSite' => '__ID__'])),
    tfs:        @json(route('admin.django-sync.api.tfs', ['site' => '__ID__'])),
    blocs:      @json(route('admin.django-sync.api.blocs', ['tf' => '__ID__'])),
    lots:       @json(route('admin.django-sync.api.lots', ['bloc' => '__ID__'])),
    affecter:   @json(route('admin.django-sync.affecter', ['beneficiaire' => '__ID__'])),
};

let lotsSelectionnes = new Set();

// ═══════════════════════════════════════════════════════════════
// TOGGLE CHECKBOX
// ═══════════════════════════════════════════════════════════════
function toggleTout(etat) {
    document.querySelectorAll('.beneficiaire-checkbox').forEach(cb => cb.checked = etat);
}

function majCheckAll() {
    const checkboxes = document.querySelectorAll('.beneficiaire-checkbox');
    const master = document.getElementById('check-all');
    if (!master) return;
    master.checked = Array.from(checkboxes).every(cb => cb.checked);
}

// ═══════════════════════════════════════════════════════════════
// SYNCHRONISATION VERS DJANGO
// ═══════════════════════════════════════════════════════════════
function envoyerVersDjango() {
    const checked = document.querySelectorAll('.beneficiaire-checkbox:checked');
    if (checked.length === 0) {
        alert('⚠️ Aucun bénéficiaire sélectionné');
        return;
    }
    const ids = Array.from(checked).map(cb => parseInt(cb.value));
    if (!confirm(`Envoyer ${ids.length} bénéficiaire(s) vers Django ?`)) return;

    const btn = document.getElementById('btn-envoyer');
    btn.disabled = true;
    btn.textContent = '⏳ Envoi en cours...';

    fetch(URL_ENVOI, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': CSRF,
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: JSON.stringify({ beneficiaire_ids: ids })
    })
    .then(async response => {
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || data.message || 'Erreur');
        return data;
    })
    .then(data => {
        if (data.success) {
            let message = '✅ ' + data.message;
            if (data.errors && data.errors.length > 0) {
                message += '\n\n⚠️ Erreurs :\n' + data.errors.join('\n');
            }
            alert(message);
            location.reload();
        } else {
            alert('❌ ' + (data.error || 'Erreur'));
            btn.disabled = false;
            btn.textContent = '📤 Envoyer';
        }
    })
    .catch(error => {
        alert('❌ ' + error.message);
        btn.disabled = false;
        btn.textContent = '📤 Envoyer';
    });
}

// ═══════════════════════════════════════════════════════════════
// MODAL D'AFFECTATION
// ═══════════════════════════════════════════════════════════════
function ouvrirModalAffectation(benefId, benefNom) {
    document.getElementById('modalBenefId').value  = benefId;
    document.getElementById('modalBenefNom').textContent = benefNom;
    document.getElementById('modalGrandSite').innerHTML = '<option value="">-- Choisir --</option>';
    document.getElementById('modalSite').innerHTML = '<option value="">-- Choisir --</option>';
    document.getElementById('modalTf').innerHTML = '<option value="">-- Choisir --</option>';
    document.getElementById('modalBloc').innerHTML = '<option value="">-- Choisir --</option>';
    document.getElementById('modalLotsContainer').innerHTML =
        '<div style="color:#94a3b8;font-size:11px;text-align:center;padding:20px;">ℹ️ Sélectionnez un Bloc pour voir les lots disponibles</div>';
    document.getElementById('modalNotes').value = '';
    document.getElementById('modalDate').value = new Date().toISOString().split('T')[0];
    lotsSelectionnes.clear();
    mettreAJourCompteur();

    document.getElementById('modalAffectationOverlay').style.display = 'block';
    document.getElementById('modalAffectation').style.display = 'block';

    fetch(URL_API.grandSites)
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                const sel = document.getElementById('modalGrandSite');
                data.grandSites.forEach(gs => {
                    sel.innerHTML += `<option value="${gs.id}">${gs.nom}</option>`;
                });
            }
        });
}

function fermerModalAffectation() {
    document.getElementById('modalAffectationOverlay').style.display = 'none';
    document.getElementById('modalAffectation').style.display = 'none';
}

function chargerSites(gsId) {
    const sel = document.getElementById('modalSite');
    sel.innerHTML = '<option value="">-- Choisir --</option>';
    document.getElementById('modalTf').innerHTML = '<option value="">-- Choisir --</option>';
    document.getElementById('modalBloc').innerHTML = '<option value="">-- Choisir --</option>';
    document.getElementById('modalLotsContainer').innerHTML = '';
    if (!gsId) return;

    fetch(URL_API.sites.replace('__ID__', gsId))
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                data.sites.forEach(s => {
                    sel.innerHTML += `<option value="${s.id}">${s.name}</option>`;
                });
            }
        });
}

function chargerTfs(siteId) {
    const sel = document.getElementById('modalTf');
    sel.innerHTML = '<option value="">-- Choisir --</option>';
    document.getElementById('modalBloc').innerHTML = '<option value="">-- Choisir --</option>';
    document.getElementById('modalLotsContainer').innerHTML = '';
    if (!siteId) return;

    fetch(URL_API.tfs.replace('__ID__', siteId))
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                data.tfs.forEach(t => {
                    sel.innerHTML += `<option value="${t.id}">${t.title}</option>`;
                });
            }
        });
}

function chargerBlocs(tfId) {
    const sel = document.getElementById('modalBloc');
    sel.innerHTML = '<option value="">-- Choisir --</option>';
    document.getElementById('modalLotsContainer').innerHTML = '';
    if (!tfId) return;

    fetch(URL_API.blocs.replace('__ID__', tfId))
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                data.blocs.forEach(b => {
                    sel.innerHTML += `<option value="${b.id}">Bloc ${b.code}</option>`;
                });
            }
        });
}

function chargerLots(blocId) {
    const container = document.getElementById('modalLotsContainer');
    container.innerHTML = '<div style="color:#94a3b8;font-size:11px;text-align:center;padding:20px;">⏳ Chargement...</div>';
    lotsSelectionnes.clear();
    mettreAJourCompteur();

    if (!blocId) {
        container.innerHTML = '<div style="color:#94a3b8;font-size:11px;text-align:center;padding:20px;">ℹ️ Sélectionnez un Bloc</div>';
        return;
    }

    fetch(URL_API.lots.replace('__ID__', blocId))
        .then(r => r.json())
        .then(data => {
            if (!data.success || !data.lots.length) {
                container.innerHTML = '<div style="color:#94a3b8;font-size:11px;text-align:center;padding:20px;">Aucun lot disponible</div>';
                return;
            }
            let html = '<div style="display:flex;flex-wrap:wrap;gap:6px;">';
            data.lots.forEach(lot => {
                html += `
                    <label style="display:inline-flex;align-items:center;gap:5px;
                                  background:white;border:2px solid #e2e8f0;
                                  border-radius:6px;padding:5px 10px;cursor:pointer;
                                  font-size:11px;font-weight:600;color:#1e3a5f;"
                           id="modal-lot-${lot.id}">
                        <input type="checkbox" value="${lot.id}"
                               style="width:14px;height:14px;"
                               onchange="toggleLot(${lot.id}, this)">
                        📦 Lot ${lot.numero}
                        ${lot.superficie ? `<span style="color:#64748b;font-weight:400;">(${parseInt(lot.superficie).toLocaleString('fr-FR')} m²)</span>` : ''}
                    </label>
                `;
            });
            html += '</div>';
            container.innerHTML = html;
        });
}

function toggleLot(lotId, checkbox) {
    if (checkbox.checked) {
        lotsSelectionnes.add(lotId);
    } else {
        lotsSelectionnes.delete(lotId);
    }
    const label = document.getElementById('modal-lot-' + lotId);
    if (label) {
        label.style.background = checkbox.checked ? '#ede9fe' : 'white';
        label.style.borderColor = checkbox.checked ? '#7c3aed' : '#e2e8f0';
    }
    mettreAJourCompteur();
}

function mettreAJourCompteur() {
    document.getElementById('modalCountLots').textContent =
        lotsSelectionnes.size + ' lot(s) sélectionné(s)';
    document.getElementById('btnValiderAffectation').disabled = lotsSelectionnes.size === 0;
}

function validerAffectation() {
    const benefId = document.getElementById('modalBenefId').value;
    const date    = document.getElementById('modalDate').value;
    const notes   = document.getElementById('modalNotes').value;

    if (!date) {
        alert('⚠️ La date est obligatoire');
        return;
    }
    if (lotsSelectionnes.size === 0) {
        alert('⚠️ Sélectionnez au moins un lot');
        return;
    }

    const btn = document.getElementById('btnValiderAffectation');
    btn.disabled = true;
    btn.textContent = '⏳ Enregistrement...';

    fetch(URL_API.affecter.replace('__ID__', benefId), {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': CSRF,
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: JSON.stringify({
            lot_ids: Array.from(lotsSelectionnes),
            date_affectation: date,
            notes: notes
        })
    })
    .then(async r => {
        const data = await r.json();
        if (!r.ok) throw new Error(data.message || 'Erreur');
        return data;
    })
    .then(data => {
        if (data.success) {
            alert('✅ ' + data.message);
            fermerModalAffectation();
            location.reload();
        } else {
            alert('❌ ' + (data.message || 'Erreur'));
            btn.disabled = false;
            btn.textContent = '✅ Affecter les lots';
        }
    })
    .catch(err => {
        alert('❌ ' + err.message);
        btn.disabled = false;
        btn.textContent = '✅ Affecter les lots';
    });
}
</script>

@endsection