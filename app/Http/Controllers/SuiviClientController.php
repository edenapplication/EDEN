<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Client;
use App\Models\DossierClient;
use App\Models\PaiementDossier;
use App\Models\Commercial;
use App\Models\Conducteur;
use App\Models\Facilitateur;
use App\Models\AgentCommercial;
use App\Models\GrandSite;
use App\Models\User;
use App\Models\Beneficiaire;
use App\Models\HistoriqueAffectation;
use App\Services\HistoriqueService;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;
use Barryvdh\DomPDF\Facade\Pdf;
use ZipArchive;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;

class SuiviClientController extends Controller
{
    public function create(Request $request)
    {
        $options  = $this->options();
        $clientId = $request->client_id;
        $clientPre= $clientId ? Client::find($clientId) : null;
        return view('admin.suivi_client.create', compact('options','clientPre'));
    }
    
    private function options(): array
    {
        return [
            'commerciaux'  => Commercial::orderBy('name')->get(),
            'conducteurs'  => Conducteur::orderBy('nom')->get(),
            'facilitateurs'=> Facilitateur::orderBy('nom')->get(),
            'agents'       => AgentCommercial::orderBy('nom')->get(),
            'grandsites'   => GrandSite::orderBy('nom')->get(),
            'directions'   => [
                'baffoussam'         => 'Baffoussam',
                'bagante'            => 'Bagante',
                'dschang'            => 'Dschang',
                'direction_generale' => 'Direction Générale',
            ],
        ];
    }

    // ════════════════════════════════════════════════════════════════
    // ✅ FACTORISATION DES FILTRES
    // ════════════════════════════════════════════════════════════════
    private function appliquerFiltres($query, Request $request)
    {
        // 🔍 Recherche
        if ($request->filled('q')) {
            $q = trim($request->q);
            $query->where(function($qry) use ($q) {
                $qry->where('name', 'LIKE', "%{$q}%")
                    ->orWhere('phone', 'LIKE', "%{$q}%")
                    ->orWhereHas('dossiers', function($dq) use ($q) {
                        $dq->where('nom_dossier', 'LIKE', "%{$q}%");
                    });
            });
        }

        // ✅ FILTRE SEXE
        if ($request->filled('sexe')) {
            if ($request->sexe == 'masculin') {
                $query->where('sexe', 'masculin');
            } elseif ($request->sexe == 'feminin') {
                $query->where('sexe', 'feminin');
            }
        }

        // 📅 Dates
        if ($request->filled('du'))
            $query->whereDate('created_at', '>=', $request->du);
        if ($request->filled('au'))
            $query->whereDate('created_at', '<=', $request->au);

        // 🏢 Grand Site
        if ($request->filled('grand_site_id')) {
            $query->whereHas('dossiers', fn($q) => 
                $q->where('grand_site_id', $request->grand_site_id));
        }

        // 🆕 Statut nouveau/ancien
        if ($request->filled('status')) {
            if ($request->status == 'new') {
                $query->where('is_new', true);
            } elseif ($request->status == 'old') {
                $query->where('is_new', false);
            }
        }

        // ✅ Filtre par lots affectés
        if ($request->filled('lots')) {
            if ($request->lots == 'avec') {
                $query->whereHas('dossiers.affectations');
            } elseif ($request->lots == 'sans') {
                $query->whereDoesntHave('dossiers.affectations');
            }
        }

        // ✅ Filtre par paiement technique soldé
        if ($request->filled('technique_solde')) {
            if ($request->technique_solde == 'solde') {
                $query->whereHas('dossiers', function($q) {
                    $q->whereRaw('COALESCE(prix_technique, 0) > 0')
                      ->whereRaw('(SELECT COALESCE(SUM(montant), 0) FROM paiements_techniques WHERE dossier_client_id = dossiers_clients.id) >= prix_technique');
                });
            } elseif ($request->technique_solde == 'non_solde') {
                $query->whereHas('dossiers', function($q) {
                    $q->whereRaw('COALESCE(prix_technique, 0) > 0')
                      ->whereRaw('(SELECT COALESCE(SUM(montant), 0) FROM paiements_techniques WHERE dossier_client_id = dossiers_clients.id) < prix_technique');
                });
            }
        }

        // ✅ Filtre par paiement morcellement soldé
        if ($request->filled('morcellement_solde')) {
            if ($request->morcellement_solde == 'solde') {
                $query->whereHas('dossiers', function($q) {
                    $q->whereRaw('COALESCE(prix_morcellement, 0) > 0')
                      ->whereRaw('(SELECT COALESCE(SUM(montant), 0) FROM paiements_morcellements WHERE dossier_client_id = dossiers_clients.id) >= prix_morcellement');
                });
            } elseif ($request->morcellement_solde == 'non_solde') {
                $query->whereHas('dossiers', function($q) {
                    $q->whereRaw('COALESCE(prix_morcellement, 0) > 0')
                      ->whereRaw('(SELECT COALESCE(SUM(montant), 0) FROM paiements_morcellements WHERE dossier_client_id = dossiers_clients.id) < prix_morcellement');
                });
            }
        }

        // ✅ Filtre par paiement dossier (superficie) soldé
        if ($request->filled('dossier_solde')) {
            if ($request->dossier_solde == 'solde') {
                $query->whereHas('dossiers', function($q) {
                    $q->whereRaw('COALESCE(prix_superficie, 0) > 0')
                      ->whereRaw('(SELECT COALESCE(SUM(montant), 0) FROM paiements_dossier WHERE dossier_client_id = dossiers_clients.id) >= prix_superficie');
                });
            } elseif ($request->dossier_solde == 'non_solde') {
                $query->whereHas('dossiers', function($q) {
                    $q->whereRaw('COALESCE(prix_superficie, 0) > 0')
                      ->whereRaw('(SELECT COALESCE(SUM(montant), 0) FROM paiements_dossier WHERE dossier_client_id = dossiers_clients.id) < prix_superficie');
                });
            }
        }

        if ($request->filled('benef_sexe')) {
    if (in_array($request->benef_sexe, ['masculin', 'feminin'])) {
        $query->whereHas('dossiers.beneficiaires', function($q) use ($request) {
            $q->where('sexe', $request->benef_sexe);
        });
    }
}

        // ✅ Filtre par paiement logistique soldé
        if ($request->filled('logistique_solde')) {
            if ($request->logistique_solde == 'solde') {
                $query->whereHas('dossiers', function($q) {
                    $q->whereRaw('COALESCE(prix_logistique, 0) > 0')
                      ->whereRaw('(SELECT COALESCE(SUM(montant), 0) FROM paiements_logistiques WHERE dossier_client_id = dossiers_clients.id) >= prix_logistique');
                });
            } elseif ($request->logistique_solde == 'non_solde') {
                $query->whereHas('dossiers', function($q) {
                    $q->whereRaw('COALESCE(prix_logistique, 0) > 0')
                      ->whereRaw('(SELECT COALESCE(SUM(montant), 0) FROM paiements_logistiques WHERE dossier_client_id = dossiers_clients.id) < prix_logistique');
                });
            }
        }

        return $query;
    }

