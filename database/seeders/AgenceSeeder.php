<?php

namespace Database\Seeders;

use App\Models\Agence;
use Illuminate\Database\Seeder;

class AgenceSeeder extends Seeder
{
    public function run(): void
    {
        $agences = [
            ['nom' => 'Siège / Direction Générale', 'code' => 'DG',     'ville' => 'Douala'],
            ['nom' => 'Agence Douala',              'code' => 'AG-DLA', 'ville' => 'Douala'],
            ['nom' => 'Agence Yaoundé',             'code' => 'AG-YDE', 'ville' => 'Yaoundé'],
            ['nom' => 'Agence Bafoussam',           'code' => 'AG-BFX', 'ville' => 'Bafoussam'],
            ['nom' => 'Agence Garoua',              'code' => 'AG-GRA', 'ville' => 'Garoua'],
        ];

        foreach ($agences as $a) {
            Agence::updateOrCreate(['code' => $a['code']], $a);
        }
    }
}