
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

.sync-stat-item h3 {
    margin: 0;
    font-size: 28px;
}

.client-row {
    display: flex;
    align-items: center;
    padding: 8px 12px;
    border-bottom: 1px solid #f1f5f9;
    font-size: 13px;
    gap: 10px;
}

.client-row:last-child {
    border-bottom: none;
}

.client-row strong {
    flex: 1;
    text-transform: uppercase;
}

.sync-empty {
    text-align: center;
    color: #94a3b8;
    padding: 20px;
}

@media(max-width: 768px) {
    .sync-stat {
        grid-template-columns: 1fr;
    }

    .client-row {
        flex-wrap: wrap;
    }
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
        {{ $dansDjango->count() + $pasDansDjango->count() }}
        bénéficiaire(s) analysé(s)
    </div>

@endif


{{-- STATISTIQUES --}}

<div class="sync-stat">

    <div class="sync-stat-item"
         style="background:#dcfce7;border-color:#16a34a;">

        <h3 style="color:#16a34a;">
            {{ $dansDjango->count() }}
        </h3>

        <small>🟢 Déjà dans Django</small>

    </div>


    <div class="sync-stat-item"
         style="background:#fee2e2;border-color:#dc2626;">

        <h3 style="color:#dc2626;">
            {{ $pasDansDjango->count() }}
        </h3>

        <small>🔴 Pas encore dans Django</small>

    </div>


    <div class="sync-stat-item"
         style="background:#fef3c7;border-color:#f59e0b;">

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

            <h5 style="margin:0;">
                🚀 Envoyer les bénéficiaires non synchronisés
            </h5>

            <small style="color:#64748b;">
                Les bénéficiaires cochés seront envoyés directement dans Django
                comme des clients.
            </small>

        </div>

        <button
            onclick="envoyerVersDjango()"
            class="btn btn-success"
            id="btn-envoyer"
            {{ $pasDansDjango->count() === 0 || $djangoStatus === 'error' ? 'disabled' : '' }}>

            📤 Envoyer {{ $pasDansDjango->count() }}
            bénéficiaire(s) vers Django

        </button>

    </div>

</div>


{{-- BÉNÉFICIAIRES NON SYNCHRONISÉS --}}

<div class="sync-card">

    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">

        <h5 style="color:#dc2626;margin:0;">
            🔴 Pas encore dans Django ({{ $pasDansDjango->count() }})
        </h5>

        @if($pasDansDjango->count() > 0)

            <button
                class="btn btn-sm btn-outline-secondary"
                onclick="toggleTout()">

                ☑ Tout cocher / décocher

            </button>

        @endif

    </div>


    @forelse($pasDansDjango as $item)

        @php
            $beneficiaire = $item['beneficiaire'];
        @endphp

        <div class="client-row">

            <input
                type="checkbox"
                class="beneficiaire-checkbox"
                value="{{ $beneficiaire->id }}"
                checked
            >

            <strong>
                {{ mb_strtoupper($beneficiaire->nom, 'UTF-8') }}
            </strong>

            <span style="color:#64748b;">
                {{ $beneficiaire->telephone }}
            </span>

            <span style="color:#7c3aed;">
                {{ $beneficiaire->dossier ? '1 dossier' : '0 dossier' }}
            </span>

        </div>

    @empty

        <div class="sync-empty">
            ✅ Tous les bénéficiaires sont déjà dans Django
        </div>

    @endforelse

</div>


{{-- BÉNÉFICIAIRES DÉJÀ SYNCHRONISÉS --}}

<div class="sync-card">

    <h5 style="color:#16a34a;">
        🟢 Déjà dans Django ({{ $dansDjango->count() }})
    </h5>

    @forelse($dansDjango as $item)

        @php
            $beneficiaire = $item['beneficiaire'];
        @endphp

        <div class="client-row">

            <strong>
                {{ mb_strtoupper($beneficiaire->nom, 'UTF-8') }}
            </strong>

            <span style="color:#64748b;">
                {{ $beneficiaire->telephone }}
            </span>

            <code style="color:#16a34a;font-size:11px;">
                {{ mb_strtoupper($item['django_username'], 'UTF-8') }}
            </code>

        </div>

    @empty

        <div class="sync-empty">
            Aucun bénéficiaire dans Django
        </div>

    @endforelse

</div>


<script>

const CSRF = @json(csrf_token());
const URL_ENVOI = @json(route('admin.django-sync.envoyer'));


/**
 * Tout cocher / décocher.
 */
function toggleTout() {

    const checkboxes = document.querySelectorAll(
        '.beneficiaire-checkbox'
    );

    const allChecked = Array.from(checkboxes)
        .every(cb => cb.checked);

    checkboxes.forEach(cb => {
        cb.checked = !allChecked;
    });
}


/**
 * Envoi des bénéficiaires sélectionnés vers Django.
 */
function envoyerVersDjango() {

    const checked = document.querySelectorAll(
        '.beneficiaire-checkbox:checked'
    );

    if (checked.length === 0) {
        alert('⚠️ Aucun bénéficiaire sélectionné');
        return;
    }

    const ids = Array.from(checked).map(cb => {
        return parseInt(cb.value);
    });

    if (!confirm(
        `Envoyer ${ids.length} bénéficiaire(s) vers Django ?`
    )) {
        return;
    }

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

        body: JSON.stringify({
            beneficiaire_ids: ids
        })

    })

    .then(async response => {

        const data = await response.json();

        if (!response.ok) {
            throw new Error(
                data.error ||
                data.message ||
                'Une erreur est survenue.'
            );
        }

        return data;

    })

    .then(data => {

        if (data.success) {

            let message = '✅ ' + data.message;

            if (data.errors && data.errors.length > 0) {
                message += '\n\n⚠️ Certaines erreurs sont survenues :\n';
                message += data.errors.join('\n');
            }

            alert(message);

            location.reload();

        } else {

            alert('❌ ' + (data.error || 'Erreur de synchronisation'));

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

</script>

@endsection
