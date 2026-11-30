@extends('admin.layout')
@section('content')

<style>
.modal-overlay { display:none; position:fixed; inset:0; background:rgba(0,0,0,0.4); z-index:9998; }
.modal-box { display:none; position:fixed; top:50%; left:50%; transform:translate(-50%,-50%); background:white; padding:24px; border-radius:14px; box-shadow:0 10px 30px rgba(0,0,0,0.2); z-index:9999; width:480px; max-height:90vh; overflow-y:auto; }
.badge-agence { display:inline-block; padding:3px 10px; border-radius:10px; font-size:11px; font-weight:700; background:#e0e7ff; color:#3730a3; }
</style>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2 style="color:#1e3a5f;font-weight:800;">🏢 Gestion des Agences</h2>
    <button onclick="openModal('addModal')" class="btn btn-primary">+ Nouvelle agence</button>
</div>

@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
@endif
@if(session('error'))
    <div class="alert alert-danger alert-dismissible fade show">{{ session('error') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
@endif

{{-- Barre de recherche --}}
<form method="GET" class="mb-3 d-flex gap-2">
    <input type="text" name="q" value="{{ request('q') }}" class="form-control" placeholder="Rechercher par nom, code ou ville…" style="max-width:320px;">
    <button class="btn btn-outline-secondary">🔍 Rechercher</button>
    @if(request('q'))
        <a href="{{ route('admin.agences.index') }}" class="btn btn-light">✕ Réinitialiser</a>
    @endif
</form>

<div class="card p-0 overflow-hidden">
<table class="table table-hover table-bordered mb-0" style="font-size:13px;">
    <thead class="table-dark">
        <tr>
            <th>Nom</th>
            <th>Code</th>
            <th>Ville</th>
            <th>Téléphone</th>
            <th>Utilisateurs</th>
            <th>Statut</th>
            <th>ACTIONS</th>
        </tr>
    </thead>
    <tbody>
    @forelse($agences as $agence)
        <tr>
            <td><strong>{{ $agence->nom }}</strong></td>
            <td><span class="badge-agence">{{ $agence->code }}</span></td>
            <td>{{ $agence->ville ?? '—' }}</td>
            <td>{{ $agence->telephone ?? '—' }}</td>
            <td>
                <span class="badge bg-info" style="font-size:11px;">
                    {{ $agence->users_count }} utilisateur(s)
                </span>
            </td>
            <td>
                <span style="font-size:11px;padding:2px 8px;border-radius:8px;font-weight:600;background:{{ $agence->actif?'#dcfce7':'#fee2e2'}};color:{{ $agence->actif?'#15803d':'#b91c1c'}};">
                    {{ $agence->actif ? '✅ Active' : '🚫 Inactive' }}
                </span>
            </td>
            <td>
                <div class="d-flex gap-1">
                    <button onclick="openEditModal({{ $agence->id }}, '{{ addslashes($agence->nom) }}', '{{ $agence->code }}', '{{ addslashes($agence->ville ?? '') }}', '{{ addslashes($agence->telephone ?? '') }}', {{ $agence->actif ? 'true' : 'false' }})"
                            class="btn btn-warning btn-sm" style="font-size:10px;">✏️</button>

                    <form action="{{ route('agences.toggle', $agence->id) }}" method="POST" style="display:inline">
                        @csrf
                        <button class="btn btn-sm {{ $agence->actif ? 'btn-outline-danger' : 'btn-outline-success' }}"
                                style="font-size:10px;" title="{{ $agence->actif ? 'Désactiver' : 'Activer' }}">
                            {{ $agence->actif ? '🚫' : '✅' }}
                        </button>
                    </form>

                    <form action="{{ route('agences.destroy', $agence->id) }}" method="POST" style="display:inline"
                          onsubmit="return confirm('Supprimer cette agence ?')">
                        @csrf @method('DELETE')
                        <button class="btn btn-outline-danger btn-sm" style="font-size:10px;">🗑</button>
                    </form>
                </div>
            </td>
        </tr>
    @empty
        <tr><td colspan="7" class="text-center text-muted py-4">Aucune agence</td></tr>
    @endforelse
    </tbody>
</table>
</div>

{{-- MODAL AJOUT --}}
<div class="modal-overlay" id="overlayAdd" onclick="closeAll()"></div>
<div class="modal-box" id="addModal">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h5 style="color:#1e3a5f;font-weight:800;">🏢 Nouvelle agence</h5>
        <button onclick="closeAll()" style="background:none;border:none;font-size:18px;cursor:pointer;">✕</button>
    </div>
    <form method="POST" action="{{ route('agences.store') }}">
        @csrf
        <div class="row g-3">
            <div class="col-12">
                <label class="form-label fw-semibold">Nom de l'agence <span class="text-danger">*</span></label>
                <input type="text" name="nom" class="form-control" required placeholder="Ex: Agence Douala">
            </div>
            <div class="col-md-6">
                <label class="form-label fw-semibold">Code <span class="text-danger">*</span></label>
                <input type="text" name="code" class="form-control" required placeholder="Ex: AG-DLA" style="text-transform:uppercase;">
                <div style="font-size:11px;color:#64748b;margin-top:4px;">💡 Code unique (sera mis en majuscules)</div>
            </div>
            <div class="col-md-6">
                <label class="form-label fw-semibold">Ville</label>
                <input type="text" name="ville" class="form-control" placeholder="Ex: Douala">
            </div>
            <div class="col-12">
                <label class="form-label fw-semibold">Téléphone</label>
                <input type="text" name="telephone" class="form-control" placeholder="Ex: +237 6 99 99 99 99">
            </div>
            <div class="col-12">
                <div class="form-check">
                    <input type="checkbox" name="actif" value="1" id="add_actif" class="form-check-input" checked>
                    <label for="add_actif" class="form-check-label">Agence active</label>
                </div>
            </div>
        </div>
        <div class="d-flex justify-content-end gap-2 mt-4">
            <button type="button" onclick="closeAll()" class="btn btn-light">Annuler</button>
            <button type="submit" class="btn btn-primary">💾 Créer</button>
        </div>
    </form>
</div>

{{-- MODAL MODIFICATION --}}
<div class="modal-overlay" id="overlayEdit" onclick="closeAll()"></div>
<div class="modal-box" id="editModal">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h5 style="color:#1e3a5f;font-weight:800;">✏️ Modifier l'agence</h5>
        <button onclick="closeAll()" style="background:none;border:none;font-size:18px;cursor:pointer;">✕</button>
    </div>
    <form id="editForm" method="POST" action="">
        @csrf @method('PUT')
        <div class="row g-3">
            <div class="col-12">
                <label class="form-label fw-semibold">Nom de l'agence</label>
                <input type="text" name="nom" class="form-control" id="edit_nom" required>
            </div>
            <div class="col-md-6">
                <label class="form-label fw-semibold">Code</label>
                <input type="text" name="code" class="form-control" id="edit_code" required style="text-transform:uppercase;">
            </div>
            <div class="col-md-6">
                <label class="form-label fw-semibold">Ville</label>
                <input type="text" name="ville" class="form-control" id="edit_ville">
            </div>
            <div class="col-12">
                <label class="form-label fw-semibold">Téléphone</label>
                <input type="text" name="telephone" class="form-control" id="edit_telephone">
            </div>
            <div class="col-12">
                <div class="form-check">
                    <input type="checkbox" name="actif" value="1" id="edit_actif" class="form-check-input">
                    <label for="edit_actif" class="form-check-label">Agence active</label>
                </div>
            </div>
        </div>
        <div class="d-flex justify-content-end gap-2 mt-4">
            <button type="button" onclick="closeAll()" class="btn btn-light">Annuler</button>
            <button type="submit" class="btn btn-warning">💾 Mettre à jour</button>
        </div>
    </form>
</div>

@endsection
@section('scripts')
<script>
function openModal(id) {
    document.getElementById('overlayAdd').style.display = 'block';
    document.getElementById(id).style.display = 'block';
}
function closeAll() {
    document.getElementById('overlayAdd').style.display = 'none';
    document.getElementById('overlayEdit').style.display = 'none';
    document.getElementById('addModal').style.display = 'none';
    document.getElementById('editModal').style.display = 'none';
}
function openEditModal(id, nom, code, ville, telephone, actif) {
    document.getElementById('editForm').action = `/admin/agences/${id}`;
    document.getElementById('edit_nom').value = nom;
    document.getElementById('edit_code').value = code;
    document.getElementById('edit_ville').value = ville || '';
    document.getElementById('edit_telephone').value = telephone || '';
    document.getElementById('edit_actif').checked = actif;
    document.getElementById('overlayEdit').style.display = 'block';
    document.getElementById('editModal').style.display   = 'block';
}
</script>
@endsection