    // ════════════════════════════════════════════════════════════════
    // INDEX
    // ════════════════════════════════════════════════════════════════
    public function index(Request $request)
    {
        $query = Client::with([
            'dossiers.grandSite',
            'dossiers.paiements',
            'dossiers.paiementsTechniques',
            'dossiers.paiementsMorcellements',
            'dossiers.paiementsLogistiques',
            'dossiers.affectations.grandSite',
            'dossiers.affectations.bloc',
            'dossiers.affectations.lot',
            'dossiers.affectations.beneficiaire',
            'dossiers.beneficiaires',
            'dossiers.beneficiaires.affectations.grandSite',
            'dossiers.beneficiaires.affectations.bloc',
            'dossiers.beneficiaires.affectations.lot',
            'dossiers.bons',
        ])->orderByDesc('created_at');

        $query = $this->appliquerFiltres($query, $request);

        $clients = $query->get();
        $grandSites = GrandSite::orderBy('nom')->get();

        return view('admin.suivi_client.index', compact('clients', 'grandSites'));
    }

    // ════════════════════════════════════════════════════════════════
    // ✅ EXPORT PDF (avec filtres factorisés)
    // ════════════════════════════════════════════════════════════════
    public function exportPdf(Request $request)
    {
        $query = Client::with([
            'dossiers.grandSite',
            'dossiers.affectations.grandSite',
            'dossiers.affectations.bloc',
            'dossiers.affectations.lot',
            'dossiers.affectations.beneficiaire',
            'dossiers.paiementsTechniques',
            'dossiers.paiementsMorcellements',
            'dossiers.paiements',
            'dossiers.paiementsLogistiques',
            'dossiers.beneficiaires',
            'dossiers.historiques.user',
        ]);

        $query = $this->appliquerFiltres($query, $request);
        $clients = $query->get();
        
        $data = [
            'clients' => $clients,
            'date_export' => now()->format('d/m/Y H:i'),
            'total_clients' => $clients->count(),
        ];

        $pdf = Pdf::loadView('admin.suivi_client.export_pdf', $data);
        $pdf->setPaper('A4', 'landscape');
        
        return $pdf->download('clients_export_' . now()->format('Y-m-d') . '.pdf');
    }

