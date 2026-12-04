<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\GrandSite;
use App\Models\Site;
use App\Models\Tf;
use App\Models\Lot;
use App\Models\Client;
use App\Models\DossierClient;
use App\Models\Rapport;
use App\Models\PaiementDossier;
use App\Models\PaiementTechnique;
use App\Models\PaiementLogistique;
use App\Models\PaiementMorcellement;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Models\Agence;

class RapportController extends Controller
{
    private const COLONNES_EXCLUES_PDF = [
        'commercial',
        'facilitateur',
        'chauffeur',
        'agent',
        'grand_site',
        'progression',
        'grand_site_dossier',
        'telephone',
    ];

    /**
     * ✅ NOUVEAU — Catégories disponibles pour le PDF « Meilleurs par catégorie »
     */
    private const CATEGORIES_MEILLEURS = [
        'commercial'   => 'Commercial',
        'facilitateur' => 'Facilitateur',
        'chauffeur'    => 'Chauffeur',
        'agent'        => 'Agent commercial',
        'site'         => 'Site',
        'tf'           => 'TF',
        'agence'       => 'Agence',
        'sexe'         => 'Sexe',
    ];

    private function getOptions(): array
    {
        $user = $this->utilisateur();

        $agencesQuery = Agence::actif()->orderBy('nom');

        if (!$user->aAccesGlobal()) {
            $agencesQuery->where('id', $user->agence_id);
        }

        $clientsQuery = Client::query()
            ->whereHas('dossiers', function ($q) use ($user) {
                if (!$user->aAccesGlobal()) {
                    $q->where('agence_id', $user->agence_id);
                }
            })
            ->orderBy('name');

        return [
            'grandsites' => GrandSite::orderBy('nom')->get(),

            'sites' => Site::with('grandSite')
                ->orderBy('name')
                ->get(),

            'tfs' => Tf::with('site')
                ->orderBy('title')
                ->get(),

            'clients' => $clientsQuery->get(['id', 'name', 'phone']),

            'agences' => $agencesQuery->get(),

            'etapes' => [
                'implantation_prevue' => '📍 Implantation prévue',
                'deja_implante'       => '✅ Déjà implanté',
                'dossier_technique'   => '📁 Dossier technique',
                'morcellement'        => '✂️ Morcellement',
                'non_commence'        => '⭕ Non commencé',
            ],

            // ✅ NOUVEAU
            'categories_meilleurs' => self::CATEGORIES_MEILLEURS,

            'colonnes' => [
                // INFORMATIONS PERSONNELLES
                'client'             => 'Client',
                'beneficiaire'       => 'Bénéficiaire',
                'telephone'          => 'Téléphone',
                'sexe'               => 'Sexe',

                // INFORMATIONS DU DOSSIER
                'nom_dossier'        => 'Nom Dossier',
                'grand_site_dossier' => 'GS souhaité',
                'superficie'         => 'Superficie m²',
                'agence'             => 'Agence',
                'statut_dossier'     => 'Étape Bénéf.',

                // ACTEURS
                'commercial'         => 'Commercial',
                'facilitateur'       => 'Facilitateur',
                'chauffeur'          => 'Chauffeur',
                'agent'              => 'Agent commercial',

                // AFFECTATIONS
                'grand_site'         => 'Grand Site',
                'site'               => 'Site',
                'tf'                 => 'TF',
                'bloc'               => 'Bloc',
                'lot'                => 'Lot',

                // PAIEMENTS
                'prix_superficie'    => 'Prix Superficie',
                'prix_technique'     => 'Prix Technique',
                'prix_logistique'    => 'Prix Logistique',
                'prix_morcellement'  => 'Prix Morcellement',
                'paye_superficie'    => 'Payé Superficie',
                'paye_technique'     => 'Payé Technique',
                'paye_logistique'    => 'Payé Logistique',
                'paye_morcellement'  => 'Payé Morcellement',
                'total_paye'         => 'Total Payé',
                'paiement_periode'   => 'Paiement période',
                'total_reste'        => 'Total Reste',
                'progression'        => 'Progression',

                // DATES
                'date_implantation'  => 'Date Impl. Prévue',
                'date_deja_implante' => 'Date Déjà Implanté',
                'date_dossier_tech'  => 'Date Dossier Tech.',
                'date_morcellement'  => 'Date Morcellement',
            ],
        ];
    }

