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
        Schema::create('gardes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('militaireId')->constrained('militaires', 'user_id')->onDelete('cascade');
            $table->foreignId('posteId')->nullable()->constrained('postes')->onDelete('set null');
            $table->date('dateGarde'); // Date de la garde
            $table->time('heureDebut'); // Heure de début de la garde (format HH:MM:SS)
            $table->time('heureFin'); // Heure de fin de la garde (format HH:MM:SS)
            $table->string('fonctionJour')->nullable(); // Fonction pendant la garde
            $table->time('heurePrevue')->nullable(); // Heure prévue d'arrivée
            $table->time('heureArrivee')->nullable(); // Heure réelle d'arrivée
            $table->enum('statut', ['Prévu', 'Présent', 'En retard', 'Absent', 'Remplacé', 'Fin de garde validée'])->default('Prévu');
            $table->text('commentaire')->nullable();
            $table->foreignId('remplacePar')->nullable()->constrained('militaires', 'user_id')->onDelete('set null');
            $table->timestamps();
            
            // Index pour optimiser les requêtes de vérification
            $table->index(['militaireId', 'dateGarde'], 'gardes_militaireid_dategarde_index');
            $table->index(['dateGarde', 'posteId'], 'gardes_dategarde_posteid_index');
            $table->index(['militaireId', 'dateGarde', 'heureDebut', 'heureFin'], 'gardes_militaireid_dategarde_heures_index');
            
            // Contrainte : un militaire ne peut pas avoir plusieurs gardes qui se chevauchent
            // On gère cette contrainte au niveau applicatif
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('gardes');
    }
};

