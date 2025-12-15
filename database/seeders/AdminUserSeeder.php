<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;

class AdminUserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Vérifier si l'admin existe déjà
        $existingAdmin = User::where('email', 'adm000@armee.sn')
            ->orWhere('role', 'admin')
            ->first();

        if ($existingAdmin) {
            $this->command->warn('Un utilisateur admin existe déjà. Suppression de l\'ancien admin...');
            $existingAdmin->delete();
        }

        // Créer l'utilisateur admin
        $admin = User::create([
            'name' => 'Administrateur',
            'email' => 'adm000@armee.sn',
            'matricule' => 'ADM000',
            'password' => Hash::make('Azerty2025@'),
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);

        $this->command->info('Utilisateur admin créé avec succès !');
        $this->command->info('Matricule: ADM000');
        $this->command->info('Email: adm000@armee.sn');
        $this->command->info('Password: Azerty2025@');
        $this->command->info('Role: admin');
    }
}

