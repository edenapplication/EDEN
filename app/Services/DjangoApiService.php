<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
class DjangoApiService
{
    protected string $url;
    protected string $token;
    protected int $timeout;

    public function __construct()
    {
        $this->url     = rtrim(config('services.django.url'), '/');
        $this->token   = config('services.django.token');
        $this->timeout = (int) config('services.django.timeout', 60);
    }

    /**
     * Test de connectivité (endpoint public)
     */
    public function ping(): array
    {
        try {
            $response = Http::timeout(10)->get("{$this->url}/api/ping/");

            return [
                'success' => $response->successful(),
                'data'    => $response->json(),
            ];
        } catch (\Exception $e) {
            Log::error('Django ping error: ' . $e->getMessage());

            return [
                'success' => false,
                'error'   => $e->getMessage()
            ];
        }
    }

    /**
     * Récupère la liste de tous les clients Django
     */
    public function getClientsExistants(): array
    {
        try {
            $response = Http::withHeaders([
                    'Authorization' => 'Token ' . $this->token,
                ])
                ->timeout($this->timeout)
                ->acceptJson()
                ->get("{$this->url}/api/clients/existants/");

            if ($response->successful()) {
                return [
                    'success' => true,
                    'data'    => $response->json()
                ];
            }

            Log::warning('Django getClientsExistants failed', [
                'status' => $response->status(),
                'body'   => $response->body(),
            ]);

            return [
                'success' => false,
                'error'   => 'Django HTTP ' . $response->status(),
            ];
        } catch (\Exception $e) {
            Log::error('Django getClientsExistants error: ' . $e->getMessage());

            return [
                'success' => false,
                'error'   => $e->getMessage()
            ];
        }
    }

    /**
     * Envoie une liste de clients vers Django
     */
    public function importerClients(array $clients): array
    {
        try {
            $response = Http::withHeaders([
                    'Authorization' => 'Token ' . $this->token,
                ])
                ->timeout($this->timeout)
                ->acceptJson()
                ->post("{$this->url}/api/import/clients/", [
                    'clients' => $clients,
                ]);

            if ($response->successful()) {
                return [
                    'success' => true,
                    'data'    => $response->json()
                ];
            }

            Log::error('Django import failed', [
                'status' => $response->status(),
                'body'   => $response->body(),
            ]);

            return [
                'success' => false,
                'error'   => $response->json()['error']
                    ?? 'Erreur Django HTTP ' . $response->status(),
            ];
        } catch (\Exception $e) {
            Log::error('Django import error: ' . $e->getMessage());

            return [
                'success' => false,
                'error'   => $e->getMessage()
            ];
        }
    }
}
