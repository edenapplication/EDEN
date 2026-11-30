
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Anciennes directions => nouvelles agences.
     */
    private array $mapping = [
        'baffoussam' => [
            'nom'  => 'Baffoussam',
            'code' => 'AG-BAF',
            'ville' => 'Baffoussam',
        ],
        'bagante' => [
            'nom'  => 'Baganté',
            'code' => 'AG-BAG',
            'ville' => 'Baganté',
        ],
        'dschang' => [
            'nom'  => 'Dschang',
            'code' => 'AG-DSC',
            'ville' => 'Dschang',
        ],
        'direction_generale' => [
            'nom'  => 'Direction Générale',
            'code' => 'AG-DG',
            'ville' => null,
        ],
    ];

    private function normaliser(string $value): string
    {
        return Str::lower(Str::ascii(trim($value)));
    }

    public function up(): void
    {
        foreach ($this->mapping as $ancienneDirection => $infos) {

            /*
             * Recherche d'une agence déjà existante
             * par code ou par nom.
             */
            $agence = DB::table('agences')
                ->where('code', $infos['code'])
                ->orWhere('nom', $infos['nom'])
                ->first();

            /*
             * Si elle n'existe pas, on la crée.
             */
            if (!$agence) {
                $agenceId = DB::table('agences')->insertGetId([
                    'nom'        => $infos['nom'],
                    'code'       => $infos['code'],
                    'ville'      => $infos['ville'],
                    'telephone'  => null,
                    'actif'      => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                $agenceId = $agence->id;
            }

            /*
             * Rattachement des anciens dossiers
             * à la nouvelle agence.
             */
            DB::table('dossiers_clients')
                ->where('direction', $ancienneDirection)
                ->whereNull('agence_id')
                ->update([
                    'agence_id' => $agenceId,
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        /*
         * On annule les rattachements réalisés par cette migration.
         * Les agences sont conservées pour éviter de supprimer
         * des agences qui pourraient avoir été utilisées entre-temps.
         */
        foreach ($this->mapping as $ancienneDirection => $infos) {

            $agence = DB::table('agences')
                ->where('code', $infos['code'])
                ->first();

            if (!$agence) {
                continue;
            }

            DB::table('dossiers_clients')
                ->where('direction', $ancienneDirection)
                ->where('agence_id', $agence->id)
                ->update([
                    'agence_id' => null,
                    'updated_at' => now(),
                ]);
        }
    }
};