    private function getDossiers(Request $request)
    {
        $query = DossierClient::with([
            'client',
            'agence',
            'commercial',
            'conducteur',
            'facilitateur',
            'agentCommercial',
            'grandSite',
            'paiements',
            'paiementsTechniques',
            'paiementsMorcellements',
            'paiementsLogistiques',
            'beneficiaires',
            'affectations.grandSite',
            'affectations.bloc',
            'affectations.lot',
            'bons',
        ]);

        $query = $this->appliquerFiltreAgence($query, $request);

        // ── Filtre grand site souhaité ──
        if ($request->filled('grand_sites') && is_array($request->grand_sites) && count($request->grand_sites) > 0) {
            $query->whereIn('grand_site_id', $request->grand_sites);
        }

        // ── Filtre grand site affectation ──
        if ($request->filled('sites') && is_array($request->sites) && count($request->sites) > 0) {
            $query->whereHas('affectations', function($q) use ($request) {
                $q->whereHas('grandSite', function($q2) use ($request) {
                    $q2->whereIn('id', $request->sites);
                });
            });
        }

        // ── Filtre TF ──
        if ($request->filled('tfs') && is_array($request->tfs) && count($request->tfs) > 0) {
            $query->whereHas('affectations', function($q) use ($request) {
                $q->whereHas('bloc', function($q2) use ($request) {
                    $q2->whereHas('tf', function($q3) use ($request) {
                        $q3->whereIn('id', $request->tfs);
                    });
                });
            });
        }

        // ── Filtre DIRECTION ──
        if ($request->filled('directions') && is_array($request->directions) && count($request->directions) > 0) {
            $query->whereIn('direction', $request->directions);
        }

        // ── Filtre étape bénéficiaire ──
        if ($request->filled('etapes') && is_array($request->etapes) && count($request->etapes) > 0) {
            $query->whereHas('beneficiaires', function($q) use ($request) {
                $q->where(function($sub) use ($request) {
                    if (in_array('implantation_prevue', $request->etapes)) {
                        $sub->orWhere('etape_actuelle', 'implantation_prevue');
                    }
                    if (in_array('deja_implante', $request->etapes)) {
                        $sub->orWhere('etape_actuelle', 'deja_implante');
                    }
                    if (in_array('dossier_technique', $request->etapes)) {
                        $sub->orWhere('etape_actuelle', 'dossier_technique');
                    }
                    if (in_array('morcellement', $request->etapes)) {
                        $sub->orWhere('etape_actuelle', 'morcellement');
                    }
                    if (in_array('non_commence', $request->etapes)) {
                        $sub->orWhereNull('etape_actuelle');
                    }
                });
            });
        }

        // ── Filtre PÉRIODE PAIEMENTS (existant, inchangé) ──
        if ($request->filled('date_debut')) {
            $query->where(function($q) use ($request) {
                $q->whereHas('paiements',             fn($q2) => $q2->where('date_paiement', '>=', $request->date_debut))
                  ->orWhereHas('paiementsTechniques', fn($q2) => $q2->where('date_paiement', '>=', $request->date_debut))
                  ->orWhereHas('paiementsMorcellements', fn($q2) => $q2->where('date_paiement', '>=', $request->date_debut))
                  ->orWhereHas('paiementsLogistiques',   fn($q2) => $q2->where('date_paiement', '>=', $request->date_debut));
            });
        }
        if ($request->filled('date_fin')) {
            $query->where(function($q) use ($request) {
                $q->whereHas('paiements',             fn($q2) => $q2->where('date_paiement', '<=', $request->date_fin))
                  ->orWhereHas('paiementsTechniques', fn($q2) => $q2->where('date_paiement', '<=', $request->date_fin))
                  ->orWhereHas('paiementsMorcellements', fn($q2) => $q2->where('date_paiement', '<=', $request->date_fin))
                  ->orWhereHas('paiementsLogistiques',   fn($q2) => $q2->where('date_paiement', '<=', $request->date_fin));
            });
        }

        // ✅ Filtre PÉRIODE ÉTAPE BÉNÉFICIAIRE (toutes les étapes)
        if ($request->filled('etape_debut') || $request->filled('etape_fin')) {
            $dateDebutEtape = $request->filled('etape_debut') ? $request->etape_debut : null;
            $dateFinEtape   = $request->filled('etape_fin')   ? $request->etape_fin   : null;

            $query->whereHas('beneficiaires', function ($q) use ($dateDebutEtape, $dateFinEtape) {
                $q->where(function ($sub) use ($dateDebutEtape, $dateFinEtape) {

                    // Implantation prévue
                    $sub->orWhere(function ($x) use ($dateDebutEtape, $dateFinEtape) {
                        $x->whereNotNull('implantation_prevue');
                        if ($dateDebutEtape) $x->whereDate('implantation_prevue', '>=', $dateDebutEtape);
                        if ($dateFinEtape)   $x->whereDate('implantation_prevue', '<=', $dateFinEtape);
                    });

                    // Déjà implanté
                    $sub->orWhere(function ($x) use ($dateDebutEtape, $dateFinEtape) {
                        $x->whereNotNull('deja_implante');
                        if ($dateDebutEtape) $x->whereDate('deja_implante', '>=', $dateDebutEtape);
                        if ($dateFinEtape)   $x->whereDate('deja_implante', '<=', $dateFinEtape);
                    });

                    // Dossier technique
                    $sub->orWhere(function ($x) use ($dateDebutEtape, $dateFinEtape) {
                        $x->whereNotNull('dossier_technique');
                        if ($dateDebutEtape) $x->whereDate('dossier_technique', '>=', $dateDebutEtape);
                        if ($dateFinEtape)   $x->whereDate('dossier_technique', '<=', $dateFinEtape);
                    });

                    // Morcellement
                    $sub->orWhere(function ($x) use ($dateDebutEtape, $dateFinEtape) {
                        $x->whereNotNull('morcellement');
                        if ($dateDebutEtape) $x->whereDate('morcellement', '>=', $dateDebutEtape);
                        if ($dateFinEtape)   $x->whereDate('morcellement', '<=', $dateFinEtape);
                    });
                });
            });
        }

        return $query->orderByDesc('created_at')->get();
    }

