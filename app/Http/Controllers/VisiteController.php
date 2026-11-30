<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Visite;
use App\Models\Visiteur;
use App\Models\GrandSite;
use App\Models\Site;
use App\Models\Client;
use App\Models\DossierClient;
use Barryvdh\DomPDF\Facade\Pdf;

class VisiteController extends Controller
{
    /**
     * Filtre les visites selon l'agence de l'utilisateur.
     *
     * Un utilisateur ordinaire ne voit que les visites
     * liées aux dossiers de son agence.
     *
     * Un utilisateur global voit toutes les visites.
     */
    private function appliquerFiltreAgence($query)
    {
        $user = auth()->user();

        if (!$user) {
            abort(403, 'Accès non autorisé.');
        }

        if ($user->aAccesGlobal()) {
            return $query;
        }

        if (!$user->agence_id) {
            abort(403, 'Votre compte n’est associé à aucune agence.');
        }

        return $query->whereHas('dossierClient', function ($q) use ($user) {
            $q->where('agence_id', $user->agence_id);
        });
    }

    /**
     * Vérifie qu'un dossier appartient à l'agence de l'utilisateur.
     */
    private function verifierAccesDossier(DossierClient $dossier): void
    {
        $user = auth()->user();

        if (!$user) {
            abort(403);
        }

        if ($user->aAccesGlobal()) {
            return;
        }

        if (
            !$user->agence_id ||
            (int) $dossier->agence_id !== (int) $user->agence_id
        ) {
            abort(403, 'Vous ne pouvez pas utiliser ce dossier.');
        }
    }

    /**
     * INDEX
     */
    public function index(Request $request)
    {
        $query = $this->appliquerFiltreAgence(
            Visite::with([
                'visiteur',
                'client',
                'dossierClient',
                'grandSite',
                'site',
                'paiement',
                'bon'
            ])
        );

        if ($request->filled('nom')) {
            $query->whereHas('visiteur', function ($q) use ($request) {
                $q->where(function ($sub) use ($request) {
                    $sub->where('nom', 'LIKE', "%{$request->nom}%")
                        ->orWhere('numero', 'LIKE', "%{$request->nom}%");
                });
            });
        }

        if ($request->filled('type_personne')) {
            $query->where('type_personne', $request->type_personne);
        }

        if ($request->filled('objet')) {
            $query->where('objet', $request->objet);
        }

        if ($request->filled('grand_site_id')) {
            $query->where('grand_site_id', $request->grand_site_id);
        }

        if ($request->filled('site_id')) {
            $query->where('site_id', $request->site_id);
        }

        if ($request->filled('date_debut')) {
            $query->where('date_visite', '>=', $request->date_debut);
        }

        if ($request->filled('date_fin')) {
            $query->where('date_visite', '<=', $request->date_fin);
        }

        if ($request->filled('mois')) {
            $query->whereMonth(
                'date_visite',
                date('m', strtotime($request->mois . '-01'))
            )->whereYear(
                'date_visite',
                date('Y', strtotime($request->mois . '-01'))
            );
        }

        // Filtre du nombre de visites par visiteur,
        // uniquement dans les dossiers de l'agence.
        if ($request->filled('nb_min') || $request->filled('nb_max')) {

            $nbMin = $request->nb_min ?? 1;
            $nbMax = $request->nb_max ?? 99999;

            $visiteurIds = $this->appliquerFiltreAgence(
                Visite::selectRaw('visiteur_id, COUNT(*) as total')
            )
                ->groupBy('visiteur_id')
                ->havingRaw(
                    'COUNT(*) >= ? AND COUNT(*) <= ?',
                    [$nbMin, $nbMax]
                )
                ->pluck('visiteur_id');

            $query->whereIn('visiteur_id', $visiteurIds);
        }

        $colonnesDisponibles = [
            'date_visite'   => 'Date',
            'nom'           => 'Nom',
            'numero'        => 'Numéro',
            'type_personne' => 'Type',
            'objet'         => 'Objet',
            'motif'         => 'Motif',
            'heure_arrivee' => 'Arrivée',
            'heure_depart'  => 'Départ',
            'grand_site'    => 'Grand Site',
            'site'          => 'Site',
            'note'          => 'Note',
            'nb_visites'    => 'Nb visites',
            'bon'           => 'Bon N°',
        ];

        $colonnesChoisies = $request->colonnes
            ?? array_keys($colonnesDisponibles);

        $comptageVisites = $this->appliquerFiltreAgence(
            Visite::selectRaw('visiteur_id, COUNT(*) as total')
        )
            ->groupBy('visiteur_id')
            ->pluck('total', 'visiteur_id');

        $visites = $query
            ->orderBy('created_at', 'desc')
            ->paginate(50);

        $grandsites = GrandSite::orderBy('nom')->get();
        $sites = Site::orderBy('name')->get();

        return view('admin.visites.index', compact(
            'visites',
            'grandsites',
            'sites',
            'colonnesDisponibles',
            'colonnesChoisies',
            'comptageVisites'
        ));
    }

