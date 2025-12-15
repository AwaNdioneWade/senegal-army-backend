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
        Schema::create('militaires', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->onDelete('cascade');
            $table->string('matricule')->unique();
            $table->string('nom');
            $table->string('prenom');
            $table->string('grade')->nullable();
            $table->string('photo')->nullable();
            $table->string('unite')->nullable();
            $table->date('dateNaissance')->nullable();
            $table->string('telephone')->nullable();
            $table->string('posteAffectation')->nullable();
            $table->unsignedBigInteger('chefPosteId')->nullable();
            $table->foreign('chefPosteId')->references('id')->on('users')->onDelete('set null');
            $table->enum('statutCompte', ['actif', 'inactif'])->default('actif');
            $table->string('statut')->nullable(); // Statut opérationnel
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('militaires');
    }
};

