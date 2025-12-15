<?php

namespace App\Console\Commands;

use App\Models\Militaire;
use App\Models\AffectationPoste;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ViderMilitairesTable extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'militaires:vider {--force : Force la suppression sans confirmation}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Vide la table des militaires (et les affectations associées)';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        if (!$this->option('force')) {
            if (!$this->confirm('Êtes-vous sûr de vouloir vider la table des militaires ? Cette action est irréversible.')) {
                $this->info('Opération annulée.');
                return 0;
            }
        }

        $this->info('Suppression des affectations associées...');
        
        // Supprimer d'abord les affectations (cascade)
        $affectationsCount = AffectationPoste::count();
        if ($affectationsCount > 0) {
            DB::table('affectations_poste')->delete();
            $this->info("✓ {$affectationsCount} affectation(s) supprimée(s).");
        } else {
            $this->info('✓ Aucune affectation à supprimer.');
        }

        $this->info('Suppression des militaires...');
        
        // Compter avant suppression
        $count = Militaire::count();
        
        if ($count > 0) {
            // Désactiver temporairement les contraintes de clé étrangère
            DB::statement('SET FOREIGN_KEY_CHECKS=0;');
            
            // Supprimer tous les militaires
            DB::table('militaires')->truncate();
            
            // Réactiver les contraintes
            DB::statement('SET FOREIGN_KEY_CHECKS=1;');
            
            $this->info("✓ {$count} militaire(s) supprimé(s).");
        } else {
            $this->info('✓ Aucun militaire à supprimer.');
        }
        
        $this->info('✓ Table des militaires vidée avec succès.');

        return 0;
    }
}