    private function getPaiementsPeriode(Request $request, $dossiers): array
    {
        $dateDebut = $request->filled('date_debut') ? $request->date_debut : null;
        $dateFin   = $request->filled('date_fin')   ? $request->date_fin   : null;

        if (!$dateDebut && !$dateFin) return [];

        $dossierIds = $dossiers->pluck('id')->toArray();
        if (empty($dossierIds)) return [];

        $totaux = array_fill_keys($dossierIds, 0);

        $modeles = [
            PaiementDossier::class,
            PaiementTechnique::class,
            PaiementLogistique::class,
            PaiementMorcellement::class,
        ];

        foreach ($modeles as $modele) {
            $resultats = $modele::query()
                ->whereIn('dossier_client_id', $dossierIds)
                ->when($dateDebut, fn($q) => $q->where('date_paiement', '>=', $dateDebut))
                ->when($dateFin,   fn($q) => $q->where('date_paiement', '<=', $dateFin))
                ->selectRaw('dossier_client_id, SUM(montant) as total')
                ->groupBy('dossier_client_id')
                ->pluck('total', 'dossier_client_id');

            foreach ($resultats as $dossierId => $total) {
                $totaux[$dossierId] = ($totaux[$dossierId] ?? 0) + (float) $total;
            }
        }

        return $totaux;
    }

    private function getDetailsPaiementsPeriode(Request $request, $dossiers): array
    {
        $dateDebut = $request->filled('date_debut') ? $request->date_debut : null;
        $dateFin   = $request->filled('date_fin')   ? $request->date_fin   : null;

        if (!$dateDebut && !$dateFin) return [];

        $dossierIds = $dossiers->pluck('id')->toArray();
        if (empty($dossierIds)) return [];

        $details = [];

        $sources = [
            ['modele' => PaiementDossier::class,      'label' => 'Superficie'],
            ['modele' => PaiementTechnique::class,    'label' => 'Technique'],
            ['modele' => PaiementLogistique::class,   'label' => 'Logistique'],
            ['modele' => PaiementMorcellement::class, 'label' => 'Morcellement'],
        ];

        foreach ($sources as $source) {
            $rows = $source['modele']::query()
                ->whereIn('dossier_client_id', $dossierIds)
                ->when($dateDebut, fn($q) => $q->where('date_paiement', '>=', $dateDebut))
                ->when($dateFin,   fn($q) => $q->where('date_paiement', '<=', $dateFin))
                ->orderBy('date_paiement')
                ->get(['dossier_client_id', 'montant', 'date_paiement']);

            foreach ($rows as $row) {
                $details[$row->dossier_client_id][] = [
                    'montant' => $row->montant,
                    'date'    => $row->date_paiement,
                    'type'    => $source['label'],
                ];
            }
        }

        return $details;
    }

