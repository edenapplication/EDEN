<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('PRAGMA foreign_keys = OFF');

        $rows = DB::table('rapports_logistiques')->get();

        Schema::dropIfExists('rapports_logistiques');

        Schema::create('rapports_logistiques', function (Blueprint $table) {
            $table->id();
            $table->string('titre')->nullable();
            $table->text('note')->nullable();
            $table->string('type')->default('pdf');
            $table->string('chemin_fichier');
            $table->string('nom_fichier');
            $table->integer('nb_dossiers')->default(0);
            $table->integer('nb_beneficiaires')->default(0);
            $table->decimal('total_prix', 15, 2)->default(0);
            $table->decimal('total_paye', 15, 2)->default(0);
            $table->decimal('total_reste', 15, 2)->default(0);
            $table->decimal('total_global_encaisse', 15, 2)->default(0);
            $table->decimal('frais_transport', 15, 2)->default(0);
            $table->decimal('reste_a_reverser', 15, 2)->default(0);
            $table->text('filtres')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        foreach ($rows as $row) {
            $data = (array) $row;

            if (!empty($data['user_id'])
                && !DB::table('users')->where('id', $data['user_id'])->exists()) {
                $data['user_id'] = null;
            }

            DB::table('rapports_logistiques')->insert($data);
        }

        DB::statement('PRAGMA foreign_keys = ON');
    }

    public function down(): void
    {
        // no-op
    }
};