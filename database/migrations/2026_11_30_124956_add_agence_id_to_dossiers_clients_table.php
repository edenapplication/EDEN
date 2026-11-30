
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Normalise une chaîne pour faciliter la comparaison :
     * - minuscules
     * - suppression des accents
     * - suppression des espaces et caractères spéciaux
     */
    private function normaliser(string $value): string
    {
        return Str::lower(
            Str::ascii(trim($value))
        );
    }

    public function up(): void
    {
        Schema::table('dossiers_clients', function (Blueprint $table) {
            $table->foreignId('agence_id')
                ->nullable()
                ->after('direction')
                ->constrained('agences')
                ->nullOnDelete();
        });

        /*
         * Correspondance entre les anciennes directions
         * et les nouvelles agences.
         *
         * On compare avec le nom, le code ou la ville
         * de l'agence existante.
         */
        $correspondances = [
            'baffoussam' => ['baffoussam'],
            'bagante' => ['bagante'],
            'dschang' => ['dschang'],
            'direction_generale' => [
                'directiongenerale',
                'directiongeneral',
                'siege',
                'dg',
            ],
        ];

        $agences = DB::table('agences')->get();

        foreach ($correspondances as $ancienneDirection => $aliases) {

            $aliasesNormalises = array_map(
                fn ($alias) => $this->normaliser($alias),
                $aliases
            );

            $agenceCorrespondante = $agences->first(function ($agence) use ($aliasesNormalises) {

                $valeursAgence = [
                    $agence->nom,
                    $agence->code,
                    $agence->ville,
                ];

                foreach ($valeursAgence as $valeur) {
                    if (!$valeur) {
                        continue;
                    }

                    $valeurNormalisee = $this->normaliser($valeur);

                    if (in_array($valeurNormalisee, $aliasesNormalises, true)) {
                        return true;
                    }
                }

                return false;
            });

            // Si aucune agence ne correspond, on ne force aucune attribution.
            if (!$agenceCorrespondante) {
                continue;
            }

            DB::table('dossiers_clients')
                ->where('direction', $ancienneDirection)
                ->update([
                    'agence_id' => $agenceCorrespondante->id,
                ]);
        }
    }

    public function down(): void
    {
        Schema::table('dossiers_clients', function (Blueprint $table) {
            $table->dropForeign(['agence_id']);
            $table->dropColumn('agence_id');
        });
    }
};