    private function getTotaux($dossiers, array $paiementsPeriode = []): array
    {
        $totalPrixSuperficie = 0;
        $totalPrixTechnique = 0;
        $totalPrixLogistique = 0;
        $totalPrixMorcellement = 0;

        $totalPayeSuperficie = 0;
        $totalPayeTechnique = 0;
        $totalPayeLogistique = 0;
        $totalPayeMorcellement = 0;

        $totalSuperficie = 0;
        $nbAvecAffectation = 0;

        foreach ($dossiers as $d) {
            $totalPrixSuperficie   += $d->prix_superficie   ?? 0;
            $totalPrixTechnique    += $d->prix_technique    ?? 0;
            $totalPrixLogistique   += $d->prix_logistique   ?? 0;
            $totalPrixMorcellement += $d->prix_morcellement ?? 0;

            $totalPayeSuperficie   += $d->paiements->sum('montant');
            $totalPayeTechnique    += $d->paiementsTechniques->sum('montant');
            $totalPayeLogistique   += $d->paiementsLogistiques?->sum('montant') ?? 0;
            $totalPayeMorcellement += $d->paiementsMorcellements->sum('montant');

            $totalSuperficie += $d->superficie_voulue ?? 0;

            if ($d->affectations->count() > 0) $nbAvecAffectation++;
        }

        $totalPrix = $totalPrixSuperficie + $totalPrixTechnique + $totalPrixLogistique + $totalPrixMorcellement;
        $totalPaye = $totalPayeSuperficie + $totalPayeTechnique + $totalPayeLogistique + $totalPayeMorcellement;

        return [
            'nb_dossiers'              => $dossiers->count(),
            'nb_clients'               => $dossiers->pluck('client_id')->unique()->count(),
            'nb_avec_lot'              => $nbAvecAffectation,
            'nb_sans_lot'              => $dossiers->count() - $nbAvecAffectation,
            'nb_commerciaux'           => $dossiers->pluck('commercial_id')->filter()->unique()->count(),
            'superficie_totale'        => $totalSuperficie,
            'prix_superficie_total'    => $totalPrixSuperficie,
            'prix_technique_total'     => $totalPrixTechnique,
            'prix_logistique_total'    => $totalPrixLogistique,
            'prix_morcellement_total'  => $totalPrixMorcellement,
            'prix_total'               => $totalPrix,
            'paye_superficie_total'    => $totalPayeSuperficie,
            'paye_technique_total'     => $totalPayeTechnique,
            'paye_logistique_total'    => $totalPayeLogistique,
            'paye_morcellement_total'  => $totalPayeMorcellement,
            'total_paye'               => $totalPaye,
            'total_reste'              => max(0, $totalPrix - $totalPaye),
            'avg_progression'          => $totalPrix > 0 ? round(($totalPaye / $totalPrix) * 100) : 0,
            'paiement_periode_total'   => array_sum($paiementsPeriode),
        ];
    }

    public function index(Request $request)
    {
        $options          = $this->getOptions();
        $colonnes         = $options['colonnes'];
        $colonnesChoisies = $request->colonnes ?? array_keys($colonnes);

        if (($request->filled('date_debut') || $request->filled('date_fin'))
            && !in_array('paiement_periode', $colonnesChoisies)) {
            $colonnesChoisies[] = 'paiement_periode';
        }

        $dossiers         = $this->getDossiers($request);

        $paiementsPeriode         = $this->getPaiementsPeriode($request, $dossiers);
        $detailsPaiementsPeriode  = $this->getDetailsPaiementsPeriode($request, $dossiers);

        $totaux = $this->getTotaux($dossiers, $paiementsPeriode);

        return view('admin.rapport.index', compact(
            'options', 'dossiers', 'totaux',
            'colonnes', 'colonnesChoisies',
            'paiementsPeriode', 'detailsPaiementsPeriode'
        ));
    }

