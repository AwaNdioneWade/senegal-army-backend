<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class UpdateAdminEmail extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'admin:update-email {matricule} {email}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Met à jour l\'email d\'un utilisateur admin par son matricule';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $matricule = $this->argument('matricule');
        $email = $this->argument('email');

        // Valider l'email
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error("L'adresse email '{$email}' n'est pas valide.");
            return 1;
        }

        // Chercher l'utilisateur par matricule
        $user = User::where('matricule', $matricule)->first();

        if (!$user) {
            $this->error("Aucun utilisateur trouvé avec le matricule '{$matricule}'.");
            return 1;
        }

        // Vérifier que l'email n'est pas déjà utilisé par un autre utilisateur
        $existingUser = User::where('email', $email)
            ->where('id', '!=', $user->id)
            ->first();

        if ($existingUser) {
            $this->error("L'adresse email '{$email}' est déjà utilisée par un autre utilisateur (ID: {$existingUser->id}).");
            return 1;
        }

        // Sauvegarder l'ancien email
        $oldEmail = $user->email;

        // Mettre à jour l'email
        $user->email = strtolower($email);
        $user->save();

        $this->info("Email mis à jour avec succès pour l'utilisateur '{$user->name}' (Matricule: {$matricule})");
        $this->line("Ancien email: {$oldEmail}");
        $this->line("Nouvel email: {$user->email}");

        return 0;
    }
}

