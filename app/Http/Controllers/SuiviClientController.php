<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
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
use Barryvdh\DomPDF\Facade\Pdf;
use ZipArchive;
use App\Models\Agence;

class SuiviClientController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | GESTION DES ACCÈS AGENCES
    |--------------------------------------------------------------------------
    */

    private function utilisateur()
    {
        $user = auth()->user();

        abort_unless($user, 401);

        return $user;
    }

    private function accesGlobal(): bool
    {
        $user = $this->utilisateur();

        return $user->isAdmin() || (bool) $user->acces_toutes_agences;
    }

    /**
     * Restreint une requête de dossiers à l'agence de l'utilisateur.
     */
    private function scopeDossiers($query)
    {
        $user = $this->utilisateur();

        if ($this->accesGlobal()) {
            return $query;
        }

        if (!$user->agence_id) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('agence_id', $user->agence_id);
    }

    /**
     * Récupère un dossier uniquement s'il est accessible.
     */
    private function dossierAccessible($id): DossierClient
    {
        return $this->scopeDossiers(DossierClient::query())
            ->whereKey($id)
            ->firstOrFail();
    }

    /**
     * Récupère un client possédant au moins un dossier accessible.
     */
    private function clientAccessible($id): Client
    {
        return Client::whereKey($id)
            ->whereHas('dossiers', function ($query) {
                $this->scopeDossiers($query);
            })
            ->firstOrFail();
    }

    /**
     * Détermine si l'utilisateur peut modifier les informations
     * communes du client : nom, téléphone, sexe, statut, antidate.
     *
     * Un utilisateur ordinaire ne peut le faire que si tous les
     * dossiers du client appartiennent à son agence.
     */
    private function peutModifierClient(Client $client): bool
    {
        if ($this->accesGlobal()) {
            return true;
        }

        $user = $this->utilisateur();

        if (!$user->agence_id) {
            return false;
        }

        $possedeDossier = $client->dossiers()
            ->where('agence_id', $user->agence_id)
            ->exists();

        if (!$possedeDossier) {
            return false;
        }

        $dossierAutreAgence = $client->dossiers()
            ->where(function ($query) use ($user) {
                $query->where('agence_id', '!=', $user->agence_id)
                    ->orWhereNull('agence_id');
            })
            ->exists();

        return !$dossierAutreAgence;
    }

    private function autoriserModificationClient(Client $client): void
    {
        abort_unless(
            $this->peutModifierClient($client),
            403,
            'Ce client possède des dossiers dans plusieurs agences. Vous ne pouvez pas modifier ses informations communes.'
        );
    }

    /**
     * Supprime les fichiers et les dépendances d'un dossier.
     */
    private function supprimerDossierEtDependances(DossierClient $dossier): void
    {
        foreach (($dossier->cni_images ?? []) as $image) {
            Storage::disk('public')->delete($image);
        }

        foreach ($dossier->beneficiaires as $beneficiaire) {
            if ($beneficiaire->cni_path) {
                Storage::disk('public')->delete($beneficiaire->cni_path);
            }
        }

        $dossier->paiements()->delete();
        $dossier->paiementsTechniques()->delete();
        $dossier->paiementsMorcellements()->delete();

        if (method_exists($dossier, 'paiementsLogistiques')) {
            $dossier->paiementsLogistiques()->delete();
        }

        $dossier->beneficiaires()->delete();
        $dossier->delete();
    }

    /*
    |--------------------------------------------------------------------------
    | OPTIONS DES FORMULAIRES
    |--------------------------------------------------------------------------
    */

    public function create(Request $request)
    {
        $options = $this->options();

        $clientId = $request->client_id;
        $clientPre = $clientId
            ? $this->clientAccessible($clientId)
            : null;

        return view('admin.suivi_client.create', compact('options', 'clientPre'));
    }

    private function options(): array
    {
        $user = $this->utilisateur();

        if ($this->accesGlobal()) {
            $agences = Agence::actif()
                ->orderBy('nom')
                ->get();
        } else {
            $agences = $user->agence_id
                ? Agence::actif()->whereKey($user->agence_id)->get()
                : collect();
        }

        return [
            'commerciaux'   => Commercial::orderBy('name')->get(),
            'conducteurs'   => Conducteur::orderBy('nom')->get(),
            'facilitateurs' => Facilitateur::orderBy('nom')->get(),
            'agents'        => AgentCommercial::orderBy('nom')->get(),
            'grandsites'    => GrandSite::orderBy('nom')->get(),
            'agences'       => $agences,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | FILTRES
    |--------------------------------------------------------------------------
    */

    private function appliquerFiltres($query, Request $request)
    {
        if ($request->filled('q')) {
            $q = trim($request->q);

            $query->where(function ($qry) use ($q) {
                $qry->where('name', 'LIKE', "%{$q}%")
                    ->orWhere('phone', 'LIKE', "%{$q}%")
                    ->orWhereHas('dossiers', function ($dq) use ($q) {
                        $this->scopeDossiers($dq);
                        $dq->where('nom_dossier', 'LIKE', "%{$q}%");
                    });
            });
        }

        if (in_array($request->sexe, ['masculin', 'feminin'])) {
            $query->where('sexe', $request->sexe);
        }

        if ($request->filled('du')) {
            $query->whereDate('created_at', '>=', $request->du);
        }

        if ($request->filled('au')) {
            $query->whereDate('created_at', '<=', $request->au);
        }

        if ($request->filled('grand_site_id')) {
            $query->whereHas('dossiers', function ($q) use ($request) {
                $this->scopeDossiers($q);
                $q->where('grand_site_id', $request->grand_site_id);
            });
        }

        if ($request->status === 'new') {
            $query->where('is_new', true);
        } elseif ($request->status === 'old') {
            $query->where('is_new', false);
        }

        if ($request->lots === 'avec') {
            $query->whereHas('dossiers', function ($q) {
                $this->scopeDossiers($q);
                $q->whereHas('affectations');
            });
        } elseif ($request->lots === 'sans') {
            $query->whereHas('dossiers', function ($q) {
                $this->scopeDossiers($q);
                $q->whereDoesntHave('affectations');
            });
        }

        if ($request->filled('technique_solde')) {
            $query->whereHas('dossiers', function ($q) use ($request) {
                $this->scopeDossiers($q);

                $q->whereRaw('COALESCE(prix_technique, 0) > 0');

                if ($request->technique_solde === 'solde') {
                    $q->whereRaw(
                        '(SELECT COALESCE(SUM(montant), 0) FROM paiements_techniques WHERE dossier_client_id = dossiers_clients.id) >= prix_technique'
                    );
                } elseif ($request->technique_solde === 'non_solde') {
                    $q->whereRaw(
                        '(SELECT COALESCE(SUM(montant), 0) FROM paiements_techniques WHERE dossier_client_id = dossiers_clients.id) < prix_technique'
                    );
                }
            });
        }

        if ($request->filled('morcellement_solde')) {
            $query->whereHas('dossiers', function ($q) use ($request) {
                $this->scopeDossiers($q);

                $q->whereRaw('COALESCE(prix_morcellement, 0) > 0');

                if ($request->morcellement_solde === 'solde') {
                    $q->whereRaw(
                        '(SELECT COALESCE(SUM(montant), 0) FROM paiements_morcellements WHERE dossier_client_id = dossiers_clients.id) >= prix_morcellement'
                    );
                } elseif ($request->morcellement_solde === 'non_solde') {
                    $q->whereRaw(
                        '(SELECT COALESCE(SUM(montant), 0) FROM paiements_morcellements WHERE dossier_client_id = dossiers_clients.id) < prix_morcellement'
                    );
                }
            });
        }

        if ($request->filled('dossier_solde')) {
            $query->whereHas('dossiers', function ($q) use ($request) {
                $this->scopeDossiers($q);

                $q->whereRaw('COALESCE(prix_superficie, 0) > 0');

                if ($request->dossier_solde === 'solde') {
                    $q->whereRaw(
                        '(SELECT COALESCE(SUM(montant), 0) FROM paiements_dossier WHERE dossier_client_id = dossiers_clients.id) >= prix_superficie'
                    );
                } elseif ($request->dossier_solde === 'non_solde') {
                    $q->whereRaw(
                        '(SELECT COALESCE(SUM(montant), 0) FROM paiements_dossier WHERE dossier_client_id = dossiers_clients.id) < prix_superficie'
                    );
                }
            });
        }

        if (in_array($request->benef_sexe, ['masculin', 'feminin'])) {
            $query->whereHas('dossiers', function ($q) use ($request) {
                $this->scopeDossiers($q);

                $q->whereHas('beneficiaires', function ($bq) use ($request) {
                    $bq->where('sexe', $request->benef_sexe);
                });
            });
        }

        if ($request->filled('logistique_solde')) {
            $query->whereHas('dossiers', function ($q) use ($request) {
                $this->scopeDossiers($q);

                $q->whereRaw('COALESCE(prix_logistique, 0) > 0');

                if ($request->logistique_solde === 'solde') {
                    $q->whereRaw(
                        '(SELECT COALESCE(SUM(montant), 0) FROM paiements_logistiques WHERE dossier_client_id = dossiers_clients.id) >= prix_logistique'
                    );
                } elseif ($request->logistique_solde === 'non_solde') {
                    $q->whereRaw(
                        '(SELECT COALESCE(SUM(montant), 0) FROM paiements_logistiques WHERE dossier_client_id = dossiers_clients.id) < prix_logistique'
                    );
                }
            });
        }

        return $query;
    }

    /*
    |--------------------------------------------------------------------------
    | INDEX
    |--------------------------------------------------------------------------
    */

    
public function index(Request $request)
{
    $query = Client::query()
        ->where(function ($query) {
            // Clients ayant au moins un dossier autorisé
            $query->whereHas('dossiers', function ($q) {
                $this->scopeDossiers($q);
            })

            // OU clients dont un bénéficiaire possède un nom correspondant
            ->orWhereHas('dossiers', function ($q) {
                $this->scopeDossiers($q);

                $q->whereHas('beneficiaires');
            });
        })
        ->with([
            'dossiers' => function ($q) {
                $this->scopeDossiers($q);

                $q->with([
                    'grandSite',
                    'paiements',
                    'paiementsTechniques',
                    'paiementsMorcellements',
                    'paiementsLogistiques',
                    'affectations.grandSite',
                    'affectations.bloc',
                    'affectations.lot',
                    'affectations.beneficiaire',
                    'beneficiaires',
                    'beneficiaires.affectations.grandSite',
                    'beneficiaires.affectations.bloc',
                    'beneficiaires.affectations.lot',
                    'bons',
                ]);
            },
        ])
        ->orderByDesc('created_at');

    $this->appliquerFiltres($query, $request);

    $clients = $query->get();

    $grandSites = GrandSite::orderBy('nom')->get();

    return view('admin.suivi_client.index', compact('clients', 'grandSites'));
}


    /*
    |--------------------------------------------------------------------------
    | EXPORT PDF
    |--------------------------------------------------------------------------
    */

    public function exportPdf(Request $request)
    {
        $query = Client::whereHas('dossiers', function ($q) {
            $this->scopeDossiers($q);
        })->with([
            'dossiers' => function ($q) {
                $this->scopeDossiers($q);

                $q->with([
                    'grandSite',
                    'affectations.grandSite',
                    'affectations.bloc',
                    'affectations.lot',
                    'affectations.beneficiaire',
                    'paiementsTechniques',
                    'paiementsMorcellements',
                    'paiements',
                    'paiementsLogistiques',
                    'beneficiaires',
                    'historiques.user',
                ]);
            },
        ]);

        $this->appliquerFiltres($query, $request);

        $clients = $query->get();

        $pdf = Pdf::loadView('admin.suivi_client.export_pdf', [
            'clients' => $clients,
            'date_export' => now()->format('d/m/Y H:i'),
            'total_clients' => $clients->count(),
        ]);

        $pdf->setPaper('A4', 'landscape');

        return $pdf->download('clients_export_' . now()->format('Y-m-d') . '.pdf');
    }

    public function exportPdfSelected(Request $request)
    {
        $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:clients,id',
        ]);

        try {
            $clients = Client::whereIn('id', $request->ids)
                ->whereHas('dossiers', function ($q) {
                    $this->scopeDossiers($q);
                })
                ->with([
                    'dossiers' => function ($q) {
                        $this->scopeDossiers($q);

                        $q->with([
                            'grandSite',
                            'affectations.grandSite',
                            'affectations.bloc',
                            'affectations.lot',
                            'affectations.beneficiaire',
                            'paiementsTechniques',
                            'paiementsMorcellements',
                            'paiements',
                            'paiementsLogistiques',
                            'beneficiaires',
                            'historiques.user',
                        ]);
                    },
                ])
                ->get();

            $pdf = Pdf::loadView('admin.suivi_client.export_pdf', [
                'clients' => $clients,
                'date_export' => now()->format('d/m/Y H:i'),
                'total_clients' => $clients->count(),
                'titre' => 'Export sélectionné',
            ]);

            $pdf->setPaper('A4', 'landscape');

            return $pdf->download('clients_selectionnes_' . now()->format('Y-m-d') . '.pdf');

        } catch (\Throwable $e) {
            Log::error('Erreur exportPdfSelected: ' . $e->getMessage());

            return response()->json([
                'error' => 'Erreur lors de la génération du PDF.',
            ], 500);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | WHATSAPP PAR DOSSIER
    |--------------------------------------------------------------------------
    */

    public function whatsappDossier(DossierClient $dossier)
    {
        $dossier = $this->dossierAccessible($dossier->id);

        $dossier->load([
            'client',
            'grandSite',
            'beneficiaires',
            'affectations.lot',
            'affectations.beneficiaire',
        ]);

        $client = $dossier->client;

        $message = "📢 *EDEN GROUP - Dossier client*\n\n";
        $message .= "👤 *Client :* " . ($client->name ?? '-') . "\n";
        $message .= "📞 *Tél :* " . ($client->phone ?? '-') . "\n";
        $message .= "📂 *Dossier :* " . $dossier->nom_dossier . "\n";
        $message .= "🏢 *Grand Site :* " . ($dossier->grandSite?->nom ?? '-') . "\n";
        $message .= "📐 *Superficie voulue :* "
            . number_format($dossier->superficie_voulue ?? 0, 0, ',', ' ') . " m²\n";

        if ($dossier->beneficiaires->count()) {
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

        if ($dossier->affectations->count()) {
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

        $totalDossier = $dossier->paiements->sum('montant');
        $totalTechnique = $dossier->paiementsTechniques->sum('montant');
        $totalMorcel = $dossier->paiementsMorcellements->sum('montant');
        $totalLogi = $dossier->paiementsLogistiques?->sum('montant') ?? 0;

        $message .= "\n💰 *Paiements :*\n";
        $message .= "  • Dossier : " . number_format($totalDossier, 0, ',', ' ') . " FCFA\n";
        $message .= "  • Technique : " . number_format($totalTechnique, 0, ',', ' ') . " FCFA\n";
        $message .= "  • Logistique : " . number_format($totalLogi, 0, ',', ' ') . " FCFA\n";
        $message .= "  • Morcellement : " . number_format($totalMorcel, 0, ',', ' ') . " FCFA\n";
        $message .= "  *TOTAL : " . number_format(
            $totalDossier + $totalTechnique + $totalMorcel + $totalLogi,
            0,
            ',',
            ' '
        ) . " FCFA*\n";

        $message .= "\n📅 " . now()->format('d/m/Y à H:i');
        $message .= "\n🔗 EDEN GROUP";

      // ✅ Tronquer le message pour éviter un 414 sur wa.me
$message = mb_substr($message, 0, 1500);

$url = "https://wa.me/237653350503?text=" . urlencode($message);

        return response()->json([
            'success' => true,
            'whatsapp_url' => $url,
            'message' => $message,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | EXPORT DOCUMENTS
    |--------------------------------------------------------------------------
    */

    public function exportDocuments($clientId)
    {
        $client = $this->clientAccessible($clientId);

        $client->load([
            'dossiers' => function ($q) {
                $this->scopeDossiers($q);
                $q->with('beneficiaires');
            },
        ]);

        $documents = [];

        foreach ($client->dossiers as $dossier) {
            foreach (($dossier->cni_images ?? []) as $cni) {
                if (Storage::disk('public')->exists($cni)) {
                    $documents[] = [
                        'name' => 'CNI_' . $client->name . '_' . basename($cni),
                        'path' => $cni,
                        'url' => asset('storage/' . $cni),
                        'type' => 'cni',
                    ];
                }
            }

            foreach ($dossier->beneficiaires as $b) {
                if ($b->cni_path && Storage::disk('public')->exists($b->cni_path)) {
                    $documents[] = [
                        'name' => 'CNI_BENEF_' . $b->nom . '_' . basename($b->cni_path),
                        'path' => $b->cni_path,
                        'url' => asset('storage/' . $b->cni_path),
                        'type' => 'cni_beneficiaire',
                    ];
                }
            }
        }

        return response()->json([
            'success' => true,
            'client_name' => $client->name,
            'client_id' => $client->id,
            'documents_count' => count($documents),
            'documents' => $documents,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | TÉLÉCHARGEMENT ZIP SÉCURISÉ
    |--------------------------------------------------------------------------
    */

    public function downloadDocumentsZip(Request $request)
    {
        $request->validate([
            'client_id' => 'required|integer|exists:clients,id',
        ]);

        $client = $this->clientAccessible($request->client_id);

        $client->load([
            'dossiers' => function ($q) {
                $this->scopeDossiers($q);
                $q->with('beneficiaires');
            },
        ]);

        $zipFileName = 'documents_clients_' . now()->format('Y-m-d_H-i-s') . '.zip';

        $tempDirectory = storage_path('app/temp');

        if (!is_dir($tempDirectory)) {
            mkdir($tempDirectory, 0755, true);
        }

        $zipPath = $tempDirectory . DIRECTORY_SEPARATOR . $zipFileName;

        $zip = new ZipArchive();

        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            abort(500, 'Impossible de créer le fichier ZIP.');
        }

        $documentsCount = 0;

        foreach ($client->dossiers as $dossier) {
            foreach (($dossier->cni_images ?? []) as $path) {
                if (Storage::disk('public')->exists($path)) {
                    $absolutePath = Storage::disk('public')->path($path);
                    $zipName = 'Dossier_' . $dossier->id . '/' . basename($path);

                    $zip->addFile($absolutePath, $zipName);
                    $documentsCount++;
                }
            }

            foreach ($dossier->beneficiaires as $beneficiaire) {
                $path = $beneficiaire->cni_path;

                if ($path && Storage::disk('public')->exists($path)) {
                    $absolutePath = Storage::disk('public')->path($path);

                    $zipName = 'Dossier_' . $dossier->id
                        . '/Beneficiaire_' . $beneficiaire->id
                        . '/' . basename($path);

                    $zip->addFile($absolutePath, $zipName);
                    $documentsCount++;
                }
            }
        }

        $zip->close();

        if ($documentsCount === 0) {
            @unlink($zipPath);

            return response()->json([
                'error' => 'Aucun document disponible pour ce client.',
            ], 404);
        }

        return response()
            ->download($zipPath, $zipFileName)
            ->deleteFileAfterSend(true);
    }

    /*
    |--------------------------------------------------------------------------
    | STORE
    |--------------------------------------------------------------------------
    */

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'required|string',
            'nom_dossier' => 'required|string|max:255',
            'commercial_id' => 'nullable|exists:commerciaux,id',
            'conducteur_id' => 'nullable|exists:conducteurs,id',
            'facilitateur_id' => 'nullable|exists:facilitateurs,id',
            'agent_commercial_id' => 'nullable|exists:agents_commerciaux,id',
            'grand_site_id' => 'nullable|exists:grand_sites,id',
            'agence_id' => 'nullable|exists:agences,id',
            'superficie_voulue' => 'nullable|numeric',
            'prix_superficie' => 'required|numeric|min:0',
            'prix_technique' => 'required|numeric|min:0',
            'prix_logistique' => 'required|numeric|min:0',
            'prix_morcellement' => 'nullable|numeric|min:0',
            'cni_images' => 'nullable|array',
            'cni_images.*' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:10240',
            'sexe' => 'nullable|in:masculin,feminin',
        ]);

        $user = $this->utilisateur();

        if ($this->accesGlobal()) {
            $agence = Agence::actif()->find($request->agence_id);

            if (!$agence) {
                return back()->withInput()->withErrors([
                    'agence_id' => 'Veuillez sélectionner une agence active.',
                ]);
            }

            $agenceId = $agence->id;
        } else {
            $agenceId = $user->agence_id;

            if (!$agenceId || !Agence::actif()->whereKey($agenceId)->exists()) {
                return back()->withInput()->withErrors([
                    'agence_id' => 'Votre compte ne possède pas d’agence active.',
                ]);
            }
        }

        try {
            DB::beginTransaction();

            $client = Client::where('phone', $request->phone)
                ->whereRaw('LOWER(TRIM(name)) = ?', [strtolower(trim($request->name))])
                ->first();

            $clientExistait = $client !== null;

            if (!$client) {
                $client = Client::create([
                    'phone' => $request->phone,
                    'name' => $request->name,
                    'is_new' => true,
                    'sexe' => $request->sexe,
                ]);
            }

            $agentId = $request->agent_commercial_id;

            if (!$agentId && $request->agent_nom) {
                $agent = AgentCommercial::create([
                    'nom' => $request->agent_nom,
                    'numero' => $request->agent_numero,
                ]);

                $agentId = $agent->id;
            }

            $conducteurId = $request->conducteur_id;

            if (!$conducteurId && $request->conducteur_nom) {
                $conducteur = Conducteur::create([
                    'nom' => $request->conducteur_nom,
                    'numero' => $request->conducteur_numero,
                ]);

                $conducteurId = $conducteur->id;
            }

            $facilitateurId = $request->facilitateur_id;

            if (!$facilitateurId && $request->facilitateur_nom) {
                $facilitateur = Facilitateur::create([
                    'nom' => $request->facilitateur_nom,
                    'numero' => $request->facilitateur_numero,
                ]);

                $facilitateurId = $facilitateur->id;
            }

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

            DossierClient::create([
                'client_id' => $client->id,
                'nom_dossier' => $request->nom_dossier,
                'commercial_id' => $request->commercial_id,
                'conducteur_id' => $conducteurId,
                'facilitateur_id' => $facilitateurId,
                'agent_commercial_id' => $agentId,
                'grand_site_id' => $request->grand_site_id,
                'agence_id' => $agenceId,
                'superficie_voulue' => $request->superficie_voulue,
                'prix_superficie' => $request->prix_superficie,
                'prix_technique' => $request->prix_technique,
                'prix_logistique' => $request->prix_logistique,
                'prix_morcellement' => $request->prix_morcellement ?? 0,
                'cni_images' => $cniImages,
            ]);

            DB::commit();

            $message = $clientExistait
                ? 'Nouveau dossier ajouté au client existant « ' . $client->name . ' ».'
                : 'Client et dossier créés avec succès.';

            return redirect()
                ->route('suivi-client.show', $client->id)
                ->with('success', $message);

        } catch (\Throwable $e) {
            DB::rollBack();

            Log::error('Erreur création dossier: ' . $e->getMessage());

            return back()
                ->withInput()
                ->with('error', 'Erreur lors de la création du dossier.');
        }
    }

    /*
    |--------------------------------------------------------------------------
    | SHOW
    |--------------------------------------------------------------------------
    */

    public function show($id)
    {
        $client = $this->clientAccessible($id);

        $client->load([
            'dossiers' => function ($q) {
                $this->scopeDossiers($q);

                $q->with([
                    'commercial',
                    'conducteur',
                    'facilitateur',
                    'agentCommercial',
                    'grandSite',
                    'paiements',
                    'paiementsTechniques',
                    'paiementsMorcellements',
                    'paiementsLogistiques',
                    'bons',
                    'beneficiaires',
                    'beneficiaires.affectations.grandSite',
                    'beneficiaires.affectations.bloc',
                    'beneficiaires.affectations.lot',
                    'beneficiaires.dossier',
                    'affectations.grandSite',
                    'affectations.bloc',
                    'affectations.lot',
                    'affectations.beneficiaire',
                    'historiques.user',
                ]);
            },
            'lots.tf.site.grandSite',
            'lots.dossier',
            'visites.visiteur',
            'visites.grandSite',
            'visites.site',
        ]);

        $dossier = $client->dossiers->first();

        $affectations = $dossier
            ? $dossier->affectations
            : collect();

        if ($dossier && $dossier->cni_images) {
            $dossier->cni_images = array_values(array_filter(
                $dossier->cni_images,
                fn ($img) => Storage::disk('public')->exists($img)
            ));
        }

        return view('admin.suivi_client.show', compact(
            'client',
            'affectations',
            'dossier'
        ));
    }

    /*
    |--------------------------------------------------------------------------
    | EDIT
    |--------------------------------------------------------------------------
    */

    public function edit(Request $request, $id)
    {
        $client = $this->clientAccessible($id);

        $client->load([
            'dossiers' => function ($q) {
                $this->scopeDossiers($q);
            },
        ]);

        $options = $this->options();
        $clientPre = null;

        $dossierId = $request->dossier_id
            ?? $client->dossiers->first()?->id;

        $dossier = $client->dossiers->firstWhere('id', $dossierId)
            ?? $client->dossiers->first();

        abort_unless($dossier, 404);

        return view('admin.suivi_client.edit', compact(
            'client',
            'options',
            'clientPre',
            'dossier'
        ));
    }

    /*
    |--------------------------------------------------------------------------
    | UPDATE
    |--------------------------------------------------------------------------
    */

    public function update(Request $request, $id)
    {
        $client = $this->clientAccessible($id);

        $request->validate([
            'name' => 'nullable|string|max:255',
            'phone' => 'nullable|string',
            'nom_dossier' => 'required|string|max:255',
            'commercial_id' => 'nullable|exists:commerciaux,id',
            'conducteur_id' => 'nullable|exists:conducteurs,id',
            'facilitateur_id' => 'nullable|exists:facilitateurs,id',
            'agent_commercial_id' => 'nullable|exists:agents_commerciaux,id',
            'grand_site_id' => 'nullable|exists:grand_sites,id',
            'agence_id' => 'nullable|exists:agences,id',
            'superficie_voulue' => 'nullable|numeric',
            'prix_superficie' => 'required|numeric|min:0',
            'prix_technique' => 'required|numeric|min:0',
            'prix_logistique' => 'required|numeric|min:0',
            'prix_morcellement' => 'nullable|numeric|min:0',
            'cni_images.*' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:10240',
            'sexe' => 'nullable|in:masculin,feminin',
        ]);

        $dossierId = $request->dossier_id;

        if (!$dossierId) {
            $dossierId = $this->scopeDossiers(
                $client->dossiers()
            )->value('id');
        }

        $dossier = $this->scopeDossiers(
            DossierClient::where('client_id', $client->id)
        )->whereKey($dossierId)->firstOrFail();

        $modifieInfosClient = $request->filled('name')
            || $request->filled('phone')
            || $request->filled('sexe');

        if ($modifieInfosClient) {
            $this->autoriserModificationClient($client);
        }

        $user = $this->utilisateur();

        if ($this->accesGlobal()) {
            $agence = Agence::actif()->find(
                $request->input('agence_id', $dossier->agence_id)
            );

            if (!$agence) {
                return back()->withInput()->withErrors([
                    'agence_id' => 'Veuillez sélectionner une agence active.',
                ]);
            }

            $agenceId = $agence->id;
        } else {
            abort_unless(
                $user->agence_id && $dossier->agence_id == $user->agence_id,
                403,
                'Vous ne pouvez pas modifier ce dossier.'
            );

            $agenceId = $dossier->agence_id;
        }

        try {
            DB::beginTransaction();

            $updateData = [];

            if ($request->filled('phone')) {
                $updateData['phone'] = $request->phone;
            }

            if ($request->filled('name')) {
                $updateData['name'] = $request->name;
            }

            if ($request->filled('sexe')) {
                $updateData['sexe'] = $request->sexe;
            }

            if ($updateData) {
                $client->update($updateData);
            }

            $agentId = $request->agent_commercial_id;

            if (!$agentId && $request->agent_nom) {
                $agent = AgentCommercial::create([
                    'nom' => $request->agent_nom,
                    'numero' => $request->agent_numero,
                ]);

                $agentId = $agent->id;
            }

            $conducteurId = $request->conducteur_id;

            if (!$conducteurId && $request->conducteur_nom) {
                $conducteur = Conducteur::create([
                    'nom' => $request->conducteur_nom,
                    'numero' => $request->conducteur_numero,
                ]);

                $conducteurId = $conducteur->id;
            }

            $facilitateurId = $request->facilitateur_id;

            if (!$facilitateurId && $request->facilitateur_nom) {
                $facilitateur = Facilitateur::create([
                    'nom' => $request->facilitateur_nom,
                    'numero' => $request->facilitateur_numero,
                ]);

                $facilitateurId = $facilitateur->id;
            }

            $cniImages = $dossier->cni_images ?? [];

            if ($request->hasFile('cni_images')) {
                foreach ($cniImages as $oldImage) {
                    Storage::disk('public')->delete($oldImage);
                }

                $cniImages = [];

                foreach ($request->file('cni_images') as $file) {
                    if ($file && $file->isValid()) {
                        $path = $file->store('cni', 'public');

                        if ($path) {
                            $cniImages[] = $path;
                        }
                    }
                }
            }

            $dossier->update([
                'nom_dossier' => $request->nom_dossier,
                'commercial_id' => $request->commercial_id,
                'conducteur_id' => $conducteurId,
                'facilitateur_id' => $facilitateurId,
                'agent_commercial_id' => $agentId,
                'grand_site_id' => $request->grand_site_id,
                'agence_id' => $agenceId,
                'superficie_voulue' => $request->superficie_voulue,
                'prix_superficie' => $request->prix_superficie,
                'prix_technique' => $request->prix_technique,
                'prix_logistique' => $request->prix_logistique,
                'prix_morcellement' => $request->prix_morcellement ?? 0,
                'cni_images' => $cniImages,
            ]);

            DB::commit();

            return redirect()
                ->route('suivi-client.show', $client->id)
                ->with('success', 'Mis à jour avec succès.');

        } catch (\Throwable $e) {
            DB::rollBack();

            Log::error('Erreur mise à jour dossier: ' . $e->getMessage());

            return back()
                ->withInput()
                ->with('error', 'Erreur lors de la mise à jour.');
        }
    }

    /*
    |--------------------------------------------------------------------------
    | MODIFIER NOM
    |--------------------------------------------------------------------------
    */

    public function modifierNom(Request $request, $clientId)
    {
        $request->validate([
            'nom' => 'required|string|max:150',
        ]);

        $client = $this->clientAccessible($clientId);

        $this->autoriserModificationClient($client);

        $client->update([
            'name' => $request->nom,
        ]);

        return response()->json([
            'success' => true,
            'nom' => $client->name,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | DESTROY CLIENT
    |--------------------------------------------------------------------------
    */

    public function destroy($id)
    {
        $client = $this->clientAccessible($id);

        $dossiers = $this->scopeDossiers(
            $client->dossiers()
        )->with('beneficiaires')->get();

        foreach ($dossiers as $dossier) {
            $this->supprimerDossierEtDependances($dossier);
        }

        // Le client reste en base s'il possède encore des dossiers
        // dans d'autres agences.
        if (!$client->dossiers()->exists()) {
            $client->delete();
        }

        return redirect()
            ->route('suivi-client.index')
            ->with('success', 'Les dossiers accessibles ont été supprimés.');
    }

    /*
    |--------------------------------------------------------------------------
    | DESTROY DOSSIER
    |--------------------------------------------------------------------------
    */

    public function destroyDossier(DossierClient $dossier)
    {
        $dossier = $this->dossierAccessible($dossier->id);

        $client = $dossier->client;

        $dossier->load('beneficiaires');

        $this->supprimerDossierEtDependances($dossier);

        if (!$client->dossiers()->exists()) {
            $client->delete();
        }

        return redirect()
            ->route('suivi-client.index')
            ->with('success', 'Dossier supprimé avec succès.');
    }

    /*
    |--------------------------------------------------------------------------
    | API DOSSIERS
    |--------------------------------------------------------------------------
    */

    public function dossiers($id)
    {
        $client = $this->clientAccessible($id);

        $dossiers = $this->scopeDossiers(
            $client->dossiers()
        )->with([
            'grandSite',
            'beneficiaires',
        ])->get();

        return response()->json($dossiers);
    }

    /*
    |--------------------------------------------------------------------------
    | MAJ ÉTAPE DOSSIER
    |--------------------------------------------------------------------------
    */

    public function majEtape(Request $request, DossierClient $dossier)
    {
        $dossier = $this->dossierAccessible($dossier->id);

        $etape = $request->input('etape');
        $date = $request->input('date');
        $active = $request->boolean('active');

        if (!$etape || !in_array($etape, [
            'implantation_prevue',
            'deja_implante',
            'dossier_technique',
            'morcellement',
        ])) {
            return response()->json([
                'success' => false,
                'message' => 'Étape invalide',
            ], 400);
        }

        $etapesConfig = DossierClient::etapesConfig();
        $champDate = $etapesConfig[$etape]['champ'];

        if ($active && !$date) {
            return response()->json([
                'success' => false,
                'message' => 'Une date est requise pour activer une étape.',
            ], 400);
        }

        $dossier->$champDate = ($active && $date) ? $date : null;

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

            $dates[$cle] = $dossier->$champ
                ? $dossier->$champ->format('d/m/Y')
                : null;
        }

        return response()->json([
            'success' => true,
            'etape_actuelle' => $dossier->etape_actuelle,
            'dates' => $dates,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | TOGGLE NEW
    |--------------------------------------------------------------------------
    */

    public function toggleNew($clientId)
    {
        $client = $this->clientAccessible($clientId);

        $this->autoriserModificationClient($client);

        $isNew = $client->toggleNew();

        return response()->json([
            'success' => true,
            'is_new' => $isNew,
            'message' => $isNew
                ? 'Client marqué comme nouveau'
                : 'Statut "nouveau" retiré',
            'badge' => $client->is_new_badge,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | ACTIONS GROUPÉES
    |--------------------------------------------------------------------------
    */

    public function actionsGroup(Request $request)
    {
        $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:clients,id',
            'action' => 'required|string',
        ]);

        $clients = Client::whereIn('id', $request->ids)
            ->whereHas('dossiers', function ($q) {
                $this->scopeDossiers($q);
            })
            ->with([
                'dossiers' => function ($q) {
                    $this->scopeDossiers($q);
                    $q->with('beneficiaires');
                },
            ])
            ->get();

        if ($clients->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Aucun client accessible sélectionné.',
            ], 404);
        }

        $action = $request->action;

        try {
            if (in_array($action, [
                'toggle_new',
                'mark_as_new',
                'mark_as_old',
                'set_masculin',
                'set_feminin',
            ])) {
                foreach ($clients as $client) {
                    $this->autoriserModificationClient($client);
                }
            }

            switch ($action) {
                case 'toggle_new':
                    foreach ($clients as $client) {
                        $client->toggleNew();
                    }
                    $message = 'Statut mis à jour pour ' . $clients->count() . ' client(s).';
                    break;

                case 'mark_as_new':
                    foreach ($clients as $client) {
                        $client->markAsNew();
                    }
                    $message = $clients->count() . ' client(s) marqué(s) comme nouveau(x).';
                    break;

                case 'mark_as_old':
                    foreach ($clients as $client) {
                        $client->markAsConfirmed();
                    }
                    $message = $clients->count() . ' client(s) marqué(s) comme ancien(s).';
                    break;

                case 'set_masculin':
                    foreach ($clients as $client) {
                        $client->update(['sexe' => 'masculin']);
                    }
                    $message = $clients->count() . ' client(s) marqué(s) comme Masculin.';
                    break;

                case 'set_feminin':
                    foreach ($clients as $client) {
                        $client->update(['sexe' => 'feminin']);
                    }
                    $message = $clients->count() . ' client(s) marqué(s) comme Féminin.';
                    break;

                case 'delete':
                    foreach ($clients as $client) {
                        foreach ($client->dossiers as $dossier) {
                            $this->supprimerDossierEtDependances($dossier);
                        }

                        if (!$client->dossiers()->exists()) {
                            $client->delete();
                        }
                    }

                    $message = 'Dossiers accessibles supprimés pour '
                        . $clients->count() . ' client(s).';
                    break;

                case 'export_whatsapp':
                    return $this->exportWhatsApp($clients);

                default:
                    return response()->json([
                        'success' => false,
                        'message' => 'Action non reconnue.',
                    ], 400);
            }

            return response()->json([
                'success' => true,
                'message' => $message,
            ]);

        } catch (\Throwable $e) {
            Log::error('Erreur actions groupées: ' . $e->getMessage());

            throw $e;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | EXPORT WHATSAPP MULTIPLE
    |--------------------------------------------------------------------------
    */

    public function exportWhatsApp($clients)
    {
        $whatsappNumber = '237653350503';

         $clients = $clients->take(50);

        $message = "📢 *EDEN GROUP - Nouveaux clients*\n\n";
        $message .= "Voici la liste des clients récents :\n\n";

        foreach ($clients as $index => $client) {
            $message .= ($index + 1) . ". *" . $client->name . "*\n";
            $message .= "   📞 Tél : " . ($client->phone ?? 'Non renseigné') . "\n";

            if ($client->is_new) {
                $message .= "   🆕 *Nouveau client*\n";
            }

            if ($client->sexe) {
                $message .= "   👤 Sexe : "
                    . ($client->sexe === 'masculin' ? 'Masculin' : 'Féminin')
                    . "\n";
            }

            if ($client->dossiers->count()) {
                $message .= "   📂 " . $client->dossiers->count() . " dossier(s)\n";
            }

            $message .= "\n";
        }

        $message .= "\n---\n";
        $message .= "📅 Envoyé le " . now()->format('d/m/Y à H:i');
        $message .= "\n🔗 EDEN GROUP - Suivi Client";
        $message = mb_substr($message, 0, 1500);

        return response()->json([
            'success' => true,
            'whatsapp_url' => "https://wa.me/{$whatsappNumber}?text=" . urlencode($message),
            'message' => $message,
            'count' => $clients->count(),
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | WHATSAPP CLIENT
    |--------------------------------------------------------------------------
    */

    public function whatsappClient(Client $client)
    {
        $client = $this->clientAccessible($client->id);

        $client->load([
            'dossiers' => function ($q) {
                $this->scopeDossiers($q);

                $q->with([
                    'grandSite',
                    'beneficiaires',
                    'affectations.lot',
                ]);
            },
        ]);

        $message = "📢 *EDEN GROUP - Client*\n\n";
        $message .= "👤 *" . $client->name . "*\n";
        $message .= "📞 " . ($client->phone ?? '-') . "\n";

        if ($client->sexe) {
            $message .= "👤 Sexe : "
                . ($client->sexe === 'masculin' ? 'Masculin' : 'Féminin')
                . "\n";
        }

        $message .= "📂 " . $client->dossiers->count() . " dossier(s)\n";

        foreach ($client->dossiers as $dossier) {
            $message .= "\n📁 *" . $dossier->nom_dossier . "*\n";
            $message .= "  🏢 " . ($dossier->grandSite?->nom ?? '-') . "\n";
            $message .= "  📐 " . number_format(
                $dossier->superficie_voulue ?? 0,
                0,
                ',',
                ' '
            ) . " m²\n";

            if ($dossier->beneficiaires->count()) {
                $message .= "  👥 Bénéficiaires : "
                    . $dossier->beneficiaires->count() . "\n";

                foreach ($dossier->beneficiaires as $b) {
                    $message .= "    • " . $b->nom . " — "
                        . number_format($b->superficie_attribuee, 0, ',', ' ')
                        . " m²\n";
                }
            }
        }

        $message .= "\n📅 " . now()->format('d/m/Y à H:i');
        $message .= "\n🔗 EDEN GROUP";

        $number = $client->phone
            ? preg_replace('/[^0-9]/', '', $client->phone)
            : '237653350503';

        if (strlen($number) === 9) {
            $number = '237' . $number;
        }

        $message = mb_substr($message, 0, 1500);

return redirect(
    "https://wa.me/{$number}?text=" . urlencode($message)
);
    }

    /*
    |--------------------------------------------------------------------------
    | ÉTAPE GROUPÉE
    |--------------------------------------------------------------------------
    */

    public function etapeGroupee(Request $request)
    {
        $request->validate([
            'etape' => 'required|in:implantation_prevue,deja_implante,dossier_technique,morcellement',
            'date' => 'required|date',
            'client_ids' => 'nullable|array',
            'client_ids.*' => 'exists:clients,id',
            'beneficiaire_ids' => 'nullable|array',
            'beneficiaire_ids.*' => 'exists:beneficiaires,id',
        ]);

        $etape = $request->etape;
        $date = $request->date;

        $clientIds = $request->input('client_ids', []);
        $benefIds = $request->input('beneficiaire_ids', []);

        $totalClients = 0;
        $totalBenefs = 0;

        if ($clientIds) {
            $dossiers = $this->scopeDossiers(
                DossierClient::whereIn('client_id', $clientIds)
            )->get();

            foreach ($dossiers as $dossier) {
                $this->appliquerEtape($dossier, $etape, $date);
                $totalClients++;
            }
        }

        if ($benefIds) {
            $beneficiaires = Beneficiaire::whereIn('id', $benefIds)
                ->whereHas('dossier', function ($q) {
                    $this->scopeDossiers($q);
                })
                ->get();

            foreach ($beneficiaires as $beneficiaire) {
                $this->appliquerEtapeBenef($beneficiaire, $etape, $date);
                $totalBenefs++;
            }
        }

        return response()->json([
            'success' => true,
            'message' => "Étape appliquée à {$totalClients} dossier(s) et {$totalBenefs} bénéficiaire(s).",
            'clients' => $totalClients,
            'benefs' => $totalBenefs,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | HELPERS ÉTAPES
    |--------------------------------------------------------------------------
    */

    private function appliquerEtape($dossier, $etape, $date)
    {
        $etapes = [
            'implantation_prevue' => 1,
            'deja_implante' => 2,
            'dossier_technique' => 3,
            'morcellement' => 4,
        ];

        $champs = [
            'implantation_prevue' => 'date_implantation_prevue',
            'deja_implante' => 'date_deja_implante',
            'dossier_technique' => 'date_dossier_technique',
            'morcellement' => 'date_morcellement',
        ];

        $ordreEtape = $etapes[$etape];
        $data = [];

        foreach ($etapes as $nom => $ordre) {
            if ($ordre <= $ordreEtape && empty($dossier->{$champs[$nom]})) {
                $data[$champs[$nom]] = $nom === $etape
                    ? $date
                    : now()->format('Y-m-d');
            }
        }

        $data['etape_actuelle'] = $etape;

        $dossier->update($data);

        HistoriqueService::log(
            $dossier->id,
            'modification_beneficiaire',
            "Étape « " . DossierClient::etapesConfig()[$etape]['label']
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
            'deja_implante' => 2,
            'dossier_technique' => 3,
            'morcellement' => 4,
        ];

        $champs = [
            'implantation_prevue' => 'implantation_prevue',
            'deja_implante' => 'deja_implante',
            'dossier_technique' => 'dossier_technique',
            'morcellement' => 'morcellement',
        ];

        $ordreEtape = $etapes[$etape];
        $data = [];

        foreach ($etapes as $nom => $ordre) {
            if ($ordre <= $ordreEtape && empty($benef->{$champs[$nom]})) {
                $data[$champs[$nom]] = $nom === $etape
                    ? $date
                    : now()->format('Y-m-d');
            }
        }

        $data['etape_actuelle'] = $etape;

        $benef->update($data);

        HistoriqueService::log(
            $benef->dossier_client_id,
            'modification_beneficiaire',
            "Étape « " . Beneficiaire::etapesConfig()[$etape]['label']
                . " » appliquée au bénéficiaire « {$benef->nom} » (groupé)",
            'beneficiaire',
            $benef->id,
            null,
            ['etape' => $etape, 'date' => $date],
            $benef->id
        );
    }

    /*
    |--------------------------------------------------------------------------
    | TOGGLE ANTIDATE
    |--------------------------------------------------------------------------
    */

    public function toggleAntidate($clientId)
    {
        $client = $this->clientAccessible($clientId);

        $this->autoriserModificationClient($client);

        $nouveauStatut = $client->toggleAntidate();

        return response()->json([
            'success' => true,
            'antidate' => $nouveauStatut,
            'message' => $nouveauStatut
                ? 'Client marqué comme ANTIDATÉ'
                : 'Marque ANTIDATÉ retirée',
        ]);
    }
}
