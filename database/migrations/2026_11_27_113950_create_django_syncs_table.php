<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('django_syncs', function (Blueprint $table) {
            $table->id();
            $table->datetime('imported_at');
            $table->string('file_name')->nullable();
            $table->integer('total_rows')->default(0);
            $table->integer('clients_created')->default(0);
            $table->integer('clients_updated')->default(0);
            $table->integer('dossiers_created')->default(0);
            $table->integer('dossiers_skipped')->default(0);
            $table->integer('errors_count')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('raw_data')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('django_syncs');
    }
};