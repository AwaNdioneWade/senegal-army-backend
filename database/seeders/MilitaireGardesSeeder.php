<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Militaire;
use App\Models\ChefPoste;
use App\Models\Poste;
use App\Models\Garde;
use App\Models\CommentaireGarde;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class MilitaireGardesSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::beginTransaction();
        try {
            // 1. Récupérer ou créer le militaire MIL001
            $militaireUser = User::where('matricule', 'MIL001')->first();
            if (!$militaireUser) {
                $this->command->error('Le militaire MIL001 n\'existe pas. Veuillez d\'abord exécuter MilitaireUserSeeder.');
                return;
            }
            
            $militaire = Militaire::where('user_id', $militaireUser->id)->first();
            if (!$militaire) {
                $this->command->error('L\'enregistrement militaire pour MIL001 n\'existe pas.');
                return;
            }

            // 2. Créer un chef de poste
            $chefPosteUser = User::where('email', 'chef001@armee.sn')->first();
            if (!$chefPosteUser) {
                $chefPosteUser = User::create([
                    'name' => 'Chef Poste',
                    'email' => 'chef001@armee.sn',
                    'matricule' => 'CHF001',
                    'password' => Hash::make('Azerty2025@'),
                    'role' => 'chef_poste',
                    'email_verified_at' => now(),
                ]);

                ChefPoste::create([
                    'user_id' => $chefPosteUser->id,
                    'matricule' => 'CHF001',
                    'nom' => 'Ndiaye',
                    'prenom' => 'Amadou',
                    'genre' => 'H',
                    'dateNaissance' => '1980-05-15',
                    'telephone' => '+221771234567',
                    'poste' => 'Poste Principal',
                    'typePoste' => 'polyvalent',
                    'dateAffectation' => now()->subMonths(6),
                    'quartTravail' => 'Jour',
                    'email' => 'chef001@armee.sn',
                    'statutCompte' => 'actif',
                ]);
            }

            // 3. Créer des postes
            $postes = [];
            
            // Poste 1
            $poste1 = Poste::where('codePoste', 'POST001')->first();
            if (!$poste1) {
                $poste1 = Poste::create([
                    'nom' => 'Poste Principal',
                    'codePoste' => 'POST001',
                    'description' => 'Poste principal de surveillance',
                    'unite' => '1ère Unité',
                    'type' => 'polyvalent',
                    'gradeMinimalRequis' => 'Sergent',
                    'statut' => 'actif',
                    'chefPosteId' => $chefPosteUser->id,
                ]);
            }
            $postes[] = $poste1;

            // Poste 2
            $poste2 = Poste::where('codePoste', 'POST002')->first();
            if (!$poste2) {
                $poste2 = Poste::create([
                    'nom' => 'Poste Secondaire',
                    'codePoste' => 'POST002',
                    'description' => 'Poste secondaire de surveillance',
                    'unite' => '1ère Unité',
                    'type' => 'monovalent',
                    'gradeMinimalRequis' => 'Caporal',
                    'statut' => 'actif',
                    'chefPosteId' => $chefPosteUser->id,
                ]);
            }
            $postes[] = $poste2;

            // Poste 3
            $poste3 = Poste::where('codePoste', 'POST003')->first();
            if (!$poste3) {
                $poste3 = Poste::create([
                    'nom' => 'Poste de Contrôle',
                    'codePoste' => 'POST003',
                    'description' => 'Poste de contrôle d\'accès',
                    'unite' => '2ème Unité',
                    'type' => 'polyvalent',
                    'gradeMinimalRequis' => 'Sergent',
                    'statut' => 'actif',
                    'chefPosteId' => $chefPosteUser->id,
                ]);
            }
            $postes[] = $poste3;

            // 4. Supprimer les anciennes gardes de MIL001 pour repartir à zéro
            Garde::where('militaireId', $militaire->user_id)->delete();

            $today = Carbon::today();
            $chefPosteNom = 'Amadou Ndiaye';

            // 5. Créer la garde du jour (aujourd'hui)
            $gardeAujourdhui = Garde::create([
                'militaireId' => $militaire->user_id,
                'posteId' => $poste1->id,
                'dateGarde' => $today->format('Y-m-d'),
                'heureDebut' => '06:00:00',
                'heureFin' => '18:00:00',
                'fonctionJour' => 'Surveillance',
                'heurePrevue' => '06:00:00',
                'heureArrivee' => '06:05:00',
                'statut' => 'Présent',
                'commentaire' => 'Présent à l\'heure. Service normal.',
            ]);

            // Commentaire sur la garde du jour
            CommentaireGarde::create([
                'gardeId' => $gardeAujourdhui->id,
                'userId' => $chefPosteUser->id,
                'commentaire' => 'Service effectué correctement. Bonne attitude professionnelle.',
            ]);

            // 6. Créer des gardes à venir (futures)
            $gardesAVenir = [];
            
            // Garde demain
            $gardeDemain = Garde::create([
                'militaireId' => $militaire->user_id,
                'posteId' => $poste2->id,
                'dateGarde' => $today->copy()->addDay()->format('Y-m-d'),
                'heureDebut' => '08:00:00',
                'heureFin' => '20:00:00',
                'fonctionJour' => 'Contrôle d\'accès',
                'heurePrevue' => '08:00:00',
                'statut' => 'Prévu',
            ]);
            $gardesAVenir[] = $gardeDemain;

            // Garde dans 3 jours
            $garde3Jours = Garde::create([
                'militaireId' => $militaire->user_id,
                'posteId' => $poste1->id,
                'dateGarde' => $today->copy()->addDays(3)->format('Y-m-d'),
                'heureDebut' => '06:00:00',
                'heureFin' => '18:00:00',
                'fonctionJour' => 'Surveillance',
                'heurePrevue' => '06:00:00',
                'statut' => 'Prévu',
            ]);
            $gardesAVenir[] = $garde3Jours;

            // Garde dans 5 jours
            $garde5Jours = Garde::create([
                'militaireId' => $militaire->user_id,
                'posteId' => $poste3->id,
                'dateGarde' => $today->copy()->addDays(5)->format('Y-m-d'),
                'heureDebut' => '12:00:00',
                'heureFin' => '00:00:00', // Minuit (24h)
                'fonctionJour' => 'Garde de nuit',
                'heurePrevue' => '12:00:00',
                'statut' => 'Prévu',
            ]);
            $gardesAVenir[] = $garde5Jours;

            // Garde dans 7 jours
            $garde7Jours = Garde::create([
                'militaireId' => $militaire->user_id,
                'posteId' => $poste2->id,
                'dateGarde' => $today->copy()->addDays(7)->format('Y-m-d'),
                'heureDebut' => '08:00:00',
                'heureFin' => '16:00:00',
                'fonctionJour' => 'Contrôle',
                'heurePrevue' => '08:00:00',
                'statut' => 'Prévu',
            ]);
            $gardesAVenir[] = $garde7Jours;

            // 7. Créer des gardes dans l'historique (passées)
            
            // Garde il y a 2 jours - Présent
            $garde2Jours = Garde::create([
                'militaireId' => $militaire->user_id,
                'posteId' => $poste1->id,
                'dateGarde' => $today->copy()->subDays(2)->format('Y-m-d'),
                'heureDebut' => '06:00:00',
                'heureFin' => '18:00:00',
                'fonctionJour' => 'Surveillance',
                'heurePrevue' => '06:00:00',
                'heureArrivee' => '06:00:00',
                'statut' => 'Fin de garde validée',
                'commentaire' => 'Garde effectuée sans incident.',
            ]);

            // Garde il y a 5 jours - Présent
            $garde5JoursPasse = Garde::create([
                'militaireId' => $militaire->user_id,
                'posteId' => $poste2->id,
                'dateGarde' => $today->copy()->subDays(5)->format('Y-m-d'),
                'heureDebut' => '08:00:00',
                'heureFin' => '20:00:00',
                'fonctionJour' => 'Contrôle',
                'heurePrevue' => '08:00:00',
                'heureArrivee' => '08:00:00',
                'statut' => 'Fin de garde validée',
                'commentaire' => 'Service exemplaire.',
            ]);

            // Garde il y a 7 jours - En retard
            $garde7JoursPasse = Garde::create([
                'militaireId' => $militaire->user_id,
                'posteId' => $poste3->id,
                'dateGarde' => $today->copy()->subDays(7)->format('Y-m-d'),
                'heureDebut' => '12:00:00',
                'heureFin' => '00:00:00',
                'fonctionJour' => 'Garde de nuit',
                'heurePrevue' => '12:00:00',
                'heureArrivee' => '12:15:00',
                'statut' => 'Fin de garde validée',
                'commentaire' => 'Arrivé avec 15 minutes de retard. Motif: embouteillage.',
            ]);

            // Commentaire sur la garde en retard
            CommentaireGarde::create([
                'gardeId' => $garde7JoursPasse->id,
                'userId' => $chefPosteUser->id,
                'commentaire' => 'Retard justifié mais à éviter à l\'avenir. Prévoir plus de temps pour le trajet.',
            ]);

            // Garde il y a 10 jours - Absent
            $garde10JoursPasse = Garde::create([
                'militaireId' => $militaire->user_id,
                'posteId' => $poste1->id,
                'dateGarde' => $today->copy()->subDays(10)->format('Y-m-d'),
                'heureDebut' => '06:00:00',
                'heureFin' => '18:00:00',
                'fonctionJour' => 'Surveillance',
                'heurePrevue' => '06:00:00',
                'statut' => 'Fin de garde validée',
                'commentaire' => 'Absence justifiée par certificat médical.',
            ]);

            // Garde il y a 14 jours - Présent
            $garde14JoursPasse = Garde::create([
                'militaireId' => $militaire->user_id,
                'posteId' => $poste2->id,
                'dateGarde' => $today->copy()->subDays(14)->format('Y-m-d'),
                'heureDebut' => '08:00:00',
                'heureFin' => '16:00:00',
                'fonctionJour' => 'Contrôle',
                'heurePrevue' => '08:00:00',
                'heureArrivee' => '07:55:00',
                'statut' => 'Fin de garde validée',
                'commentaire' => 'Arrivé en avance. Excellent comportement.',
            ]);

            // Garde il y a 20 jours - Présent
            $garde20JoursPasse = Garde::create([
                'militaireId' => $militaire->user_id,
                'posteId' => $poste3->id,
                'dateGarde' => $today->copy()->subDays(20)->format('Y-m-d'),
                'heureDebut' => '12:00:00',
                'heureFin' => '00:00:00',
                'fonctionJour' => 'Garde de nuit',
                'heurePrevue' => '12:00:00',
                'heureArrivee' => '12:00:00',
                'statut' => 'Fin de garde validée',
                'commentaire' => 'Garde de nuit effectuée correctement.',
            ]);

            DB::commit();

            $this->command->info('✅ Données créées avec succès pour MIL001 !');
            $this->command->info('📊 Résumé :');
            $this->command->info('   - 1 garde du jour (aujourd\'hui)');
            $this->command->info('   - 4 gardes à venir');
            $this->command->info('   - 6 gardes dans l\'historique');
            $this->command->info('   - 3 postes créés');
            $this->command->info('   - 1 chef de poste créé');
            $this->command->info('   - 2 commentaires ajoutés');
        } catch (\Exception $e) {
            DB::rollBack();
            $this->command->error('❌ Erreur lors de la création des données: ' . $e->getMessage());
            $this->command->error('Trace: ' . $e->getTraceAsString());
            throw $e;
        }
    }
}