    public function sauvegarder(Request $request)
    {
        $request->validate([
            'titre'       => 'required|string|max:255',
            'description' => 'nullable|string',
        ]);

        $dossiers                = $this->getDossiers($request);
        $paiementsPeriode        = $this->getPaiementsPeriode($request, $dossiers);
        $detailsPaiementsPeriode = $this->getDetailsPaiementsPeriode($request, $dossiers);
        $totaux                  = $this->getTotaux($dossiers, $paiementsPeriode);
        $colonnesChoisies        = $request->colonnes ?? array_keys($this->getOptions()['colonnes']);
        $rapport_titre           = $request->titre;
        $rapport_description     = $request->description ?? '';

        $colonnesPdf = array_values(array_diff($colonnesChoisies, self::COLONNES_EXCLUES_PDF));

        $nbColonnes = count($colonnesPdf);
        $format     = $nbColonnes > 15 ? 'a3' : 'a4';

        $pdf = Pdf::loadView('admin.rapport.pdf', [
            'dossiers'                => $dossiers,
            'totaux'                  => $totaux,
            'rapport_titre'           => $rapport_titre,
            'rapport_description'     => $rapport_description,
            'paiementsPeriode'        => $paiementsPeriode,
            'detailsPaiementsPeriode' => $detailsPaiementsPeriode,
            'colonnesChoisies'        => $colonnesPdf,
            'colonnes'                => $this->getOptions()['colonnes'],
        ])->setPaper($format, 'landscape')->setOptions(['defaultFont' => 'sans-serif']);

        $filename = 'rapport_' . now()->format('Y-m-d_His') . '.pdf';
        $path     = 'rapports/' . $filename;
        Storage::disk('public')->put($path, $pdf->output());

        Rapport::create([
            'titre'       => $request->titre,
            'description' => $request->description,
            'filtres'     => $request->except(['_token', 'titre', 'description']),
            'fichier_pdf' => $path,
        ]);

        return redirect()->route('rapport.liste')->with('success', 'Rapport sauvegardé');
    }

    public function liste()
    {
        $rapports = Rapport::latest()->paginate(20);
        return view('admin.rapport.liste', compact('rapports'));
    }

    public function destroy($id)
    {
        $rapport = Rapport::findOrFail($id);
        if ($rapport->fichier_pdf) Storage::disk('public')->delete($rapport->fichier_pdf);
        $rapport->delete();
        return back()->with('success', 'Rapport supprimé');
    }

    public function export(Request $request)
    {
        $dossiers                = $this->getDossiers($request);
        $paiementsPeriode        = $this->getPaiementsPeriode($request, $dossiers);
        $detailsPaiementsPeriode = $this->getDetailsPaiementsPeriode($request, $dossiers);
        $totaux                  = $this->getTotaux($dossiers, $paiementsPeriode);
        $colonnesChoisies        = $request->colonnes ?? array_keys($this->getOptions()['colonnes']);
        $type                    = $request->get('type', 'pdf');
        $rapport_titre           = $request->titre ?? 'Rapport EDEN GROUP';
        $rapport_description     = $request->description ?? '';

        if ($type === 'pdf') {
            $colonnesPdf = array_values(array_diff($colonnesChoisies, self::COLONNES_EXCLUES_PDF));

            $nbColonnes = count($colonnesPdf);
            $format     = $nbColonnes > 15 ? 'a3' : 'a4';

            $pdf = Pdf::loadView('admin.rapport.pdf', [
                'dossiers'                => $dossiers,
                'totaux'                  => $totaux,
                'rapport_titre'           => $rapport_titre,
                'rapport_description'     => $rapport_description,
                'paiementsPeriode'        => $paiementsPeriode,
                'detailsPaiementsPeriode' => $detailsPaiementsPeriode,
                'colonnesChoisies'        => $colonnesPdf,
                'colonnes'                => $this->getOptions()['colonnes'],
            ])->setPaper($format, 'landscape')->setOptions(['defaultFont' => 'sans-serif']);

            return $pdf->download('rapport_' . now()->format('Y-m-d') . '.pdf');
        }

        if ($type === 'excel') {
            return $this->exportCsv($dossiers, $totaux, $colonnesChoisies, $paiementsPeriode);
        }
    }

