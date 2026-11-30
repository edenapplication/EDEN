<?php

namespace Database\Seeders;

use App\Models\Agence;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        // 1. Référentiel des agences
        $this->call([
            AgenceSeeder::class,
        ]);

        // 2. Super admin (accès global, sans agence)
        User::updateOrCreate(
            ['email' => 'admin@example.com'],
            [
                'name'                 => 'Super Admin',
                'reference'            => 'ADMIN-001',
                'password'             => Hash::make('password'),
                'role'                 => 'admin',
                'actif'                => true,
                'agence_id'            => null,
                'acces_toutes_agences' => true,
            ]
        );

        // 3. Utilisateur de test rattaché à Douala
        $douala = Agence::where('code', 'AG-DLA')->first();

        User::updateOrCreate(
            ['email' => 'test@example.com'],
            [
                'name'                 => 'Test User',
                'reference'            => 'TEST-001',
                'password'             => Hash::make('password'),
                'role'                 => 'commercial',
                'actif'                => true,
                'agence_id'            => $douala?->id,
                'acces_toutes_agences' => false,
            ]
        );
    }
}