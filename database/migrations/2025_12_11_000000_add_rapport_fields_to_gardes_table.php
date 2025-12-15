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
        Schema::table('gardes', function (Blueprint $table) {
            // Heure de fin effective (si pas déjà présent)
            if (!Schema::hasColumn('gardes', 'heureFinEffective')) {
                $table->time('heureFinEffective')->nullable()->after('heureFin');
            }
            
            // État de la garde (normale, incident mineur, incident grave)
            $table->enum('etatGarde', ['normale', 'incident_mineur', 'incident_grave'])->default('normale')->after('statut');
            
            // Observations du militaire
            $table->text('observations')->nullable()->after('etatGarde');
            
            // Signalement d'incident (oui/non)
            $table->boolean('signalementIncident')->default(false)->after('observations');
            
            // Heure de soumission du rapport
            $table->timestamp('heureSoumissionRapport')->nullable()->after('signalementIncident');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('gardes', function (Blueprint $table) {
            $table->dropColumn([
                'heureFinEffective',
                'etatGarde',
                'observations',
                'signalementIncident',
                'heureSoumissionRapport',
            ]);
        });
    }
};

