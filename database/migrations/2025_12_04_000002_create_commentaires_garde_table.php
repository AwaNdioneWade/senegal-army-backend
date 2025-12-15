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
        Schema::create('commentaires_garde', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gardeId')->constrained('gardes')->onDelete('cascade');
            $table->foreignId('userId')->constrained('users')->onDelete('cascade');
            $table->text('commentaire');
            $table->timestamps();
            
            // Index pour optimiser les requêtes
            $table->index(['gardeId', 'created_at'], 'commentaires_garde_gardeid_created_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('commentaires_garde');
    }
};

