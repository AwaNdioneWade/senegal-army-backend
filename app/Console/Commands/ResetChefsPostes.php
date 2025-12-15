<?php

namespace App\Console\Commands;

use App\Models\ChefPoste;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class ResetChefsPostes extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'chefs-postes:reset';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Supprime tous les chefs de poste et crée un nouveau avec matricule CHF000';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Suppression de tous les chefs de poste...');
        
        // Compter avant suppression
        $chefsPostesCount = ChefPoste::count();
        $usersChefsCount = User::where('role', 'chef_poste')->count();
        
        if ($chefsPostesCount > 0 || $usersChefsCount > 0) {
            // Désactiver temporairement les contraintes de clé étrangère
            DB::statement('SET FOREIGN_KEY_CHECKS=0;');
            
            // Supprimer tous les chefs de poste
            if ($chefsPostesCount > 0) {
                DB::table('chefs_postes')->truncate();
                $this->info("✓ {$chefsPostesCount} chef(s) de poste supprimé(s) de la table chefs_postes.");
            }
            
            // Supprimer tous les users avec role chef_poste
            if ($usersChefsCount > 0) {
                User::where('role', 'chef_poste')->delete();
                $this->info("✓ {$usersChefsCount} utilisateur(s) chef(s) de poste supprimé(s) de la table users.");
            }
            
            // Réactiver les contraintes
            DB::statement('SET FOREIGN_KEY_CHECKS=1;');
        } else {
            $this->info('✓ Aucun chef de poste à supprimer.');
        }
        
        $this->info('');
        $this->info('Création d\'un nouveau chef de poste...');
        
        // Créer un nouveau User pour le chef de poste
        $email = 'chf000@armee.sn';
        $matricule = 'CHF000';
        $password = 'Azerty2025@';
        
        // Vérifier si l'email existe déjà
        $existingUser = User::where('email', $email)->first();
        if ($existingUser) {
            $this->warn("Un utilisateur avec l'email {$email} existe déjà. Suppression...");
            $existingUser->delete();
        }
        
        // Créer le User
        $user = User::create([
            'name' => 'Chef de Poste',
            'email' => $email,
            'matricule' => $matricule,
            'password' => Hash::make($password),
            'role' => 'chef_poste',
        ]);
        
        $this->info("✓ Utilisateur créé avec l'ID: {$user->id}");
        $this->info("  - Email: {$email}");
        $this->info("  - Matricule: {$matricule}");
        $this->info("  - Password: {$password}");
        
        // Créer le ChefPoste associé
        $chefPoste = ChefPoste::create([
            'user_id' => $user->id,
            'matricule' => $matricule,
            'nom' => 'Chef',
            'prenom' => 'de Poste',
            'poste' => '',
            'statutCompte' => 'actif',
            'dateAffectation' => now()->format('Y-m-d'),
        ]);
        
        $this->info("✓ Chef de poste créé avec l'ID: {$chefPoste->id}");
        $this->info('');
        $this->info('✓ Opération terminée avec succès !');
        $this->info('');
        $this->info('Identifiants de connexion:');
        $this->info("  Email: {$email}");
        $this->info("  Password: {$password}");

        return 0;
    }
}

