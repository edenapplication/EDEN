<?php
// app/Console/Commands/EquilibrerBeneficiaires.php

namespace App\Console\Commands;

use App\Models\Beneficiaire;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class EquilibrerBeneficiaires extends Command
{
    protected $signature = 'beneficiaires:equilibrer
                            {--dry-run : Afficher les changements sans les enregistrer}
                            {--force   : Appliquer sans confirmation}';

    protected $description = 'Recalcule superficie_attribuee : lots si présents, sinon superficie du dossier pour le porteur seul sans lot';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $force  = (bool) $this->option('force');

        $this->info('══════════════════════════════════════════════════════');
        $this->info('  ÉQUILIBRAGE DES BÉNÉFICIAIRES');
        $this->info('══════════════════════════════════════════════════════');
        $this->newLine();

        if ($dryRun) {
            $this->warn('⚠️  MODE DRY-RUN : aucun changement ne sera enregistré.');
            $this->newLine();
        }

        // ✅ On analyse TOUS les bénéficiaires et on calcule la superficie attendue
        $beneficiaires = Beneficiaire::with(['dossier', 'affectations.lot'])->get();

        $aCorriger = $beneficiaires->filter(function (Beneficiaire $b) {
            $attendue = $this->calculerSuperficieAttendue($b);
            return abs((float) $b->superficie_attribuee - $attendue) > 0.01;
        });

        if ($aCorriger->isEmpty()) {
            $this->info('✅ Aucun bénéficiaire à équilibrer. Tout est déjà cohérent.');
            return self::SUCCESS;
        }

        $this->info("🔍 {$aCorriger->count()} bénéficiaire(s) à équilibrer :");
        $this->newLine();

        $rows = $aCorriger->map(function (Beneficiaire $b) {
            $attendue = $this->calculerSuperficieAttendue($b);
            $raison = $this->determinerRaison($b);

            return [
                'ID'            => $b->id,
                'Nom'           => $b->nom,
                'Dossier'       => $b->dossier?->nom_dossier ?? '—',
                'Porteur'       => $b->est_porteur ? 'OUI' : 'non',
                'Nb lots'       => $b->affectations->count(),
                'Raison'        => $raison,
                'Superf. avant' => number_format((float) $b->superficie_attribuee, 0, ',', ' '),
                'Superf. après' => number_format($attendue, 0, ',', ' '),
            ];
        })->toArray();

        $this->table(
            ['ID', 'Nom', 'Dossier', 'Porteur', 'Nb lots', 'Raison', 'Superf. avant', 'Superf. après'],
            $rows
        );

        $this->newLine();

        if ($dryRun) {
            $this->info('✅ Dry-run terminé. Relancez sans --dry-run pour appliquer.');
            return self::SUCCESS;
        }

        if (!$force && !$this->confirm('Confirmer l\'application de ces changements ?', true)) {
            $this->warn('❌ Opération annulée.');
            return self::FAILURE;
        }

        DB::beginTransaction();
        try {
            $updated = 0;

            foreach ($aCorriger as $b) {
                $attendue = $this->calculerSuperficieAttendue($b);
                $b->superficie_attribuee = $attendue;
                $b->save();
                $updated++;

                $this->line(sprintf(
                    '  ✅ [ID %d] %s → %s m²',
                    $b->id,
                    $b->nom,
                    number_format($attendue, 0, ',', ' ')
                ));
            }

            DB::commit();

            $this->newLine();
            $this->info("🎉 {$updated} bénéficiaire(s) équilibré(s) avec succès.");
            return self::SUCCESS;

        } catch (\Exception $e) {
            DB::rollBack();
            $this->error('❌ Erreur : ' . $e->getMessage());
            return self::FAILURE;
        }
    }

    /**
     * Calcule la superficie attendue selon la règle métier :
     * - lots affectés → somme des lots
     * - porteur sans lot ET seul bénéficiaire du dossier → superficie du dossier
     * - sinon → 0
     */
    private function calculerSuperficieAttendue(Beneficiaire $b): float
    {
        // Cas 1 : des lots → somme des lots
        if ($b->affectations->isNotEmpty()) {
            return (float) $b->affectations
                ->sum(fn($a) => $a->lot?->superficie ?? 0);
        }

        // Cas 2 : porteur sans lot ET seul bénéficiaire du dossier
        $dossier = $b->dossier;
        if (!$dossier) return 0.0;

        $estPorteur = (int) $b->client_id === (int) $dossier->client_id;
        $seulBenef  = $dossier->beneficiaires()->count() === 1;

        if ($estPorteur && $seulBenef) {
            return (float) ($dossier->superficie_dossier ?? 0);
        }

        // Cas 3 : tout le reste → 0
        return 0.0;
    }

    /**
     * Explique pourquoi le bénéficiaire est corrigé (affichage lisible)
     */
    private function determinerRaison(Beneficiaire $b): string
    {
        if ($b->affectations->isNotEmpty()) {
            return 'Somme des lots';
        }

        $dossier = $b->dossier;
        if ($dossier
            && (int) $b->client_id === (int) $dossier->client_id
            && $dossier->beneficiaires()->count() === 1
        ) {
            return 'Porteur seul sans lot → dossier';
        }

        return 'Sans lot → 0';
    }
}