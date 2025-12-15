<?php

namespace App\Console\Commands;

use App\Models\ChefPoste;
use App\Models\Militaire;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DeleteMilitairesChefsPostes extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'militaires:delete-chefs-postes {--force : Force la suppression sans confirmation}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Supprime tous les militaires qui sont aussi chefs de poste';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        if (!$this->option('force')) {
            if (!$this->confirm('Êtes-vous sûr de vouloir supprimer tous les militaires qui sont chefs de poste ? Cette action est irréversible.')) {
                $this->info('Opération annulée.');
                return 0;
            }
        }

        $this->info('Recherche des militaires qui sont aussi chefs de poste...');
        
        // Désactiver temporairement les contraintes de clé étrangère
        DB::statement('SET FOREIGN_KEY_CHECKS=0;');
        
        // Trouver tous les chefs de poste
        $chefsPostes = ChefPoste::all();
        $this->info("✓ {$chefsPostes->count()} chef(s) de poste trouvé(s).");
        
        $deletedCount = 0;
        $deletedUsers = 0;
        $deletedMilitaires = 0;
        $deletedChefsPostes = 0;
        
        foreach ($chefsPostes as $chefPoste) {
            $userId = $chefPoste->user_id;
            
            if (!$userId) {
                continue;
            }
            
            // Trouver le militaire associé
            $militaire = Militaire::where('user_id', $userId)->first();
            
            if ($militaire) {
                $this->line("  - Suppression du militaire ID {$militaire->id} (user_id: {$userId}, matricule: {$militaire->matricule})");
                $militaire->delete();
                $deletedMilitaires++;
            }
            
            // Supprimer le chef de poste
            $this->line("  - Suppression du chef de poste ID {$chefPoste->id} (user_id: {$userId})");
            $chefPoste->delete();
            $deletedChefsPostes++;
            
            // Supprimer l'utilisateur
            $user = User::find($userId);
            if ($user && $user->role === 'chef_poste') {
                $this->line("  - Suppression de l'utilisateur ID {$userId} (email: {$user->email})");
                $user->delete();
                $deletedUsers++;
            }
            
            $deletedCount++;
        }
        
        // Réactiver les contraintes
        DB::statement('SET FOREIGN_KEY_CHECKS=1;');
        
        $this->info('');
        $this->info("✓ Suppression terminée avec succès !");
        $this->info("  - {$deletedCount} chef(s) de poste traité(s)");
        $this->info("  - {$deletedMilitaires} militaire(s) supprimé(s)");
        $this->info("  - {$deletedChefsPostes} chef(s) de poste supprimé(s)");
        $this->info("  - {$deletedUsers} utilisateur(s) supprimé(s)");

        return 0;
    }
}