    /**
     * ✅ NOUVEAU — PDF « Meilleurs par catégorie ».
     * Pour chaque catégorie cochée : classement du plus grand au plus petit
     * nombre de dossiers liés. Les filtres du rapport sont appliqués.
     */
    public function exportMeilleurs(Request $request)
    {
        $request->validate([
            'categories_meilleurs'   => ['required', 'array', 'min:1'],
            'categories_meilleurs.*' => ['in:' . implode(',', array_keys(self::CATEGORIES_MEILLEURS))],
            'top'                    => ['nullable', 'integer', 'in:0,3,5,10,20'],
        ], [
            'categories_meilleurs.required' => 'Sélectionnez au moins une catégorie.',
            'categories_meilleurs.min'      => 'Sélectionnez au moins une catégorie.',
        ]);

        // On garde l'ordre défini dans la constante
        $categories = array_values(array_intersect(
            array_keys(self::CATEGORIES_MEILLEURS),
            $request->categories_meilleurs
        ));

        $top      = (int) $request->input('top', 0);
        $dossiers = $this->getDossiers($request);

        $resultats = $this->calculerMeilleurs($dossiers, $categories, $top);

        $periode = null;
        if ($request->filled('date_debut') || $request->filled('date_fin')) {
            $debut = $request->filled('date_debut') ? \Carbon\Carbon::parse($request->date_debut)->format('d/m/Y') : '…';
            $fin   = $request->filled('date_fin')   ? \Carbon\Carbon::parse($request->date_fin)->format('d/m/Y')   : '…';
            $periode = "Période paiements : du {$debut} au {$fin}";
        }

        $pdf = Pdf::loadView('admin.rapport.meilleurs', [
            'resultats'     => $resultats,
            'totalDossiers' => $dossiers->count(),
            'top'           => $top,
            'periode'       => $periode,
            'genereLe'      => now()->format('d/m/Y à H:i'),
        ])->setPaper('a4', 'portrait');

        return $pdf->download('meilleurs_par_categorie_' . now()->format('Y-m-d') . '.pdf');
    }

    /**
     * ✅ NOUVEAU — Calcule le classement de chaque catégorie.
     */
    private function calculerMeilleurs($dossiers, array $categories, int $top = 0): array
    {
        // Relations nécessaires pour Site et TF (non chargées par getDossiers)
        $dossiers->loadMissing(['affectations.site', 'affectations.tf', 'beneficiaires', 'client']);

        $resultats = [];

        foreach ($categories as $cat) {
            $compteurs = [];
            $sans      = 0;

            foreach ($dossiers as $d) {
                $cibles = $this->extraireCibles($d, $cat);

                if (empty($cibles)) {
                    $sans++;
                    continue;
                }

                // Chaque dossier compte une seule fois par cible
                foreach ($cibles as $cle => $nom) {
                    if (!isset($compteurs[$cle])) {
                        $compteurs[$cle] = ['nom' => $nom, 'nb' => 0];
                    }
                    $compteurs[$cle]['nb']++;
                }
            }

            $liste = array_values($compteurs);

            // Tri : plus de dossiers d'abord, puis ordre alphabétique
            usort($liste, function ($a, $b) {
                return ($b['nb'] <=> $a['nb']) ?: strnatcasecmp($a['nom'], $b['nom']);
            });

            // Rang (les ex-aequo partagent le même rang)
            $rang = 0;
            $prec = null;
            foreach ($liste as $i => &$ligne) {
                if ($ligne['nb'] !== $prec) {
                    $rang = $i + 1;
                    $prec = $ligne['nb'];
                }
                $ligne['rang'] = $rang;
            }
            unset($ligne);

            $nbEntites = count($liste);
            $max       = $nbEntites > 0 ? $liste[0]['nb'] : 0;

            if ($top > 0) {
                $liste = array_slice($liste, 0, $top);
            }

            $resultats[] = [
                'cle'       => $cat,
                'label'     => self::CATEGORIES_MEILLEURS[$cat],
                'lignes'    => $liste,
                'max'       => $max,
                'nb_entites' => $nbEntites,
                'sans'      => $sans,
            ];
        }

        return $resultats;
    }

    /**
     * ✅ NOUVEAU — Retourne les cibles [clé => nom] d'un dossier pour une catégorie.
     */
    private function extraireCibles($d, string $cat): array
    {
        switch ($cat) {
            case 'commercial':
                return $d->commercial ? [$d->commercial->id => $d->commercial->name] : [];

            case 'facilitateur':
                return $d->facilitateur ? [$d->facilitateur->id => $d->facilitateur->nom] : [];

            case 'chauffeur':
                return $d->conducteur ? [$d->conducteur->id => $d->conducteur->nom] : [];

            case 'agent':
                return $d->agentCommercial ? [$d->agentCommercial->id => $d->agentCommercial->nom] : [];

            case 'agence':
                return $d->agence ? [$d->agence->id => $d->agence->nom] : [];

            case 'site':
                return $d->affectations
                    ->where('statut', 'actif')
                    ->filter(fn ($a) => $a->site)
                    ->mapWithKeys(fn ($a) => [$a->site->id => $a->site->name])
                    ->all();

            case 'tf':
                return $d->affectations
                    ->where('statut', 'actif')
                    ->filter(fn ($a) => $a->tf)
                    ->mapWithKeys(fn ($a) => [$a->tf->id => $a->tf->title])
                    ->all();

            case 'sexe':
                $labels = ['masculin' => 'Masculin', 'feminin' => 'Féminin'];
                $sexes  = [];

                if ($d->beneficiaires->isNotEmpty()) {
                    foreach ($d->beneficiaires as $benef) {
                        $s = $benef->sexe ?: $d->client?->sexe;
                        if (isset($labels[$s])) {
                            $sexes[$s] = $labels[$s];
                        }
                    }
                } else {
                    $s = $d->client?->sexe;
                    if (isset($labels[$s])) {
                        $sexes[$s] = $labels[$s];
                    }
                }

                return $sexes;
        }

        return [];
    }