    /**
     * CREATION
     */
    public function store(Request $request)
    {
        $request->validate([
            'visiteur_id'      => 'nullable|exists:visiteurs,id',
            'dossier_client_id' => 'nullable|exists:dossiers_clients,id',
            'nom'              => 'required_without:visiteur_id|string',
            'numero'           => 'nullable|string',
            'type_personne'    => 'required|in:' . implode(',', array_keys(Visite::TYPES_PERSONNE)),
            'objet'            => 'required|in:' . implode(',', Visite::codesObjets()),
            'motif'             => 'nullable|string|max:500',
            'date_visite'      => 'required|date',
            'heure_arrivee'    => 'nullable',
            'heure_depart'     => 'nullable',
            'grand_site_id'    => 'nullable|exists:grand_sites,id',
            'site_id'          => 'nullable|exists:sites,id',
            'note'             => 'nullable|string',
            'client_id'        => 'nullable|exists:clients,id',
        ]);

        $user = auth()->user();

        if (!$user->aAccesGlobal() && !$user->agence_id) {
            return response()->json([
                'success' => false,
                'message' => 'Votre compte n’est associé à aucune agence.',
            ], 403);
        }

        // Le dossier est obligatoire pour un utilisateur ordinaire.
        if (!$user->aAccesGlobal() && !$request->filled('dossier_client_id')) {
            return response()->json([
                'success' => false,
                'message' => 'Veuillez sélectionner un dossier client.',
            ], 422);
        }

        $dossier = null;

        if ($request->filled('dossier_client_id')) {
            $dossier = DossierClient::findOrFail($request->dossier_client_id);

            $this->verifierAccesDossier($dossier);

            // Vérifie la cohérence entre le client et le dossier.
            if (
                $request->filled('client_id') &&
                $dossier->client_id &&
                (int) $request->client_id !== (int) $dossier->client_id
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'Le client sélectionné ne correspond pas au dossier.',
                ], 422);
            }
        }

        if (
            Visite::where('visiteur_id', $request->visiteur_id)
                ->when(!$request->filled('visiteur_id'), function ($q) {
                    $q->whereRaw('1 = 0');
                })
                ->where('date_visite', $request->date_visite)
                ->when($dossier, function ($q) use ($dossier) {
                    $q->where('dossier_client_id', $dossier->id);
                })
                ->exists()
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Cette personne a déjà une visite enregistrée pour ce jour.',
            ], 422);
        }

        if (Visite::objetNecessiteMotif($request->objet) && !$request->filled('motif')) {
            return response()->json([
                'success' => false,
                'message' => 'Le motif est obligatoire pour cet objet.',
            ], 422);
        }

        $visiteurId = $request->visiteur_id;

        if (!$visiteurId) {
            $visiteur = Visiteur::create([
                'nom'    => $request->nom,
                'numero' => $request->numero,
                'type'   => $request->type_personne,
            ]);

            $visiteurId = $visiteur->id;
        }

        $visite = Visite::create([
            'visiteur_id'       => $visiteurId,
            'dossier_client_id' => $dossier?->id,
            'client_id'         => $dossier?->client_id ?? $request->client_id,
            'grand_site_id'     => $request->grand_site_id,
            'site_id'           => $request->site_id,
            'date_visite'       => $request->date_visite,
            'heure_arrivee'     => $request->heure_arrivee ?: null,
            'heure_depart'      => $request->heure_depart ?: null,
            'type_personne'     => $request->type_personne,
            'objet'             => $request->objet,
            'motif'             => Visite::objetNecessiteMotif($request->objet)
                ? $request->motif
                : null,
            'note'              => $request->note,
        ]);

        return response()->json([
            'success' => true,
            'visite' => $visite->load('visiteur', 'dossierClient'),
        ]);
    }

    /**
     * MODIFICATION
     */
    public function update(Request $request, $id)
    {
        $visite = $this->appliquerFiltreAgence(
            Visite::query()
        )->findOrFail($id);

        $request->validate([
            'type_personne' => 'nullable|in:' . implode(',', array_keys(Visite::TYPES_PERSONNE)),
            'objet'         => 'nullable|in:' . implode(',', Visite::codesObjets()),
            'motif'         => 'nullable|string|max:500',
        ]);

        $data = $request->only([
            'heure_arrivee',
            'heure_depart',
            'note',
            'grand_site_id',
            'site_id',
            'type_personne',
            'objet',
            'motif',
        ]);

        $objetFinal = $data['objet'] ?? $visite->objet;

        if (!Visite::objetNecessiteMotif($objetFinal)) {
            $data['motif'] = null;
        } elseif (empty($data['motif'] ?? $visite->motif)) {
            return response()->json([
                'success' => false,
                'message' => 'Le motif est obligatoire pour cet objet.',
            ], 422);
        }

        $visite->update($data);

        return response()->json(['success' => true]);
    }

    /**
     * SUPPRESSION
     */
    public function destroy($id)
    {
        $visite = $this->appliquerFiltreAgence(
            Visite::query()
        )->findOrFail($id);

        $visite->delete();

        return response()->json(['success' => true]);
    }

    /**
     * RECHERCHE DES VISITEURS
     */
    public function visiteurSearch(Request $request)
    {
        $q = $request->get('q', '');

        $visiteurIds = $this->appliquerFiltreAgence(
            Visite::select('visiteur_id')
        )
            ->distinct()
            ->pluck('visiteur_id');

        $visiteurs = Visiteur::whereIn('id', $visiteurIds)
            ->where(function ($query) use ($q) {
                $query->where('nom', 'LIKE', "%{$q}%")
                    ->orWhere('numero', 'LIKE', "%{$q}%");
            })
            ->limit(10)
            ->get();

        return response()->json($visiteurs);
    }

    /**
     * IMPORT CSV
     *
     * Format :
     * Date ; Nom ; Numéro ; Type ; Heure arrivée ; Heure départ ;
     * Objet ; Motif ; Note ; Dossier client ID
     */
    public function import(Request $request)
    {
        $request->validate([
            'fichier' => 'required|file|mimes:csv,xlsx,xls,txt',
        ]);

        $user = auth()->user();

        if (!$user->aAccesGlobal() && !$user->agence_id) {
            abort(403, 'Votre compte n’est associé à aucune agence.');
        }

        $path = $request->file('fichier')->getRealPath();
        $handle = fopen($path, 'r');

        if (!$handle) {
            return back()->with('error', 'Impossible de lire le fichier.');
        }

        $header = fgetcsv($handle, 0, ';');

        $imported = 0;
        $errors = [];

        $ligne = 1;

        while (($row = fgetcsv($handle, 0, ';')) !== false) {
            $ligne++;

            try {
                if (count($row) < 2) {
                    continue;
                }

                $dateRaw  = trim($row[0] ?? '');
                $nom      = trim($row[1] ?? '');
                $numero   = trim($row[2] ?? '');
                $type     = trim($row[3] ?? 'autre');
                $hArrivee = $this->parseHeure(trim($row[4] ?? ''));
                $hDepart  = $this->parseHeure(trim($row[5] ?? ''));
                $objet    = trim($row[6] ?? '');
                $motif    = trim($row[7] ?? '');
                $note     = trim($row[8] ?? '');
                $dossierId = trim($row[9] ?? '');

                if (!$dateRaw || !$nom) {
                    continue;
                }

                $date = $this->parseDate($dateRaw);

                if (!$date) {
                    $errors[] = "Date invalide ligne {$ligne} : {$dateRaw}";
                    continue;
                }

                if (!$user->aAccesGlobal() && !$dossierId) {
                    $errors[] = "Dossier client obligatoire ligne {$ligne}.";
                    continue;
                }

                $dossier = null;

                if ($dossierId !== '') {
                    $dossier = DossierClient::find($dossierId);

                    if (!$dossier) {
                        $errors[] = "Dossier introuvable ligne {$ligne}.";
                        continue;
                    }

                    if (
                        !$user->aAccesGlobal() &&
                        (int) $dossier->agence_id !== (int) $user->agence_id
                    ) {
                        $errors[] = "Dossier non autorisé ligne {$ligne}.";
                        continue;
                    }
                }

                $typeValide = in_array($type, array_keys(Visite::TYPES_PERSONNE))
                    ? $type
                    : 'autre';

                if (!in_array($objet, Visite::codesObjets())) {
                    $objet = 'descente_terrain';
                }

                if (Visite::objetNecessiteMotif($objet) && !$motif) {
                    $errors[] = "Motif obligatoire ligne {$ligne} ({$nom}).";
                    continue;
                }

                $visiteur = Visiteur::firstOrCreate(
                    [
                        'nom' => $nom,
                        'numero' => $numero ?: '',
                    ],
                    [
                        'type' => $typeValide,
                    ]
                );

                $existe = Visite::where('visiteur_id', $visiteur->id)
                    ->where('date_visite', $date)
                    ->when($dossier, function ($q) use ($dossier) {
                        $q->where('dossier_client_id', $dossier->id);
                    })
                    ->exists();

                if ($existe) {
                    continue;
                }

                Visite::create([
                    'visiteur_id'       => $visiteur->id,
                    'dossier_client_id' => $dossier?->id,
                    'client_id'         => $dossier?->client_id,
                    'date_visite'       => $date,
                    'heure_arrivee'     => $hArrivee,
                    'heure_depart'      => $hDepart,
                    'type_personne'     => $typeValide,
                    'objet'             => $objet,
                    'motif'             => Visite::objetNecessiteMotif($objet)
                        ? $motif
                        : null,
                    'note'              => $note ?: null,
                ]);

                $imported++;

            } catch (\Throwable $e) {
                $errors[] = "Ligne {$ligne} : " . $e->getMessage();
            }
        }

        fclose($handle);

        $msg = "{$imported} visite(s) importée(s).";

        if ($errors) {
            $msg .= ' Erreurs : ' . implode(' | ', array_slice($errors, 0, 10));
        }

        return back()->with('success', $msg);
    }

    private function parseDate(string $raw): ?string
    {
        $raw = trim($raw);

        if (!$raw) {
            return null;
        }

        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $raw, $m)) {
            return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        }

        if (preg_match('#^(\d{1,2})-(\d{1,2})-(\d{4})$#', $raw, $m)) {
            return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        }

        if (preg_match('#^\d{4}-\d{2}-\d{2}$#', $raw)) {
            return $raw;
        }

        $ts = strtotime($raw);

        return $ts ? date('Y-m-d', $ts) : null;
    }

    private function parseHeure(string $raw): ?string
    {
        if (!$raw) {
            return null;
        }

        if (preg_match('#^(\d{1,2}):(\d{2})#', $raw, $m)) {
            return sprintf('%02d:%02d', $m[1], $m[2]);
        }

        return null;
    }

    /**
     * EXPORT PDF / CSV
     */
    public function export(Request $request)
    {
        $query = $this->appliquerFiltreAgence(
            Visite::with([
                'visiteur',
                'client',
                'dossierClient',
                'grandSite',
                'site'
            ])
        );

        if ($request->filled('date_debut')) {
            $query->where('date_visite', '>=', $request->date_debut);
        }

        if ($request->filled('date_fin')) {
            $query->where('date_visite', '<=', $request->date_fin);
        }

        if ($request->filled('type_personne')) {
            $query->where('type_personne', $request->type_personne);
        }

        if ($request->filled('objet')) {
            $query->where('objet', $request->objet);
        }

        if ($request->filled('site_id')) {
            $query->where('site_id', $request->site_id);
        }

        $visites = $query
            ->orderBy('date_visite', 'desc')
            ->get();

        if ($request->type === 'pdf') {
            $pdf = Pdf::loadView('admin.visites.pdf', compact('visites'))
                ->setPaper('a4', 'landscape');

            return $pdf->download(
                'visites_' . now()->format('Y-m-d') . '.pdf'
            );
        }

        $filename = 'visites_' . now()->format('Y-m-d') . '.csv';

        $callback = function () use ($visites) {
            $file = fopen('php://output', 'w');

            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($file, [
                'Date',
                'Nom',
                'Numéro',
                'Type',
                'Objet',
                'Motif',
                'Arrivée',
                'Départ',
                'Grand Site',
                'Site',
                'Note'
            ], ';');

            foreach ($visites as $v) {
                fputcsv($file, [
                    $v->date_visite,
                    $v->visiteur?->nom ?? '-',
                    $v->visiteur?->numero ?? '-',
                    $v->type_personne,
                    $v->objet_libelle,
                    $v->motif ?? '',
                    $v->heure_arrivee ?? '-',
                    $v->heure_depart ?? '-',
                    $v->grandSite?->nom ?? '-',
                    $v->site?->name ?? '-',
                    $v->note ?? '',
                ], ';');
            }

            fclose($file);
        };

        return response()->stream($callback, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }
}
