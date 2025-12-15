<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('affectations_poste', function (Blueprint $table) {
            $table->id();
            $table->foreignId('posteId')->constrained('postes')->onDelete('cascade');
            $table->foreignId('militaireId')->constrained('militaires', 'user_id')->onDelete('cascade');
            $table->date('dateDebut');
            $table->date('dateFin')->nullable();
            $table->enum('statutAffectation', ['en cours', 'terminée', 'suspendue'])->default('en cours');
            $table->timestamps();
            
            // Index pour améliorer les performances
            $table->index('posteId');
            $table->index('militaireId');
            $table->index('statutAffectation');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('affectations_poste');
    }
};