    private function exportCsv($dossiers, $totaux, $colonnesChoisies, array $paiementsPeriode = [])
    {
        $allColonnes = $this->getOptions()['colonnes'];
        $headers     = array_values(array_intersect_key($allColonnes, array_flip($colonnesChoisies)));

        $callback = function() use ($dossiers, $headers, $colonnesChoisies, $paiementsPeriode) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($file, $headers, ';');

            foreach ($dossiers as $d) {
                $payeSuperficie   = $d->paiements->sum('montant');
                $payeTechnique    = $d->paiementsTechniques->sum('montant');
                $payeLogistique   = $d->paiementsLogistiques?->sum('montant') ?? 0;
                $payeMorcellement = $d->paiementsMorcellements->sum('montant');
                $totalPaye        = $payeSuperficie + $payeTechnique + $payeLogistique + $payeMorcellement;

                $prixSuperficie   = $d->prix_superficie ?? 0;
                $prixTechnique    = $d->prix_technique ?? 0;
                $prixLogistique   = $d->prix_logistique ?? 0;
                $prixMorcellement = $d->prix_morcellement ?? 0;
                $totalPrix        = $prixSuperficie + $prixTechnique + $prixLogistique + $prixMorcellement;
                $totalReste       = max(0, $totalPrix - $totalPaye);
                $progression      = $totalPrix > 0 ? round(($totalPaye / $totalPrix) * 100) : 0;

                $payePeriode      = $paiementsPeriode[$d->id] ?? 0;

                $benefs = $d->beneficiaires ?? collect();

                if ($benefs->isEmpty()) {
                    $row = [];
                    foreach ($colonnesChoisies as $col) {
                        $row[] = match($col) {
                            'client'             => $d->client?->name ?? '-',
                            'beneficiaire'       => '— Aucun bénéficiaire —',
                            'telephone'          => $d->client?->phone ?? '-',
                            'sexe'               => match($d->client?->sexe) {
                                'masculin' => 'Masculin',
                                'feminin'  => 'Féminin',
                                default    => '-'
                            },
                            'commercial'         => $d->commercial?->name ?? '-',
                            'facilitateur'       => $d->facilitateur?->nom ?? '-',
                            'chauffeur'          => $d->conducteur?->nom ?? '-',
                            'agent'              => $d->agentCommercial?->nom ?? '-',
                            'agence' => $d->agence?->nom ?? '-',
                            'grand_site_dossier' => $d->grandSite?->nom ?? '-',
                            'superficie'         => $d->superficie_voulue ?? 0,
                            'prix_superficie'    => $prixSuperficie,
                            'prix_technique'     => $prixTechnique,
                            'prix_logistique'    => $prixLogistique,
                            'prix_morcellement'  => $prixMorcellement,
                            'paye_superficie'    => $payeSuperficie,
                            'paye_technique'     => $payeTechnique,
                            'paye_logistique'    => $payeLogistique,
                            'paye_morcellement'  => $payeMorcellement,
                            'total_paye'         => $totalPaye,
                            'paiement_periode'   => $payePeriode,
                            'total_reste'        => $totalReste,
                            'progression'        => $progression . '%',
                            'date_implantation'  => '-',
                            'date_deja_implante' => '-',
                            'date_dossier_tech'  => '-',
                            'date_morcellement'  => '-',
                            'statut_dossier'     => 'Aucun bénéficiaire',
                            'nom_dossier'        => $d->nom_dossier ?? '-',
                            'grand_site'         => '-',
                            'site'               => '-',
                            'tf'                 => '-',
                            'bloc'               => '-',
                            'lot'                => '-',
                            default              => '-',
                        };
                    }
                    fputcsv($file, $row, ';');
                    continue;
                }

                foreach ($benefs as $benef) {
                    $benefAffs = $benef->affectations()
                        ->with(['lot', 'bloc', 'grandSite', 'tf', 'site'])
                        ->where('statut', 'actif')
                        ->get();

                    $etapeLabel = match($benef->etape_actuelle) {
                        'implantation_prevue' => 'Implantation prévue',
                        'deja_implante'       => 'Déjà implanté',
                        'dossier_technique'   => 'Dossier technique',
                        'morcellement'        => 'Morcellement',
                        default               => 'Non commencé',
                    };

                    $lots = $benefAffs->filter(fn($a) => $a->lot)
                                      ->map(fn($a) => strtoupper($a->lot->numero))
                                      ->implode(', ');

                    $row = [];
                    foreach ($colonnesChoisies as $col) {
                        $row[] = match($col) {
                            'grand_site'         => $benefAffs->pluck('grandSite.nom')->filter()->unique()->implode(', ') ?: '-',
                            'site'               => $benefAffs->pluck('site.name')->filter()->unique()->implode(', ') ?: '-',
                            'tf'                 => $benefAffs->pluck('tf.title')->filter()->unique()->implode(', ') ?: '-',
                            'bloc'               => $benefAffs->pluck('bloc.code')->filter()->unique()->implode(', ') ?: '-',
                            'lot'                => $lots ?: 'Sans lot',
                            'client'             => $d->client?->name ?? '-',
                            'beneficiaire'       => $benef->nom_avec_civilite ?? $benef->nom ?? '-',
                            'telephone'          => $benef->telephone ?? $d->client?->phone ?? '-',
                            'sexe'               => match($benef->sexe ?? $d->client?->sexe) {
                                'masculin' => 'Masculin',
                                'feminin'  => 'Féminin',
                                default    => '-'
                            },
                            'commercial'         => $d->commercial?->name ?? '-',
                            'facilitateur'       => $d->facilitateur?->nom ?? '-',
                            'chauffeur'          => $d->conducteur?->nom ?? '-',
                            'agent'              => $d->agentCommercial?->nom ?? '-',
                            'direction'          => $d->direction ?? '-',
                            'grand_site_dossier' => $d->grandSite?->nom ?? '-',
                            'superficie'         => $d->superficie_voulue ?? 0,
                            'nom_dossier'        => $d->nom_dossier ?? '-',
                            'statut_dossier'     => $etapeLabel,
                            'prix_superficie'    => $prixSuperficie,
                            'prix_technique'     => $prixTechnique,
                            'prix_logistique'    => $prixLogistique,
                            'prix_morcellement'  => $prixMorcellement,
                            'paye_superficie'    => $payeSuperficie,
                            'paye_technique'     => $payeTechnique,
                            'paye_logistique'    => $payeLogistique,
                            'paye_morcellement'  => $payeMorcellement,
                            'total_paye'         => $totalPaye,
                            'paiement_periode'   => $payePeriode,
                            'total_reste'        => $totalReste,
                            'progression'        => $progression . '%',
                            'date_implantation'  => $benef->implantation_prevue?->format('d/m/Y') ?? '-',
                            'date_deja_implante' => $benef->deja_implante?->format('d/m/Y') ?? '-',
                            'date_dossier_tech'  => $benef->dossier_technique?->format('d/m/Y') ?? '-',
                            'date_morcellement'  => $benef->morcellement?->format('d/m/Y') ?? '-',
                            default              => '-',
                        };
                    }
                    fputcsv($file, $row, ';');
                }
            }
            fclose($file);
        };

        return response()->stream($callback, 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="rapport_' . now()->format('Y-m-d') . '.csv"',
        ]);
    }

    private function utilisateur()
    {
        $user = auth()->user();

        if (!$user) {
            abort(403, 'Accès non autorisé.');
        }

        if (!$user->aAccesGlobal() && !$user->agence_id) {
            abort(403, 'Votre compte n’est associé à aucune agence.');
        }

        return $user;
    }

    private function appliquerFiltreAgence($query, Request $request)
    {
        $user = $this->utilisateur();

        // Admin ou accès global
        if ($user->aAccesGlobal()) {
            if (
                $request->filled('agences') &&
                is_array($request->agences) &&
                count($request->agences) > 0
            ) {
                $query->whereIn('agence_id', $request->agences);
            }

            return $query;
        }

        // Utilisateur ordinaire : son agence uniquement
        return $query->where('agence_id', $user->agence_id);
    }

}