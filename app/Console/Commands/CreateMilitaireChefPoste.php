<?php

namespace App\Console\Commands;

use App\Models\ChefPoste;
use App\Models\Militaire;
use App\Models\User;
use App\Models\Poste;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;

class CreateMilitaireChefPoste extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'militaire:create-chef-poste 
                            {--matricule= : Matricule du militaire (ex: CHF000)}
                            {--nom= : Nom du militaire}
                            {--prenom= : Prénom du militaire}
                            {--grade= : Grade (ex: Capitaine)}
                            {--email= : Email (optionnel, généré automatiquement si non fourni)}
                            {--password= : Mot de passe (par défaut: Azerty2025@)}
                            {--telephone= : Téléphone (9 chiffres)}
                            {--poste-affectation= : Poste d\'affectation du militaire}
                            {--poste-chef= : Poste où il sera chef}
                            {--unite= : Unité ou section}
                            {--date-naissance= : Date de naissance (YYYY-MM-DD)}
                            {--date-affectation-chef= : Date d\'affectation comme chef (YYYY-MM-DD)}
                            {--genre=H : Genre (H ou F)}
                            {--quart-travail= : Quart de travail (Jour, Nuit, Mixte)}
                            {--statut-compte=actif : Statut du compte (actif ou inactif)}
                            {--statut= : Statut opérationnel}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Crée un militaire qui est aussi chef de poste avec toutes les données';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Création d\'un militaire chef de poste...');
        $this->newLine();

        // Récupérer les données depuis les options ou demander interactivement
        $matricule = $this->option('matricule') ?: $this->ask('Matricule (ex: CHF000)', 'CHF000');
        $nom = $this->option('nom') ?: $this->ask('Nom', 'Chef');
        $prenom = $this->option('prenom') ?: $this->ask('Prénom', 'de Poste');
        $grade = $this->option('grade') ?: $this->ask('Grade', 'Capitaine');
        $password = $this->option('password') ?: $this->secret('Mot de passe (par défaut: Azerty2025@)', 'Azerty2025@');
        $telephone = $this->option('telephone') ?: $this->ask('Téléphone (9 chiffres, optionnel)', null);
        $posteAffectation = $this->option('poste-affectation') ?: $this->ask('Poste d\'affectation du militaire', null);
        $posteChef = $this->option('poste-chef') ?: $this->ask('Poste où il sera chef (obligatoire)', null);
        $unite = $this->option('unite') ?: $this->ask('Unité ou section (optionnel)', null);
        $dateNaissance = $this->option('date-naissance') ?: $this->ask('Date de naissance (YYYY-MM-DD, optionnel)', null);
        $dateAffectationChef = $this->option('date-affectation-chef') ?: now()->format('Y-m-d');
        $genre = $this->option('genre') ?: 'H';
        $quartTravail = $this->option('quart-travail') ?: $this->ask('Quart de travail (Jour, Nuit, Mixte, optionnel)', null);
        $statutCompte = $this->option('statut-compte') ?: 'actif';
        $statut = $this->option('statut') ?: $this->ask('Statut opérationnel (optionnel)', null);

        // Générer l'email si non fourni
        $email = $this->option('email') ?: strtolower($matricule) . '@armee.sn';

        // Validation
        if (empty($posteChef)) {
            $this->error('Le poste chef est obligatoire !');
            return 1;
        }

        // Vérifier si le matricule existe déjà
        $existingUser = User::where('email', $email)->orWhere('matricule', strtoupper($matricule))->first();
        if ($existingUser) {
            $this->error("Un utilisateur avec le matricule {$matricule} ou l'email {$email} existe déjà !");
            return 1;
        }

        // Vérifier si le poste existe
        $poste = Poste::where('nom', $posteChef)->first();
        if (!$poste) {
            $this->warn("Le poste '{$posteChef}' n'existe pas dans la base de données. Il sera créé quand même.");
        }

        DB::beginTransaction();
        try {
            // Créer l'utilisateur
            $user = User::create([
                'name' => trim($nom . ' ' . $prenom),
                'email' => strtolower($email),
                'matricule' => strtoupper($matricule),
                'password' => Hash::make($password),
                'role' => 'chef_poste',
            ]);

            $this->info("✓ Utilisateur créé avec l'ID: {$user->id}");

            // Créer le militaire
            $militaire = Militaire::create([
                'user_id' => $user->id,
                'matricule' => strtoupper($matricule),
                'nom' => $nom,
                'prenom' => $prenom,
                'grade' => $grade,
                'posteAffectation' => $posteAffectation,
                'telephone' => $telephone,
                'unite' => $unite,
                'dateNaissance' => $dateNaissance,
                'statutCompte' => $statutCompte,
                'statut' => $statut,
                'chefPosteId' => null, // Pas de chef de poste pour un chef de poste
            ]);

            $this->info("✓ Militaire créé avec l'ID: {$militaire->id}");

            // Créer le chef de poste
            $chefPoste = ChefPoste::create([
                'user_id' => $user->id,
                'matricule' => strtoupper($matricule),
                'nom' => $nom,
                'prenom' => $prenom,
                'genre' => $genre,
                'dateNaissance' => $dateNaissance,
                'telephone' => $telephone,
                'poste' => $posteChef,
                'typePoste' => $poste ? $poste->type : 'monovalent',
                'dateAffectation' => $dateAffectationChef,
                'quartTravail' => $quartTravail,
                'email' => strtolower($email),
                'statutCompte' => $statutCompte,
            ]);

            $this->info("✓ Chef de poste créé avec l'ID: {$chefPoste->id}");

            DB::commit();

            $this->newLine();
            $this->info('✓ Militaire chef de poste créé avec succès !');
            $this->newLine();
            $this->table(
                ['Champ', 'Valeur'],
                [
                    ['ID Utilisateur', $user->id],
                    ['ID Militaire', $militaire->id],
                    ['ID Chef de Poste', $chefPoste->id],
                    ['Matricule', strtoupper($matricule)],
                    ['Nom', $nom],
                    ['Prénom', $prenom],
                    ['Grade', $grade],
                    ['Email', $email],
                    ['Mot de passe', $password],
                    ['Téléphone', $telephone ?? 'Non renseigné'],
                    ['Poste d\'affectation', $posteAffectation ?? 'Non renseigné'],
                    ['Poste chef', $posteChef],
                    ['Unité', $unite ?? 'Non renseigné'],
                    ['Date de naissance', $dateNaissance ?? 'Non renseigné'],
                    ['Date affectation chef', $dateAffectationChef],
                    ['Genre', $genre],
                    ['Quart de travail', $quartTravail ?? 'Non renseigné'],
                    ['Statut compte', $statutCompte],
                    ['Statut opérationnel', $statut ?? 'Non renseigné'],
                ]
            );

            return 0;
        } catch (\Exception $e) {
            DB::rollBack();
            $this->error('Erreur lors de la création : ' . $e->getMessage());
            $this->error($e->getTraceAsString());
            return 1;
        }
    }
}

