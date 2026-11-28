<?php

namespace App\Http\Controllers;

use App\Models\Beneficiaire;
use App\Models\DjangoSync;
use App\Services\DjangoApiService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class DjangoSyncController extends Controller
{
    protected DjangoApiService $django;

    public function __construct(DjangoApiService $django)
    {
        $this->django = $django;
    }

    /**
     * Affiche les bénéficiaires déjà synchronisés
     * et ceux qui ne le sont pas encore.
     */
    public function index()
    {
        $djangoStatus = 'ok';
        $djangoError = null;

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
            $djangoError = $e->getMessage();

            Log::error('Connexion Django impossible', [
                'message' => $e->getMessage(),
            ]);
        }

        // Index des usernames existants dans Django.
        $usersDjango = collect($clientsDjango)
            ->filter(fn ($user) => !empty($user['username']))
            ->keyBy(fn ($user) => mb_strtoupper(
                trim($user['username']),
                'UTF-8'
            ));

        // Récupération des bénéficiaires Laravel.
        $beneficiaires = Beneficiaire::with([
            'dossier',
            'client',
            'affectations.lot',
        ])
        ->orderByDesc('created_at')
        ->get();

        $dansDjango = collect();
        $pasDansDjango = collect();

        foreach ($beneficiaires as $beneficiaire) {

            $username = $this->genererIdentifiant($beneficiaire);

            $cle = mb_strtoupper($username, 'UTF-8');

            if ($usersDjango->has($cle)) {

                $dansDjango->push([
                    'beneficiaire' => $beneficiaire,
                    'django_username' => $usersDjango[$cle]['username'],
                ]);

            } else {

                $pasDansDjango->push([
                    'beneficiaire' => $beneficiaire,
                    'django_username' => $username,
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
     * Envoie les bénéficiaires sélectionnés vers Django.
     *
     * Le compte créé dans Django conserve role = client.
     */
    public function envoyer(Request $request)
    {
        $validated = $request->validate([
            'beneficiaire_ids' => ['required', 'array', 'min:1'],
            'beneficiaire_ids.*' => [
                'required',
                'integer',
                'distinct',
                'exists:beneficiaires,id',
            ],
        ]);

        $beneficiaires = Beneficiaire::with([
            'dossier.paiements',
            'dossier.grandSite',
            'client',
            'affectations.lot',
        ])
        ->whereIn('id', $validated['beneficiaire_ids'])
        ->get();

        if ($beneficiaires->isEmpty()) {
            return response()->json([
                'success' => false,
                'error' => 'Aucun bénéficiaire trouvé.',
            ], 404);
        }

        $payload = [];

        foreach ($beneficiaires as $beneficiaire) {

            $nom = trim($beneficiaire->nom ?? '');

            if ($nom === '') {
                continue;
            }

            // Le nom et le username sont envoyés en MAJUSCULES.
            $username = $this->genererIdentifiant($beneficiaire);

            $dossiers = [];

            $dossier = $beneficiaire->dossier;

            if ($dossier) {

                $paiement = $dossier->paiements->first();

                $datePaiement = null;

                if ($paiement && $paiement->date_paiement) {
                    $datePaiement = Carbon::parse(
                        $paiement->date_paiement
                    )->format('Y-m-d');
                }

                $dossiers[] = [
                    'laravel_id' => $dossier->id,
                    'intitule' => $dossier->nom_dossier,
                    'superficie' => $beneficiaire->superficie_effective,
                    'date_paiement' => $datePaiement,
                    'notes' => 'EDEN GROUP',
                ];
            }

            $payload[] = [
                'laravel_id' => $beneficiaire->id,
                'username' => $username,
                'nom' => $username,
                'email' => $this->genererEmail($username),
                'phone' => $beneficiaire->telephone
                    ?: ($beneficiaire->client?->phone ?? ''),
                'city' => 'Yaoundé',
                'sexe' => $beneficiaire->sexe ?: 'masculin',
                'dossiers' => $dossiers,
            ];
        }

        if (empty($payload)) {
            return response()->json([
                'success' => false,
                'error' => 'Aucun bénéficiaire valide à synchroniser.',
            ], 422);
        }

        try {

            // Même endpoint Django : /api/import/clients/
            $resultat = $this->django->importerClients($payload);

            if (!is_array($resultat)) {
                throw new \RuntimeException(
                    'Réponse Django invalide.'
                );
            }

            $data = $resultat['data'] ?? $resultat;

            if (isset($data['error'])) {
                return response()->json([
                    'success' => false,
                    'error' => $data['error'],
                ], 400);
            }

            $clientsCreated = $data['clients_created'] ?? 0;
            $clientsUpdated = $data['clients_updated'] ?? 0;
            $dossiersCreated = $data['dossiers_created'] ?? 0;
            $dossiersSkipped = $data['dossiers_skipped'] ?? 0;
            $errors = $data['errors'] ?? [];

            // Enregistrement de l'historique de synchronisation.
            DjangoSync::create([
                'imported_at'      => now(),
                'clients_created' => $clientsCreated,
                'clients_updated' => $clientsUpdated,
                'dossiers_created' => $dossiersCreated,
                'dossiers_skipped' => $dossiersSkipped,
                'errors_count' => count($errors),
            ]);

            $message = sprintf(
                '%d compte(s) créé(s), %d mis à jour, %d dossier(s) créé(s).',
                $clientsCreated,
                $clientsUpdated,
                $dossiersCreated
            );

            return response()->json([
                'success' => true,
                'message' => $message,
                'clients_created' => $clientsCreated,
                'clients_updated' => $clientsUpdated,
                'dossiers_created' => $dossiersCreated,
                'dossiers_skipped' => $dossiersSkipped,
                'errors' => $errors,
            ]);

        } catch (\Throwable $e) {

            Log::error('Erreur synchronisation Django', [
                'message' => $e->getMessage(),
                'beneficiaire_ids' => $validated['beneficiaire_ids'],
            ]);

            return response()->json([
                'success' => false,
                'error' => 'Erreur pendant la synchronisation : '
                    . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Retourne exactement le nom du bénéficiaire en majuscules.
     */
    private function genererIdentifiant(Beneficiaire $beneficiaire): string
    {
        return mb_strtoupper(
            trim($beneficiaire->nom ?? ''),
            'UTF-8'
        );
    }

    /**
     * Génère l'adresse email du compte Django.
     * L'email est normalisé en minuscules.
     */
    private function genererEmail(string $username): string
    {
        $email = Str::slug($username, '');

        if ($email === '') {
            $email = 'beneficiaire';
        }

        return strtolower($email) . '@edengroup.cm';
    }
}
