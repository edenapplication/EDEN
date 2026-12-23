<?php
// app/Http/Controllers/DjangoSyncController.php

namespace App\Http\Controllers;

use App\Models\Beneficiaire;
use App\Models\DjangoSync;
use App\Models\LotAffectation;
use App\Models\Affectation;
use App\Services\DjangoApiService;
use App\Services\HistoriqueService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class DjangoSyncController extends Controller
{
    protected DjangoApiService $django;

    public function __construct(DjangoApiService $django)
    {
        $this->django = $django;
    }

    /**
     * Affiche les bénéficiaires déjà synchronisés et ceux qui ne le sont pas.
     *
     * Filtre : seuls les bénéficiaires ayant ENTIÈREMENT PAYÉ leur dossier technique.
     *
     * Règle métier :
     *  - Bénéficiaire AVEC lots actifs → infos des lots
     *  - Bénéficiaire SANS lot        → infos du dossier + superficie_théorique
     */
    public function index()
    {
        $djangoStatus = 'ok';
        $djangoError  = null;
        $clientsDjango = [];

        try {
            $response = $this->django->getClientsExistants();
            $clientsDjango = data_get(
                $response,
                'data.clients',
                data_get($response, 'clients', [])
            );

            if (!is_array($clientsDjango)) {
                $clientsDjango = [];
            }
        } catch (\Throwable $e) {
            $djangoStatus = 'error';
            $djangoError  = $e->getMessage();
            Log::error('Connexion Django impossible', ['message' => $e->getMessage()]);
        }

        // Index des usernames existants dans Django
        $usersDjango = collect($clientsDjango)
            ->filter(fn ($user) => !empty($user['username']))
            ->keyBy(fn ($user) => mb_strtoupper(trim($user['username']), 'UTF-8'));

        // ✅ Filtre : bénéficiaires ayant entièrement payé leur dossier technique
        $beneficiaires = Beneficiaire::with([
            'dossier.grandSite',
            'dossier.site',
            'dossier.tf',
            'client',
            'paiementsTechniques',
            'affectations' => function ($q) {
                $q->where('statut', 'actif');
            },
            'affectations.lot',
            'affectations.grandSite',
            'affectations.site',
            'affectations.tf',
            'affectations.bloc',
        ])
        ->orderByDesc('created_at')
        ->get()
        ->filter(function ($beneficiaire) {
            return $this->dossierTechniqueEstPaye($beneficiaire);
        });

        $dansDjango    = collect();
        $pasDansDjango = collect();

        foreach ($beneficiaires as $beneficiaire) {
            $username = $this->genererIdentifiant($beneficiaire);
            $cle      = mb_strtoupper($username, 'UTF-8');

            $affectations = $beneficiaire->affectations;

            // ─────────────────────────────────────────────────────────
            // ✅ CAS 1 : des lots sont affectés → on utilise les lots
            // ─────────────────────────────────────────────────────────
            if ($affectations->isNotEmpty()) {
                $grandSites = $affectations->pluck('grandSite.nom')->filter()->unique()->values();
                $sites      = $affectations->pluck('site.name')->filter()->unique()->values();
                $tfs        = $affectations->pluck('tf.title')->filter()->unique()->values();
                $blocs      = $affectations->pluck('bloc.code')->filter()->unique()->values();
                $lots       = $affectations->map(fn ($a) => [
                    'numero'     => $a->lot?->numero,
                    'superficie' => $a->lot?->superficie,
                    'bloc'       => $a->bloc?->code,
                ])->filter(fn ($l) => !empty($l['numero']))->values();

                $superficieTotale = $affectations->sum(fn ($a) => $a->lot?->superficie ?? 0);
                $nbLots           = $lots->count();

                $dataAffichage = [
                    'grand_sites'       => $grandSites,
                    'sites'             => $sites,
                    'tfs'               => $tfs,
                    'blocs'             => $blocs,
                    'lots'              => $lots,
                    'nb_lots'           => $nbLots,
                    'superficie_totale' => $superficieTotale,
                    'sans_lot'          => false,
                    'source'            => 'lots',
                ];
            }
            // ─────────────────────────────────────────────────────────
            // ✅ CAS 2 : aucun lot → on utilise le dossier porteur
            // ─────────────────────────────────────────────────────────
            else {
                $dossier = $beneficiaire->dossier;

                $grandSites = collect();
                $sites      = collect();
                $tfs        = collect();

                if ($dossier) {
                    // Grand Site : depuis le dossier
                    if ($dossier->grandSite) {
                        $grandSites = collect([$dossier->grandSite->nom])->filter()->values();

                        // Site : même valeur que le Grand Site
                        $sites = collect([$dossier->grandSite->nom])->filter()->values();
                    }

                    // TF : "Inconnu" en attendant une affectation
                    $tfs = collect(['Inconnu']);
                }

                $dataAffichage = [
                    'grand_sites'       => $grandSites,
                    'sites'             => $sites,
                    'tfs'               => $tfs,
                    'blocs'             => collect(),
                    'lots'              => collect(),
                    'nb_lots'           => 0,
                    'superficie_totale' => (float) ($beneficiaire->superficie_theorique ?? 0),
                    'sans_lot'          => true,
                    'source'            => 'dossier',
                ];
            }

            if ($usersDjango->has($cle)) {
                $dansDjango->push([
                    'beneficiaire'    => $beneficiaire,
                    'django_username' => $usersDjango[$cle]['username'],
                    'affichage'       => $dataAffichage,
                ]);
            } else {
                $pasDansDjango->push([
                    'beneficiaire'    => $beneficiaire,
                    'django_username' => $username,
                    'affichage'       => $dataAffichage,
                ]);
            }
        }

        $derniereSync = DjangoSync::orderByDesc('imported_at')->first();

        return view('admin.django-sync.index', compact(
            'djangoStatus',
            'djangoError',
            'dansDjango',
            'pasDansDjango',
            'derniereSync'
        ));
    }

    /**
     * Vérifie si le bénéficiaire a ENTIÈREMENT payé son dossier technique.
     *
     * Règle : total des paiements techniques du bénéficiaire >= prix_technique du dossier.
     */
    private function dossierTechniqueEstPaye(Beneficiaire $beneficiaire): bool
    {
        $dossier = $beneficiaire->dossier;
        if (!$dossier) return false;

        $prixTechnique = (float) ($dossier->prix_technique ?? 0);
        if ($prixTechnique <= 0) return false;

        $totalPaye = (float) $beneficiaire->paiementsTechniques->sum('montant');

        return $totalPaye >= $prixTechnique;
    }

    /**
     * Export PDF de la liste des bénéficiaires.
     * Filtre "lots" : tous | avec | sans
     */
    public function exporterPdf(Request $request)
    {
        $validated = $request->validate([
            'lots' => ['nullable', 'in:tous,avec,sans'],
        ]);

        $filtre = $validated['lots'] ?? 'tous';

        $aUnLotActif = function ($q) {
            $q->where('statut', 'actif')->whereHas('lot');
        };

        $query = Beneficiaire::with([
            'client',
            'dossier',
            'paiementsTechniques',
            'affectations' => function ($q) {
                $q->where('statut', 'actif');
            },
            'affectations.lot',
        ]);

        if ($filtre === 'avec') {
            $query->whereHas('affectations', $aUnLotActif);
        } elseif ($filtre === 'sans') {
            $query->whereDoesntHave('affectations', $aUnLotActif);
        }

        // ✅ Filtre : bénéficiaires ayant entièrement payé leur dossier technique
        $beneficiaires = $query->orderByDesc('created_at')->get()
            ->filter(function ($b) {
                return $this->dossierTechniqueEstPaye($b);
            });

        $lignes = $beneficiaires->map(function ($b) {
            $nbLots = $b->affectations
                ->filter(fn ($a) => !empty($a->lot?->numero))
                ->count();

            return [
                'nom'        => mb_strtoupper(trim($b->nom ?? ''), 'UTF-8'),
                'telephone'  => $b->telephone ?: ($b->client?->phone ?? ''),
                'created_at' => $b->created_at?->format('d/m/Y'),
                'a_des_lots' => $nbLots > 0,
                'nb_lots'    => $nbLots,
            ];
        });

        $libelles = [
            'tous' => 'Tous les bénéficiaires',
            'avec' => 'Bénéficiaires avec lots',
            'sans' => 'Bénéficiaires sans lot',
        ];

        $pdf = Pdf::loadView('admin.django-sync.pdf', [
            'lignes'      => $lignes,
            'titreFiltre' => $libelles[$filtre],
            'total'       => $lignes->count(),
            'totalAvec'   => $lignes->where('a_des_lots', true)->count(),
            'totalSans'   => $lignes->where('a_des_lots', false)->count(),
            'genereLe'    => now()->format('d/m/Y à H:i'),
            'filtre'      => $filtre,
        ])->setPaper('a4', 'portrait');

        return $pdf->download(
            'beneficiaires-' . $filtre . '-' . now()->format('Y-m-d') . '.pdf'
        );
    }

    /**
     * Envoie les bénéficiaires sélectionnés vers Django.
     *
     * Filtre : seuls les bénéficiaires ayant entièrement payé leur dossier technique.
     * Superficie envoyée = superficie_theorique.
     */
    public function envoyer(Request $request)
    {
        $validated = $request->validate([
            'beneficiaire_ids'   => ['required', 'array', 'min:1'],
            'beneficiaire_ids.*' => [
                'required', 'integer', 'distinct', 'exists:beneficiaires,id',
            ],
        ]);

        $beneficiaires = Beneficiaire::with([
            'dossier.paiements',
            'dossier.grandSite',
            'client',
            'paiementsTechniques',
            'affectations.lot',
            'affectations.site',
        ])
        ->whereIn('id', $validated['beneficiaire_ids'])
        ->get()
        ->filter(function ($beneficiaire) {
            // ✅ Filtre : dossier technique entièrement payé
            return $this->dossierTechniqueEstPaye($beneficiaire);
        });

        if ($beneficiaires->isEmpty()) {
            return response()->json([
                'success' => false,
                'error'   => 'Aucun bénéficiaire éligible (dossier technique non payé).',
            ], 422);
        }

        $payload = [];

        foreach ($beneficiaires as $beneficiaire) {
            $nom = trim($beneficiaire->nom ?? '');
            if ($nom === '') continue;

            $username = $this->genererIdentifiant($beneficiaire);
            $dossiers = [];
            $dossier  = $beneficiaire->dossier;

            // ✅ Superficie : toujours la superficie théorique
            $superficie = (float) ($beneficiaire->superficie_theorique ?? 0);

            if ($dossier) {
                $paiement = $dossier->paiements->first();
                $datePaiement = null;
                if ($paiement && $paiement->date_paiement) {
                    $datePaiement = Carbon::parse($paiement->date_paiement)->format('Y-m-d');
                }

                // ✅ Intitulé = le Site
                $site = null;
                $premiereAffectation = $beneficiaire->affectations->first();
                if ($premiereAffectation && $premiereAffectation->site) {
                    $site = $premiereAffectation->site->name;
                } elseif ($dossier->grandSite) {
                    $site = $dossier->grandSite->nom;
                }

                $intitule = $site ?: $dossier->nom_dossier;

                $dossiers[] = [
                    'laravel_id'    => $dossier->id,
                    'intitule'      => $intitule,
                    'superficie'    => $superficie,
                    'date_paiement' => $datePaiement,
                    'notes'         => 'EDEN GROUP',
                ];
            }

            $payload[] = [
                'laravel_id' => $beneficiaire->id,
                'username'   => $username,
                'nom'        => $username,
                'email'      => $this->genererEmail($username),
                'phone'      => $beneficiaire->telephone ?: ($beneficiaire->client?->phone ?? ''),
                'city'       => 'Yaoundé',
                'sexe'       => $beneficiaire->sexe ?: 'masculin',
                'dossiers'   => $dossiers,
            ];
        }

        if (empty($payload)) {
            return response()->json([
                'success' => false,
                'error'   => 'Aucun bénéficiaire valide à synchroniser.',
            ], 422);
        }

        try {
            $resultat = $this->django->importerClients($payload);

            if (!is_array($resultat)) {
                throw new \RuntimeException('Réponse Django invalide.');
            }

            $data = $resultat['data'] ?? $resultat;

            if (isset($data['error'])) {
                return response()->json([
                    'success' => false,
                    'error'   => $data['error'],
                ], 400);
            }

            $clientsCreated  = $data['clients_created']  ?? 0;
            $clientsUpdated  = $data['clients_updated']  ?? 0;
            $dossiersCreated = $data['dossiers_created'] ?? 0;
            $dossiersSkipped = $data['dossiers_skipped'] ?? 0;
            $errors          = $data['errors']           ?? [];

            DjangoSync::create([
                'imported_at'      => now(),
                'clients_created'  => $clientsCreated,
                'clients_updated'  => $clientsUpdated,
                'dossiers_created' => $dossiersCreated,
                'dossiers_skipped' => $dossiersSkipped,
                'errors_count'     => count($errors),
            ]);

            $message = sprintf(
                '%d compte(s) créé(s), %d mis à jour, %d dossier(s) créé(s).',
                $clientsCreated,
                $clientsUpdated,
                $dossiersCreated
            );

            return response()->json([
                'success'          => true,
                'message'          => $message,
                'clients_created'  => $clientsCreated,
                'clients_updated'  => $clientsUpdated,
                'dossiers_created' => $dossiersCreated,
                'dossiers_skipped' => $dossiersSkipped,
                'errors'           => $errors,
            ]);

        } catch (\Throwable $e) {
            Log::error('Erreur synchronisation Django', [
                'message'          => $e->getMessage(),
                'beneficiaire_ids' => $validated['beneficiaire_ids'],
            ]);

            return response()->json([
                'success' => false,
                'error'   => 'Erreur pendant la synchronisation : ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Retourne les Grands Sites disponibles pour l'affectation (AJAX modal)
     */
    public function apiGrandSites()
    {
        $grandSites = \App\Models\GrandSite::orderBy('nom')->get(['id', 'nom']);
        return response()->json(['success' => true, 'grandSites' => $grandSites]);
    }

    /**
     * Retourne les Sites d'un Grand Site
     */
    public function apiSites(\App\Models\GrandSite $grandSite)
    {
        $sites = \App\Models\Site::where('grand_site_id', $grandSite->id)
            ->orderBy('name')
            ->get(['id', 'name']);
        return response()->json(['success' => true, 'sites' => $sites]);
    }

    /**
     * Retourne les TFs d'un Site
     */
    public function apiTfs(\App\Models\Site $site)
    {
        $tfs = \App\Models\Tf::where('site_id', $site->id)
            ->orderBy('title')
            ->get(['id', 'title']);
        return response()->json(['success' => true, 'tfs' => $tfs]);
    }

    /**
     * Retourne les Blocs d'un TF
     */
    public function apiBlocs(\App\Models\Tf $tf)
    {
        $blocs = \App\Models\Bloc::where('tf_id', $tf->id)
            ->where('actif', true)
            ->orderBy('code')
            ->get(['id', 'code']);
        return response()->json(['success' => true, 'blocs' => $blocs]);
    }

    /**
     * Retourne les lots disponibles d'un Bloc
     */
    public function apiLots(\App\Models\Bloc $bloc)
    {
        $lots = LotAffectation::where('bloc_id', $bloc->id)
            ->where('disponible', true)
            ->where('actif', true)
            ->orderBy('numero')
            ->get(['id', 'numero', 'superficie']);
        return response()->json(['success' => true, 'lots' => $lots]);
    }

    /**
     * Affecte des lots à un bénéficiaire (AJAX depuis la modal)
     */
    public function affecterLots(Request $request, Beneficiaire $beneficiaire)
    {
        $request->validate([
            'lot_ids'          => 'required|array|min:1',
            'lot_ids.*'        => 'exists:lots_affectation,id',
            'date_affectation' => 'required|date',
            'notes'            => 'nullable|string',
        ]);

        $dossier = $beneficiaire->dossier;

        if (!$dossier) {
            return response()->json([
                'success' => false,
                'message' => '❌ Ce bénéficiaire n\'est lié à aucun dossier.',
            ], 422);
        }

        try {
            DB::beginTransaction();

            $affectes         = 0;
            $errors           = [];
            $lotsAffectes     = [];
            $superficieTotale = 0;

            foreach ($request->lot_ids as $lotId) {
                $lot = LotAffectation::with(['bloc', 'grandSite', 'site', 'tf'])->find($lotId);

                if (!$lot || !$lot->disponible) {
                    $errors[] = 'Lot ' . ($lot?->numero ?? $lotId) . ' non disponible.';
                    continue;
                }

                $dejaActif = Affectation::where('lot_affectation_id', $lot->id)
                    ->where('statut', 'actif')
                    ->exists();

                if ($dejaActif) {
                    $errors[] = 'Lot ' . $lot->numero . ' a déjà une affectation active.';
                    continue;
                }

                Affectation::create([
                    'grand_site_id'       => $lot->grand_site_id,
                    'site_id'             => $lot->site_id,
                    'tf_id'               => $lot->tf_id,
                    'bloc_id'             => $lot->bloc_id,
                    'lot_affectation_id'  => $lot->id,
                    'client_id'           => $dossier->client_id,
                    'dossier_client_id'   => $dossier->id,
                    'beneficiaire_id'     => $beneficiaire->id,
                    'date_affectation'    => $request->date_affectation,
                    'statut'              => 'actif',
                    'etape_programmation' => 'nouvelle',
                    'notes'               => $request->notes,
                ]);

                $lot->update(['disponible' => false]);

                $lotsAffectes[] = [
                    'lot_id'     => $lot->id,
                    'numero'     => $lot->numero,
                    'bloc'       => $lot->bloc?->code,
                    'grand_site' => $lot->grandSite?->nom,
                    'site'       => $lot->site?->name,
                    'tf'         => $lot->tf?->title,
                    'superficie' => $lot->superficie,
                ];

                $superficieTotale += $lot->superficie ?? 0;
                $affectes++;
            }

            if ($affectes > 0) {
                $nouvelleSuperficie = Affectation::where('beneficiaire_id', $beneficiaire->id)
                    ->where('statut', 'actif')
                    ->join('lots_affectation', 'affectations.lot_affectation_id', '=', 'lots_affectation.id')
                    ->sum('lots_affectation.superficie');

                $nouveauxLotsTexte = Affectation::where('beneficiaire_id', $beneficiaire->id)
                    ->where('statut', 'actif')
                    ->with('lot')
                    ->get()
                    ->pluck('lot.numero')
                    ->filter()
                    ->unique()
                    ->implode(', ');

                $beneficiaire->update([
                    'superficie_attribuee' => $nouvelleSuperficie,
                    'lots_texte'           => $nouveauxLotsTexte,
                ]);

                $resumeLots = collect($lotsAffectes)
                    ->map(fn ($l) => "Lot {$l['numero']}" . ($l['bloc'] ? " (Bloc {$l['bloc']})" : ''))
                    ->implode(', ');

                HistoriqueService::log(
                    $dossier->id,
                    'affectation_lot',
                    "Affectation de {$affectes} lot(s) — {$resumeLots}",
                    'beneficiaire',
                    $beneficiaire->id,
                    null,
                    [
                        'beneficiaire_nom' => $beneficiaire->nom,
                        'lots'             => $lotsAffectes,
                        'date_affectation' => $request->date_affectation,
                        'notes'            => $request->notes,
                    ],
                    $beneficiaire->id
                );
            }

            DB::commit();

            $message = $affectes . ' lot(s) affecté(s).';
            if (!empty($errors)) {
                $message .= ' Erreurs : ' . implode(', ', $errors);
            }

            return response()->json([
                'success'  => true,
                'message'  => $message,
                'affectes' => $affectes,
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Erreur affecterLots: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);
            return response()->json([
                'success' => false,
                'message' => '❌ Erreur : ' . $e->getMessage(),
            ], 500);
        }
    }

    private function genererIdentifiant(Beneficiaire $beneficiaire): string
    {
        return mb_strtoupper(trim($beneficiaire->nom ?? ''), 'UTF-8');
    }

    private function genererEmail(string $username): string
    {
        $email = Str::slug($username, '');
        if ($email === '') {
            $email = 'beneficiaire';
        }
        return strtolower($email) . '@edengroup.cm';
    }
}