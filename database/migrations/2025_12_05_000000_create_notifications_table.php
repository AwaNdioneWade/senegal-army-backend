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
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('militaireId')->constrained('militaires', 'user_id')->onDelete('cascade');
            $table->foreignId('gardeId')->nullable()->constrained('gardes')->onDelete('cascade');
            $table->string('type'); // 'Rappel', 'Changement', 'Alerte', 'Info'
            $table->string('title'); // Titre de la notification
            $table->text('message'); // Message de la notification
            $table->boolean('seen')->default(false); // Si la notification a été vue
            $table->timestamp('readAt')->nullable(); // Date de lecture
            $table->timestamps();
            
            // Index pour optimiser les requêtes
            $table->index(['militaireId', 'seen'], 'notifications_militaireid_seen_index');
            $table->index(['militaireId', 'created_at'], 'notifications_militaireid_created_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};

