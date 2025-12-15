<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Militaire;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;

class MilitaireUserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Vérifier si l'utilisateur existe déjà
        $existingUser = User::where('matricule', 'MIL001')
            ->orWhere('email', 'mil001@armee.sn')
            ->first();

        if ($existingUser) {
            $this->command->warn('Un utilisateur avec le matricule MIL001 existe déjà. Suppression...');
            // Supprimer le militaire associé s'il existe
            Militaire::where('user_id', $existingUser->id)->delete();
            $existingUser->delete();
        }

        DB::beginTransaction();
        try {
            // Créer l'utilisateur
            $user = User::create([
                'name' => 'Militaire Test',
                'email' => 'mil001@armee.sn',
                'matricule' => 'MIL001',
                'password' => Hash::make('Azerty2025@'),
                'role' => 'militaire',
                'email_verified_at' => now(),
            ]);

            // Créer l'enregistrement militaire associé
            $militaire = Militaire::create([
                'user_id' => $user->id,
                'matricule' => 'MIL001',
                'nom' => 'Test',
                'prenom' => 'Militaire',
                'grade' => null,
                'photo' => null,
                'unite' => null,
                'dateNaissance' => null,
                'telephone' => null,
                'posteAffectation' => null,
                'chefPosteId' => null,
                'statutCompte' => 'actif',
                'statut' => null,
                'notes' => null,
            ]);

            DB::commit();

            $this->command->info('Utilisateur militaire créé avec succès !');
            $this->command->info('Matricule: MIL001');
            $this->command->info('Email: mil001@armee.sn');
            $this->command->info('Password: Azerty2025@');
            $this->command->info('Role: militaire');
        } catch (\Exception $e) {
            DB::rollBack();
            $this->command->error('Erreur lors de la création: ' . $e->getMessage());
            throw $e;
        }
    }
}