    // ════════════════════════════════════════════════════════════════
    // ✅ EXPORT PDF DES CLIENTS SÉLECTIONNÉS
    // ════════════════════════════════════════════════════════════════
    public function exportPdfSelected(Request $request)
    {
        try {
            $ids = $request->input('ids', []);
            if (empty($ids)) {
                return response()->json(['error' => 'Aucun client sélectionné'], 400);
            }

            $clients = Client::with([
                'dossiers.grandSite',
                'dossiers.affectations.grandSite',
                'dossiers.affectations.bloc',
                'dossiers.affectations.lot',
                'dossiers.affectations.beneficiaire',
                'dossiers.paiementsTechniques',
                'dossiers.paiementsMorcellements',
                'dossiers.paiements',
                'dossiers.paiementsLogistiques',
                'dossiers.beneficiaires',
                'dossiers.historiques.user',
            ])->whereIn('id', $ids)->get();

            $data = [
                'clients' => $clients,
                'date_export' => now()->format('d/m/Y H:i'),
                'total_clients' => $clients->count(),
                'titre' => 'Export sélectionné',
            ];

            $pdf = Pdf::loadView('admin.suivi_client.export_pdf', $data);
            $pdf->setPaper('A4', 'landscape');
            
            return $pdf->download('clients_selectionnes_' . now()->format('Y-m-d') . '.pdf');

        } catch (\Exception $e) {
            Log::error('Erreur exportPdfSelected: ' . $e->getMessage());
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    // ════════════════════════════════════════════════════════════════
    // ✅ WHATSAPP PAR DOSSIER
    // ════════════════════════════════════════════════════════════════
    public function whatsappDossier(DossierClient $dossier)
    {
        try {
            $dossier->load([
                'client',
                'grandSite',
                'beneficiaires',
                'affectations.lot',
                'affectations.beneficiaire',
            ]);

            $client = $dossier->client;

            $message  = "📢 *EDEN GROUP - Dossier client*\n\n";
            $message .= "👤 *Client :* " . ($client->name ?? '-') . "\n";
            $message .= "📞 *Tél :* " . ($client->phone ?? '-') . "\n";
            $message .= "📂 *Dossier :* " . $dossier->nom_dossier . "\n";
            $message .= "🏢 *Grand Site :* " . ($dossier->grandSite?->nom ?? '-') . "\n";
            $message .= "📐 *Superficie voulue :* " 
                      . number_format($dossier->superficie_voulue ?? 0, 0, ',', ' ') . " m²\n";

            // Bénéficiaires
            if ($dossier->beneficiaires->count() > 0) {
                $message .= "\n👥 *Bénéficiaires (" . $dossier->beneficiaires->count() . ") :*\n";
                foreach ($dossier->beneficiaires as $b) {
                    $message .= "  • " . $b->nom 
                              . " — " . number_format($b->superficie_attribuee, 0, ',', ' ') . " m²";
                    if ($b->lots_texte) {
                        $message .= " (Lots : " . $b->lots_texte . ")";
                    }
                    $message .= "\n";
                }
            }

            // Lots affectés
            if ($dossier->affectations->count() > 0) {
                $message .= "\n📦 *Lots affectés :* " . $dossier->affectations->count() . "\n";
                foreach ($dossier->affectations as $aff) {
                    $message .= "  • Lot " . ($aff->lot?->numero ?? '?')
                              . " (Bloc " . ($aff->bloc?->code ?? '-') . ")";
                    if ($aff->beneficiaire) {
                        $message .= " → " . $aff->beneficiaire->nom;
                    }
                    $message .= "\n";
                }
            }

            // Paiements
            $totalDossier   = $dossier->paiements->sum('montant');
            $totalTechnique = $dossier->paiementsTechniques->sum('montant');
            $totalMorcel    = $dossier->paiementsMorcellements->sum('montant');
            $totalLogi      = $dossier->paiementsLogistiques?->sum('montant') ?? 0;
            $totalPaye      = $totalDossier + $totalTechnique + $totalMorcel + $totalLogi;

            $message .= "\n💰 *Paiements :*\n";
            $message .= "  • Dossier : " . number_format($totalDossier, 0, ',', ' ') . " FCFA\n";
            $message .= "  • Technique : " . number_format($totalTechnique, 0, ',', ' ') . " FCFA\n";
            $message .= "  • Logistique : " . number_format($totalLogi, 0, ',', ' ') . " FCFA\n";
            $message .= "  • Morcellement : " . number_format($totalMorcel, 0, ',', ' ') . " FCFA\n";
            $message .= "  *TOTAL : " . number_format($totalPaye, 0, ',', ' ') . " FCFA*\n";

            $message .= "\n📅 " . now()->format('d/m/Y à H:i');
            $message .= "\n🔗 EDEN GROUP";

            $whatsappNumber = '237653350503';
            $url = "https://wa.me/{$whatsappNumber}?text=" . urlencode($message);

            return response()->json([
                'success'      => true,
                'whatsapp_url' => $url,
                'message'      => $message,
            ]);

        } catch (\Exception $e) {
            Log::error('Erreur whatsappDossier: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    // ════════════════════════════════════════════════════════════════
    // EXPORTER LES DOCUMENTS D'UN CLIENT
    // ════════════════════════════════════════════════════════════════
    public function exportDocuments($clientId)
    {
        try {
            $client = Client::with(['dossiers.beneficiaires'])->findOrFail($clientId);
            $documents = [];

            foreach ($client->dossiers as $dossier) {
                if ($dossier->cni_images) {
                    foreach ($dossier->cni_images as $cni) {
                        $path = storage_path('app/public/' . $cni);
                        if (file_exists($path)) {
                            $documents[] = [
                                'name' => 'CNI_' . $client->name . '_' . basename($cni),
                                'path' => $path,
                                'url'  => asset('storage/' . $cni),
                                'type' => 'cni',
                            ];
                        }
                    }
                }

                foreach ($dossier->beneficiaires as $b) {
                    if ($b->cni_path) {
                        $path = storage_path('app/public/' . $b->cni_path);
                        if (file_exists($path)) {
                            $documents[] = [
                                'name' => 'CNI_BENEF_' . $b->nom . '_' . basename($b->cni_path),
                                'path' => $path,
                                'url'  => asset('storage/' . $b->cni_path),
                                'type' => 'cni_beneficiaire',
                            ];
                        }
                    }
                }
            }

            return response()->json([
                'success' => true,
                'client_name' => $client->name,
                'documents_count' => count($documents),
                'documents' => $documents,
            ]);

        } catch (\Exception $e) {
            Log::error('Erreur exportDocuments: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    // ════════════════════════════════════════════════════════════════
    // TÉLÉCHARGER LES DOCUMENTS EN ZIP
    // ════════════════════════════════════════════════════════════════
    public function downloadDocumentsZip(Request $request)
    {
        try {
            $documents = $request->input('documents', []);
            
            if (empty($documents)) {
                return response()->json(['error' => 'Aucun document'], 400);
            }

            $zipFileName = 'documents_clients_' . now()->format('Y-m-d_H-i-s') . '.zip';
            $zipPath = storage_path('app/temp/' . $zipFileName);
            
            if (!file_exists(storage_path('app/temp'))) {
                mkdir(storage_path('app/temp'), 0755, true);
            }

            $zip = new ZipArchive();
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new \Exception('Impossible de créer le fichier ZIP');
            }

            foreach ($documents as $doc) {
                if (isset($doc['path']) && file_exists($doc['path'])) {
                    $name = isset($doc['name']) ? $doc['name'] : basename($doc['path']);
                    $zip->addFile($doc['path'], $name);
                }
            }

            $zip->close();

            return response()->download($zipPath, $zipFileName)->deleteFileAfterSend(true);

        } catch (\Exception $e) {
            Log::error('Erreur downloadDocumentsZip: ' . $e->getMessage());
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    // ════════════════════════════════════════════════════════════════
    // STORE
    // ════════════════════════════════════════════════════════════════
   public function store(Request $request)
{
    try {
        $request->validate([
            'name'               => 'required|string|max:255',
            'phone'              => 'required|string',
            'nom_dossier'        => 'required|string|max:255',
            'commercial_id'      => 'nullable|exists:commerciaux,id',
            'conducteur_id'      => 'nullable|exists:conducteurs,id',
            'facilitateur_id'    => 'nullable|exists:facilitateurs,id',
            'agent_commercial_id'=> 'nullable|exists:agents_commerciaux,id',
            'grand_site_id'      => 'nullable|exists:grand_sites,id',
            'direction'          => 'nullable|string',
            'superficie_voulue'  => 'nullable|numeric',
            'prix_superficie'    => 'required|numeric|min:0',
            'prix_technique'     => 'required|numeric|min:0',
            'prix_logistique'    => 'required|numeric|min:0',
            'prix_morcellement'  => 'nullable|numeric|min:0',
            'cni_images'         => 'nullable|array',
            'cni_images.*'       => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:10240',
            'sexe'               => 'nullable|in:masculin,feminin',
        ]);

        // ═══════════════════════════════════════════════════════════
        // ✅ RECHERCHE PAR (NOM + TÉLÉPHONE) — insensible à la casse
        //    → Si existe : on réutilise le client (nouveau dossier)
        //    → Sinon : on crée un nouveau client
        // ═══════════════════════════════════════════════════════════
        $client = Client::where('phone', $request->phone)
            ->whereRaw('LOWER(TRIM(name)) = ?', [strtolower(trim($request->name))])
            ->first();

        $clientExistait = $client !== null;

        if (!$client) {
            $client = Client::create([
                'phone'  => $request->phone,
                'name'   => $request->name,
                'is_new' => true,
                'sexe'   => $request->sexe,
            ]);
        }

        // ═══════════════════════════════════════════════════════════
        // GESTION DES ACTEURS (agent, conducteur, facilitateur)
        // ═══════════════════════════════════════════════════════════
        $agentId = $request->agent_commercial_id;
        if (!$agentId && $request->agent_nom) {
            $a = AgentCommercial::create([
                'nom'    => $request->agent_nom,
                'numero' => $request->agent_numero,
            ]);
            $agentId = $a->id;
        }

        $conducteurId = $request->conducteur_id;
        if (!$conducteurId && $request->conducteur_nom) {
            $c = Conducteur::create([
                'nom'    => $request->conducteur_nom,
                'numero' => $request->conducteur_numero,
            ]);
            $conducteurId = $c->id;
        }

        $facilitateurId = $request->facilitateur_id;
        if (!$facilitateurId && $request->facilitateur_nom) {
            $f = Facilitateur::create([
                'nom'    => $request->facilitateur_nom,
                'numero' => $request->facilitateur_numero,
            ]);
            $facilitateurId = $f->id;
        }

        // ═══════════════════════════════════════════════════════════
        // UPLOAD DES CNI
        // ═══════════════════════════════════════════════════════════
        $cniImages = [];
        if ($request->hasFile('cni_images')) {
            foreach ($request->file('cni_images') as $file) {
                if ($file && $file->isValid()) {
                    $path = $file->store('cni', 'public');
                    if ($path) {
                        $cniImages[] = $path;
                    }
                }
            }
        }

        // ═══════════════════════════════════════════════════════════
        // CRÉATION DU DOSSIER
        // ═══════════════════════════════════════════════════════════
        DossierClient::create([
            'client_id'          => $client->id,
            'nom_dossier'        => $request->nom_dossier,
            'commercial_id'      => $request->commercial_id,
            'conducteur_id'      => $conducteurId,
            'facilitateur_id'    => $facilitateurId,
            'agent_commercial_id'=> $agentId,
            'grand_site_id'      => $request->grand_site_id,
            'direction'          => $request->direction,
            'superficie_voulue'  => $request->superficie_voulue,
            'prix_superficie'    => $request->prix_superficie,
            'prix_technique'     => $request->prix_technique,
            'prix_logistique'    => $request->prix_logistique,
            'prix_morcellement'  => $request->prix_morcellement ?? 0,
            'cni_images'         => $cniImages,
        ]);

        // ═══════════════════════════════════════════════════════════
        // MESSAGE DE SUCCÈS ADAPTÉ
        // ═══════════════════════════════════════════════════════════
        $message = $clientExistait
            ? '✅ Nouveau dossier ajouté au client existant « ' . $client->name . ' »'
            : '✅ Client et dossier créés avec succès';

        return redirect()->route('suivi-client.show', $client->id)
                         ->with('success', $message);

    } catch (\Illuminate\Validation\ValidationException $e) {
        return back()->withErrors($e->errors())->withInput();

    } catch (\Exception $e) {
        Log::error('Erreur création dossier: ' . $e->getMessage());
        return back()->withInput()->with('error', 'Erreur : ' . $e->getMessage());
    }
}

    // ════════════════════════════════════════════════════════════════
    // SHOW
    // ════════════════════════════════════════════════════════════════
    public function show($id)
    {
        try {
            $client = Client::with([
                'dossiers.commercial',
                'dossiers.conducteur',
                'dossiers.facilitateur',
                'dossiers.agentCommercial',
                'dossiers.grandSite',
                'dossiers.paiements',
                'dossiers.paiementsTechniques',
                'dossiers.paiementsMorcellements',
                'dossiers.paiementsLogistiques',
                'dossiers.bons',
                'dossiers.beneficiaires',
                'dossiers.beneficiaires.affectations.grandSite',
                'dossiers.beneficiaires.affectations.bloc',
                'dossiers.beneficiaires.affectations.lot',
                'dossiers.beneficiaires.dossier',              // ✅ AJOUT — pour l'accesseur est_porteur
    'dossiers.beneficiaires.affectations',         // ✅ AJOUT — pour superficie_effective
    'dossiers.beneficiaires.affectations.lot',     // ✅ AJOUT — pour superficie_affectee_lots
                'dossiers.historiques.user',
                'dossiers.affectations.grandSite',
                'dossiers.affectations.bloc',
                'dossiers.affectations.lot',
                'dossiers.affectations.beneficiaire',
                'lots.tf.site.grandSite',
                'lots.dossier',
                'visites.visiteur',
                'visites.grandSite',
                'visites.site',
            ])->findOrFail($id);

            $dossier = $client->dossiers->first();
            $affectations = $dossier ? $dossier->affectations : collect();

            if ($dossier && $dossier->cni_images) {
                $cnisValides = [];
                foreach ($dossier->cni_images as $img) {
                    if (file_exists(storage_path('app/public/' . $img))) {
                        $cnisValides[] = $img;
                    }
                }
                $dossier->cni_images = $cnisValides;
            }

            return view('admin.suivi_client.show', compact('client', 'affectations', 'dossier'));

        } catch (\Exception $e) {
            Log::error('Erreur show client ' . $id . ': ' . $e->getMessage());
            return back()->with('error', 'Erreur lors du chargement du client: ' . $e->getMessage());
        }
    }

    // ════════════════════════════════════════════════════════════════
    // EDIT
    // ════════════════════════════════════════════════════════════════
    public function edit(Request $request, $id)
    {
        $client    = Client::with('dossiers')->findOrFail($id);
        $options   = $this->options();
        $clientPre = null;
        $dossierId = $request->dossier_id ?? $client->dossiers->first()?->id;
        $dossier   = $client->dossiers->firstWhere('id', $dossierId)
                     ?? $client->dossiers->first();

        return view('admin.suivi_client.edit', compact('client','options','clientPre','dossier'));
    }

    // ════════════════════════════════════════════════════════════════
    // UPDATE
    // ════════════════════════════════════════════════════════════════
    public function update(Request $request, $id)
    {
        try {
            $client = Client::findOrFail($id);

            $request->validate([
                'name'               => 'nullable|string|max:255',
                'phone'              => 'nullable|string',
                'nom_dossier'        => 'required|string|max:255',
                'commercial_id'      => 'nullable|exists:commerciaux,id',
                'conducteur_id'      => 'nullable|exists:conducteurs,id',
                'facilitateur_id'    => 'nullable|exists:facilitateurs,id',
                'agent_commercial_id'=> 'nullable|exists:agents_commerciaux,id',
                'grand_site_id'      => 'nullable|exists:grand_sites,id',
                'direction'          => 'nullable|string',
                'superficie_voulue'  => 'nullable|numeric',
                'prix_superficie'    => 'required|numeric|min:0',
                'prix_technique'     => 'required|numeric|min:0',
                'prix_logistique'    => 'required|numeric|min:0',
                'prix_morcellement'  => 'nullable|numeric|min:0',
                'cni_images.*'       => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:10240',
                'sexe'               => 'nullable|in:masculin,feminin',
            ]);

            $updateData = [];
            if ($request->filled('phone')) $updateData['phone'] = $request->phone;
            if ($request->filled('name'))  $updateData['name']  = $request->name;
            if ($request->filled('sexe'))  $updateData['sexe']  = $request->sexe;
            if (!empty($updateData)) $client->update($updateData);

            $agentId = $request->agent_commercial_id;
            if (!$agentId && $request->agent_nom) {
                $a = AgentCommercial::create(['nom' => $request->agent_nom, 'numero' => $request->agent_numero]);
                $agentId = $a->id;
            }

            $conducteurId = $request->conducteur_id;
            if (!$conducteurId && $request->conducteur_nom) {
                $c = Conducteur::create(['nom' => $request->conducteur_nom, 'numero' => $request->conducteur_numero]);
                $conducteurId = $c->id;
            }

            $facilitateurId = $request->facilitateur_id;
            if (!$facilitateurId && $request->facilitateur_nom) {
                $f = Facilitateur::create(['nom' => $request->facilitateur_nom, 'numero' => $request->facilitateur_numero]);
                $facilitateurId = $f->id;
            }

            $dossierId = $request->dossier_id ?? $client->dossiers->first()?->id;
            if ($dossierId) {
                $dossier = DossierClient::where('id', $dossierId)
                    ->where('client_id', $client->id)
                    ->firstOrFail();

                $cniImages = $dossier->cni_images ?? [];
                
                if ($request->hasFile('cni_images')) {
                    if (!empty($cniImages)) {
                        foreach ($cniImages as $oldImage) {
                            $oldPath = storage_path('app/public/' . $oldImage);
                            if (file_exists($oldPath)) {
                                unlink($oldPath);
                            }
                        }
                    }
                    
                    $cniImages = [];
                    foreach ($request->file('cni_images') as $file) {
                        $path = $file->store('cni', 'public');
                        if ($path) {
                            $cniImages[] = $path;
                        }
                    }
                }

                $dossier->update([
                    'nom_dossier'        => $request->nom_dossier,
                    'commercial_id'      => $request->commercial_id,
                    'conducteur_id'      => $conducteurId,
                    'facilitateur_id'    => $facilitateurId,
                    'agent_commercial_id'=> $agentId,
                    'grand_site_id'      => $request->grand_site_id,
                    'direction'          => $request->direction,
                    'superficie_voulue'  => $request->superficie_voulue,
                    'prix_superficie'    => $request->prix_superficie,
                    'prix_technique'     => $request->prix_technique,
                    'prix_logistique'    => $request->prix_logistique,
                    'prix_morcellement'  => $request->prix_morcellement ?? 0,
                    'cni_images'         => $cniImages,
                ]);
            }

            return redirect()->route('suivi-client.show', $client->id)
                             ->with('success', 'Mis à jour avec succès');

        } catch (\Exception $e) {
            Log::error('Erreur mise à jour dossier: ' . $e->getMessage());
            return back()->withInput()->with('error', 'Erreur : ' . $e->getMessage());
        }
    }

    // ════════════════════════════════════════════════════════════════
    // MODIFIER NOM
    // ════════════════════════════════════════════════════════════════
    public function modifierNom(Request $request, $clientId)
    {
        $request->validate(['nom' => 'required|string|max:150']);
        $client = Client::findOrFail($clientId);
        $client->update(['name' => $request->nom]);
        return response()->json(['success' => true, 'nom' => $client->name]);
    }

    // ════════════════════════════════════════════════════════════════
    // DESTROY
    // ════════════════════════════════════════════════════════════════
    public function destroy($id)
    {
        $client = Client::findOrFail($id);
        $client->dossiers()->delete();
        $client->delete();
        return redirect()->route('suivi-client.index')->with('success', 'Client supprimé');
    }

    // ════════════════════════════════════════════════════════════════
    // DESTROY DOSSIER
    // ════════════════════════════════════════════════════════════════
    public function destroyDossier(DossierClient $dossier)
    {
        $client = $dossier->client;
        
        if ($dossier->cni_images) {
            foreach ($dossier->cni_images as $image) {
                $path = storage_path('app/public/' . $image);
                if (file_exists($path)) {
                    unlink($path);
                }
            }
        }

        foreach ($dossier->beneficiaires as $b) {
            if ($b->cni_path) {
                Storage::disk('public')->delete($b->cni_path);
            }
        }
        
        $dossier->paiements()->delete();
        $dossier->paiementsTechniques()->delete();
        $dossier->paiementsMorcellements()->delete();
        $dossier->beneficiaires()->delete();
        $dossier->delete();

        return redirect()
            ->route('suivi-client.show', $client->id)
            ->with('success', 'Dossier supprimé avec succès.');
    }

    // ════════════════════════════════════════════════════════════════
    // DOSSIERS API
    // ════════════════════════════════════════════════════════════════
    public function dossiers($id)
    {
        $client = Client::with('dossiers')->findOrFail($id);
        return response()->json($client->dossiers);
    }

    // ════════════════════════════════════════════════════════════════
    // MAJ ÉTAPE (DOSSIER)
    // ════════════════════════════════════════════════════════════════
    public function majEtape(Request $request, DossierClient $dossier)
    {
        try {
            $etape = $request->input('etape');
            $date = $request->input('date');
            $active = $request->input('active');

            if (!$etape || !in_array($etape, ['implantation_prevue', 'deja_implante', 'dossier_technique', 'morcellement'])) {
                return response()->json(['success' => false, 'message' => 'Étape invalide'], 400);
            }

            $etapesConfig = DossierClient::etapesConfig();
            $champDate = $etapesConfig[$etape]['champ'];

            if ($active && !$date) {
                return response()->json(['success' => false, 'message' => 'Une date est requise pour activer une étape'], 400);
            }

            if ($active && $date) {
                $dossier->$champDate = $date;
            } else {
                $dossier->$champDate = null;
            }

            $etapesOrdre = DossierClient::etapesOrdre();
            $ordreEtape = $etapesOrdre[$etape];

            if ($active && $date) {
                $dossier->etape_actuelle = $etape;
            } else {
                $nouvelleEtape = null;
                foreach ($etapesOrdre as $cle => $ordre) {
                    if ($ordre < $ordreEtape) {
                        $champ = $etapesConfig[$cle]['champ'];
                        if ($dossier->$champ) {
                            $nouvelleEtape = $cle;
                        }
                    }
                }
                $dossier->etape_actuelle = $nouvelleEtape;
            }

            $dossier->save();

            $dates = [];
            foreach ($etapesConfig as $cle => $cfg) {
                $champ = $cfg['champ'];
                $dates[$cle] = $dossier->$champ ? $dossier->$champ->format('d/m/Y') : null;
            }

            return response()->json([
                'success' => true,
                'etape_actuelle' => $dossier->etape_actuelle,
                'dates' => $dates,
            ]);

        } catch (\Exception $e) {
            Log::error('Erreur majEtape: ' . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    // ════════════════════════════════════════════════════════════════
    // TOGGLE NEW STATUS
    // ════════════════════════════════════════════════════════════════
    public function toggleNew($clientId)
    {
        try {
            $client = Client::findOrFail($clientId);
            $isNew = $client->toggleNew();

            return response()->json([
                'success' => true,
                'is_new' => $isNew,
                'message' => $isNew ? 'Client marqué comme nouveau' : 'Statut "nouveau" retiré',
                'badge' => $client->is_new_badge,
            ]);

        } catch (\Exception $e) {
            Log::error('Erreur toggleNew: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Erreur : ' . $e->getMessage(),
            ], 500);
        }
    }

    // ════════════════════════════════════════════════════════════════
    // ACTIONS GROUPÉES
    // ════════════════════════════════════════════════════════════════
    public function actionsGroup(Request $request)
    {
        try {
            $ids = $request->input('ids', []);
            $action = $request->input('action');
            
            if (empty($ids)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aucun client sélectionné'
                ], 400);
            }

            $clients = Client::whereIn('id', $ids)->get();
            
            switch ($action) {
                case 'toggle_new':
                    foreach ($clients as $client) {
                        $client->toggleNew();
                    }
                    $message = count($ids) . ' client(s) marqué(s) comme ' . ($clients->first()->is_new ? 'nouveau' : 'ancien');
                    break;
                    
                case 'mark_as_new':
                    foreach ($clients as $client) {
                        $client->markAsNew();
                    }
                    $message = count($ids) . ' client(s) marqué(s) comme nouveau(x)';
                    break;
                    
                case 'mark_as_old':
                    foreach ($clients as $client) {
                        $client->markAsConfirmed();
                    }
                    $message = count($ids) . ' client(s) marqué(s) comme ancien(s)';
                    break;

                case 'set_masculin':
                    foreach ($clients as $client) {
                        $client->update(['sexe' => 'masculin']);
                    }
                    $message = count($ids) . ' client(s) marqué(s) comme Masculin';
                    break;
                    
                case 'set_feminin':
                    foreach ($clients as $client) {
                        $client->update(['sexe' => 'feminin']);
                    }
                    $message = count($ids) . ' client(s) marqué(s) comme Féminin';
                    break;
                    
                case 'delete':
                    foreach ($clients as $client) {
                        foreach ($client->dossiers as $dossier) {
                            if ($dossier->cni_images) {
                                foreach ($dossier->cni_images as $cni) {
                                    $path = storage_path('app/public/' . $cni);
                                    if (file_exists($path)) {
                                        unlink($path);
                                    }
                                }
                            }
                            foreach ($dossier->beneficiaires as $b) {
                                if ($b->cni_path) {
                                    Storage::disk('public')->delete($b->cni_path);
                                }
                            }
                        }
                        $client->dossiers()->delete();
                        $client->delete();
                    }
                    $message = count($ids) . ' client(s) supprimé(s)';
                    break;
                    
                case 'export_whatsapp':
                    return $this->exportWhatsApp($clients);
                    
                default:
                    return response()->json([
                        'success' => false,
                        'message' => 'Action non reconnue'
                    ], 400);
            }
            
            return response()->json([
                'success' => true,
                'message' => $message
            ]);
            
        } catch (\Exception $e) {
            Log::error('Erreur actions groupées: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Erreur : ' . $e->getMessage()
            ], 500);
        }
    }

    // ════════════════════════════════════════════════════════════════
    // EXPORT WHATSAPP (sélection multiple)
    // ════════════════════════════════════════════════════════════════
    public function exportWhatsApp($clients)
    {
        try {
            $whatsappNumber = '237653350503';

            $message = "📢 *EDEN GROUP - Nouveaux clients*\n\n";
            $message .= "Voici la liste des clients récents :\n\n";
            
            foreach ($clients as $index => $client) {
                $message .= ($index + 1) . ". *" . $client->name . "*\n";
                $message .= "   📞 Tél : " . ($client->phone ?? 'Non renseigné') . "\n";
                if ($client->is_new) {
                    $message .= "   🆕 *Nouveau client*\n";
                }
                if ($client->sexe) {
                    $message .= "   👤 Sexe : " . ($client->sexe == 'masculin' ? 'Masculin' : 'Féminin') . "\n";
                }
                if ($client->dossiers->count() > 0) {
                    $message .= "   📂 " . $client->dossiers->count() . " dossier(s)\n";
                }
                $message .= "\n";
            }
            
            $message .= "\n---\n";
            $message .= "📅 Envoyé le " . now()->format('d/m/Y à H:i');
            $message .= "\n🔗 EDEN GROUP - Suivi Client";
            
            $encodedMessage = urlencode($message);
            $whatsappUrl = "https://wa.me/{$whatsappNumber}?text={$encodedMessage}";
            
            return response()->json([
                'success' => true,
                'whatsapp_url' => $whatsappUrl,
                'message' => $message,
                'count' => $clients->count()
            ]);
            
        } catch (\Exception $e) {
            Log::error('Erreur export WhatsApp: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Erreur : ' . $e->getMessage()
            ], 500);
        }
    }

    public function whatsappClient(Client $client)
{
    $client->load(['dossiers.grandSite', 'dossiers.beneficiaires', 'dossiers.affectations.lot']);

    $message  = "📢 *EDEN GROUP - Client*\n\n";
    $message .= "👤 *" . $client->name . "*\n";
    $message .= "📞 " . ($client->phone ?? '-') . "\n";
    if ($client->sexe) {
        $message .= "👤 Sexe : " . ($client->sexe === 'masculin' ? 'Masculin' : 'Féminin') . "\n";
    }
    $message .= "📂 " . $client->dossiers->count() . " dossier(s)\n";

    foreach ($client->dossiers as $d) {
        $message .= "\n📁 *" . $d->nom_dossier . "*\n";
        $message .= "  🏢 " . ($d->grandSite?->nom ?? '-') . "\n";
        $message .= "  📐 " . number_format($d->superficie_voulue ?? 0, 0, ',', ' ') . " m²\n";

        if ($d->beneficiaires->count() > 0) {
            $message .= "  👥 Bénéficiaires : " . $d->beneficiaires->count() . "\n";
            foreach ($d->beneficiaires as $b) {
                $message .= "    • " . $b->nom . " — " . number_format($b->superficie_attribuee, 0, ',', ' ') . " m²\n";
            }
        }
    }

    $message .= "\n📅 " . now()->format('d/m/Y à H:i');
    $message .= "\n🔗 EDEN GROUP";

    $whatsappNumber = $client->phone ? preg_replace('/[^0-9]/', '', $client->phone) : '237653350503';
    if (strlen($whatsappNumber) === 9) {
        $whatsappNumber = '237' . $whatsappNumber;
    }

    $url = "https://wa.me/{$whatsappNumber}?text=" . urlencode($message);
    return redirect($url);
}

// ════════════════════════════════════════════════════════════════
// ✅ APPLIQUER UNE ÉTAPE À DES CLIENTS ET/OU BÉNÉFICIAIRES
// ════════════════════════════════════════════════════════════════
public function etapeGroupee(Request $request)
{
    try {
        $request->validate([
            'etape'          => 'required|in:implantation_prevue,deja_implante,dossier_technique,morcellement',
            'date'           => 'required|date',
            'client_ids'     => 'nullable|array',
            'client_ids.*'   => 'exists:clients,id',
            'beneficiaire_ids' => 'nullable|array',
            'beneficiaire_ids.*' => 'exists:beneficiaires,id',
        ]);

        $etape        = $request->etape;
        $date         = $request->date;
        $clientIds    = $request->input('client_ids', []);
        $benefIds     = $request->input('beneficiaire_ids', []);

        $totalClients = 0;
        $totalBenefs  = 0;

        // ═══════════════════════════════════════════════════════════
        // 1. APPLIQUER AUX CLIENTS (via leurs dossiers)
        // ═══════════════════════════════════════════════════════════
        if (!empty($clientIds)) {
            $dossiers = \App\Models\DossierClient::whereIn('client_id', $clientIds)->get();

            foreach ($dossiers as $dossier) {
                $this->appliquerEtape($dossier, $etape, $date);
                $totalClients++;
            }
        }

        // ═══════════════════════════════════════════════════════════
        // 2. APPLIQUER AUX BÉNÉFICIAIRES
        // ═══════════════════════════════════════════════════════════
        if (!empty($benefIds)) {
            $beneficiaires = \App\Models\Beneficiaire::whereIn('id', $benefIds)->get();

            foreach ($beneficiaires as $benef) {
                $this->appliquerEtapeBenef($benef, $etape, $date);
                $totalBenefs++;
            }
        }

        $message = "✅ Étape appliquée à {$totalClients} dossier(s) et {$totalBenefs} bénéficiaire(s).";

        return response()->json([
            'success' => true,
            'message' => $message,
            'clients' => $totalClients,
            'benefs'  => $totalBenefs,
        ]);

    } catch (\Illuminate\Validation\ValidationException $e) {
        return response()->json([
            'success' => false,
            'message' => 'Erreur de validation',
            'errors'  => $e->errors(),
        ], 422);
    } catch (\Throwable $e) {
        Log::error('Erreur etapeGroupee: ' . $e->getMessage());
        return response()->json([
            'success' => false,
            'message' => $e->getMessage(),
        ], 500);
    }
}

// ════════════════════════════════════════════════════════════════
// ✅ HELPERS : Appliquer une étape
// ════════════════════════════════════════════════════════════════

private function appliquerEtape($dossier, $etape, $date)
{
    $etapes = [
        'implantation_prevue' => 1,
        'deja_implante'       => 2,
        'dossier_technique'   => 3,
        'morcellement'        => 4,
    ];

    $champs = [
        'implantation_prevue' => 'date_implantation_prevue',
        'deja_implante'       => 'date_deja_implante',
        'dossier_technique'   => 'date_dossier_technique',
        'morcellement'        => 'date_morcellement',
    ];

    $ordreEtape = $etapes[$etape];

    // Marquer toutes les étapes jusqu'à celle-ci
    $data = [];
    foreach ($etapes as $etapeNom => $ordre) {
        if ($ordre <= $ordreEtape) {
            if (empty($dossier->{$champs[$etapeNom]})) {
                $data[$champs[$etapeNom]] = ($etapeNom === $etape)
                    ? $date
                    : now()->format('Y-m-d');
            }
        }
    }
    $data['etape_actuelle'] = $etape;

    $dossier->update($data);

    // ✅ Historique
    \App\Services\HistoriqueService::log(
        $dossier->id,
        'modification_beneficiaire',
        "Étape « " . \App\Models\DossierClient::etapesConfig()[$etape]['label'] 
            . " » appliquée au dossier (groupé)",
        'dossier',
        $dossier->id,
        null,
        ['etape' => $etape, 'date' => $date]
    );
}

private function appliquerEtapeBenef($benef, $etape, $date)
{
    $etapes = [
        'implantation_prevue' => 1,
        'deja_implante'       => 2,
        'dossier_technique'   => 3,
        'morcellement'        => 4,
    ];

    $champs = [
        'implantation_prevue' => 'implantation_prevue',
        'deja_implante'       => 'deja_implante',
        'dossier_technique'   => 'dossier_technique',
        'morcellement'        => 'morcellement',
    ];

    $ordreEtape = $etapes[$etape];

    $data = [];
    foreach ($etapes as $etapeNom => $ordre) {
        if ($ordre <= $ordreEtape) {
            if (empty($benef->{$champs[$etapeNom]})) {
                $data[$champs[$etapeNom]] = ($etapeNom === $etape)
                    ? $date
                    : now()->format('Y-m-d');
            }
        }
    }
    $data['etape_actuelle'] = $etape;

    $benef->update($data);

    // ✅ Historique
    \App\Services\HistoriqueService::log(
        $benef->dossier_client_id,
        'modification_beneficiaire',
        "Étape « " . \App\Models\Beneficiaire::etapesConfig()[$etape]['label'] 
            . " » appliquée au bénéficiaire « {$benef->nom} » (groupé)",
        'beneficiaire',
        $benef->id,
        null,
        ['etape' => $etape, 'date' => $date],
        $benef->id
    );
}

public function toggleAntidate($clientId)
{
    try {
        $client = \App\Models\Client::findOrFail($clientId);
        $nouveauStatut = $client->toggleAntidate();

        return response()->json([
            'success'   => true,
            'antidate'  => $nouveauStatut,
            'message'   => $nouveauStatut
                ? '🔴 Client marqué comme ANTIDATÉ'
                : '✅ Marque ANTIDATÉ retirée',
        ]);

    } catch (\Exception $e) {
        return response()->json([
            'success' => false,
            'message' => $e->getMessage(),
        ], 500);
    }
}

}