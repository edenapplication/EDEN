<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('agence_id')
                  ->nullable()
                  ->after('reference')
                  ->constrained('agences')
                  ->nullOnDelete();

            $table->boolean('acces_toutes_agences')
                  ->default(false)
                  ->after('agence_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['agence_id']);
            $table->dropColumn(['agence_id', 'acces_toutes_agences']);
        });
    }
};