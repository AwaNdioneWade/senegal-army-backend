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
        Schema::create('chefs_postes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->onDelete('cascade');
            $table->string('matricule')->unique();
            $table->string('nom');
            $table->string('prenom');
            $table->enum('genre', ['H', 'F'])->nullable();
            $table->date('dateNaissance')->nullable();
            $table->string('telephone')->nullable();
            $table->string('poste')->nullable(); // Le poste qu'il dirige
            $table->enum('typePoste', ['monovalent', 'polyvalent'])->nullable();
            $table->date('dateAffectation')->nullable();
            $table->string('quartTravail')->nullable();
            $table->string('email')->nullable();
            $table->enum('statutCompte', ['actif', 'désactivé', 'en attente'])->default('actif');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('chefs_postes');
    }
};

