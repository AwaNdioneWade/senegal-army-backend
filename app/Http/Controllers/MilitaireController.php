<?php

namespace App\Http\Controllers;

use App\Models\Militaire as MilitaireModel;
use App\Models\User;
use App\Models\ChefPoste;
use App\Models\Poste;
use App\Models\Garde;
use App\Models\Notification;
use App\Mail\NotificationEmail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class MilitaireController extends Controller
{
    /**
     * Récupère la liste de tous les militaires avec pagination
     */
    public function index(Request $request): JsonResponse
    {
        // Paramètres de pagination - par défaut 100 pour récupérer tous les militaires
        $perPage = (int) $request->get('per_page', 100); // Par défaut 100 par page
        
        // Paramètre pour inclure les users sans enregistrement militaire (par défaut: false)
        $includeUsers = filter_var($request->get('include_users', false), FILTER_VALIDATE_BOOLEAN);
        
        $militairesData = collect([]);
        $total = 0;
        $page = 1;
        $lastPage = 1;

        // Essayer de récupérer depuis la table militaires si elle existe
        try {
            // D'abord, compter le total sans relations pour éviter les problèmes
            $totalMilitaires = MilitaireModel::count();
            
            // Vérifier directement dans la base de données pour un exemple
            if ($totalMilitaires > 0) {
                $sampleMilitaire = MilitaireModel::first();
                \Log::info('Exemple de militaire depuis la base de données (raw)', [
                    'militaire_id' => $sampleMilitaire->id,
                    'user_id' => $sampleMilitaire->user_id,
                    'matricule' => $sampleMilitaire->getRawOriginal('matricule'),
                    'grade' => $sampleMilitaire->getRawOriginal('grade'),
                    'posteAffectation' => $sampleMilitaire->getRawOriginal('posteAffectation'),
                    'telephone' => $sampleMilitaire->getRawOriginal('telephone'),
                    'unite' => $sampleMilitaire->getRawOriginal('unite'),
                    'dateNaissance' => $sampleMilitaire->getRawOriginal('dateNaissance'),
                    'statut' => $sampleMilitaire->getRawOriginal('statut'),
                    'notes' => $sampleMilitaire->getRawOriginal('notes'),
                    'chefPosteId' => $sampleMilitaire->getRawOriginal('chefPosteId'),
                    'statutCompte' => $sampleMilitaire->getRawOriginal('statutCompte'),
                    'photo' => $sampleMilitaire->getRawOriginal('photo') ? 'présente' : 'null',
                ]);
            }
            
            // Log pour déboguer - compter avant la pagination
            \Log::info('Début récupération militaires', [
                'total_en_base' => $totalMilitaires,
                'per_page' => $perPage,
            ]);

            // Récupérer TOUS les militaires avec leurs relations (sans pagination d'abord)
            // On va fusionner avec les utilisateurs puis appliquer la pagination manuellement
            $allMilitaires = MilitaireModel::with(['user', 'chefPoste'])
                ->orderBy('id', 'desc') // Plus récent au plus ancien (par ID pour garantir l'ordre)
                ->get();

            // Log pour déboguer - vérifier les valeurs réelles dans la base de données
            \Log::info('Militaires récupérés (tous)', [
                'count' => $allMilitaires->count(),
                'ids' => $allMilitaires->pluck('id')->toArray(),
                'user_ids' => $allMilitaires->pluck('user_id')->toArray(),
                'matricules' => $allMilitaires->pluck('matricule')->toArray(),
            ]);
            
            // Log détaillé pour le premier militaire pour voir les valeurs réelles
            if ($allMilitaires->count() > 0) {
                $firstMilitaire = $allMilitaires->first();
                \Log::info('Premier militaire - valeurs réelles dans la base', [
                    'militaire_id' => $firstMilitaire->id,
                    'user_id' => $firstMilitaire->user_id,
                    'matricule' => $firstMilitaire->matricule,
                    'grade' => $firstMilitaire->grade,
                    'posteAffectation' => $firstMilitaire->posteAffectation,
                    'telephone' => $firstMilitaire->telephone,
                    'unite' => $firstMilitaire->unite,
                    'dateNaissance' => $firstMilitaire->dateNaissance,
                    'statut' => $firstMilitaire->statut,
                    'notes' => $firstMilitaire->notes,
                    'chefPosteId' => $firstMilitaire->chefPosteId,
                    'statutCompte' => $firstMilitaire->statutCompte,
                    'photo' => $firstMilitaire->photo ? 'présente (' . strlen($firstMilitaire->photo) . ' caractères)' : 'null',
                ]);
            }

            // Transformer les données pour correspondre au format attendu par le frontend
            $militairesData = $allMilitaires->map(function ($militaire) {
                // Récupérer l'email depuis la relation user si elle existe
                $email = null;
                if ($militaire->relationLoaded('user') && $militaire->user) {
                    $email = $militaire->user->email;
                } elseif ($militaire->user_id) {
                    // Si la relation n'est pas chargée, essayer de la charger
                    try {
                        $user = \App\Models\User::find($militaire->user_id);
                        $email = $user ? $user->email : null;
                        // Vérifier que l'utilisateur a bien le rôle militaire
                        if ($user && $user->role !== 'militaire' && $user->role !== 'chef_poste') {
                            \Log::warning('Utilisateur avec rôle incorrect pour militaire', [
                                'militaire_id' => $militaire->id,
                                'user_id' => $militaire->user_id,
                                'role' => $user->role,
                            ]);
                        }
                    } catch (\Exception $e) {
                        \Log::warning('Impossible de charger l\'utilisateur pour le militaire', [
                            'militaire_id' => $militaire->id,
                            'user_id' => $militaire->user_id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
                
                // Log pour déboguer les valeurs réelles de chaque militaire
                \Log::info('Données du militaire récupérées depuis la table', [
                    'militaire_id' => $militaire->id,
                    'user_id' => $militaire->user_id,
                    'matricule' => $militaire->matricule,
                    'grade' => $militaire->grade,
                    'posteAffectation' => $militaire->posteAffectation,
                    'telephone' => $militaire->telephone,
                    'unite' => $militaire->unite,
                    'dateNaissance' => $militaire->dateNaissance,
                    'statut' => $militaire->statut,
                    'notes' => $militaire->notes,
                    'chefPosteId' => $militaire->chefPosteId,
                    'statutCompte' => $militaire->statutCompte,
                    'photo' => $militaire->photo ? (strlen($militaire->photo) > 50 ? substr($militaire->photo, 0, 50) . '...' : $militaire->photo) : null,
                ]);
                
                return [
                    'id' => $militaire->user_id ?? $militaire->id,
                    'matricule' => $militaire->matricule ?? null,
                    'nom' => $militaire->nom ?? null,
                    'prenom' => $militaire->prenom ?? null,
                    'grade' => $militaire->grade ?? null,
                    'photo' => $militaire->photo ?? null,
                    'unite' => $militaire->unite ?? null,
                    'dateNaissance' => $militaire->dateNaissance ? $militaire->dateNaissance->format('Y-m-d') : null,
                    'email' => $email,
                    'telephone' => $militaire->telephone ?? null,
                    'posteAffectation' => $militaire->posteAffectation ?? null,
                    'chefPosteId' => $militaire->chefPosteId ?? null,
                    'actif' => ($militaire->statutCompte ?? 'actif') === 'actif',
                    'statutCompte' => $militaire->statutCompte ?? 'actif',
                    'statut' => $militaire->statut ?? null,
                    'notes' => $militaire->notes ?? null,
                ];
            });
        } catch (\Exception $e) {
            // Si la table n'existe pas encore, on continue avec le fallback
            \Log::error('Erreur lors de la récupération des militaires', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            $militairesData = collect([]);
        }

        // Ne plus récupérer les utilisateurs depuis la table users
        // Retourner uniquement les militaires qui ont un enregistrement dans la table militaires
        // Si vous voulez inclure les users sans enregistrement militaire, utilisez le paramètre ?include_users=true
        $includeUsers = $request->get('include_users', false);
        
        if ($includeUsers) {
        try {
            // Récupérer TOUS les user_id de la table militaires (pas seulement ceux de la page)
            $allUserIdsFromMilitaires = MilitaireModel::whereNotNull('user_id')
                ->pluck('user_id')
                ->toArray();
            
            \Log::info('User IDs depuis militaires', [
                'count' => count($allUserIdsFromMilitaires),
                'ids' => $allUserIdsFromMilitaires,
            ]);
            
            // Récupérer les utilisateurs militaires qui ne sont pas déjà dans la table militaires
            // Inclure aussi les chefs de poste qui sont aussi des militaires
            $usersWithoutMilitaire = User::whereIn('role', ['militaire', 'chef_poste'])
                ->whereNotIn('id', $allUserIdsFromMilitaires ?: [0]) // Utiliser [0] si vide pour éviter une erreur SQL
                ->orderBy('id', 'desc') // Trier par ID pour garantir l'ordre
                ->get();

            \Log::info('Utilisateurs sans enregistrement militaire', [
                'count' => $usersWithoutMilitaire->count(),
                'ids' => $usersWithoutMilitaire->pluck('id')->toArray(),
            ]);

            // Transformer ces utilisateurs en format militaire
            $usersData = $usersWithoutMilitaire->map(function ($user) {
                // Extraire le matricule de l'email (format: matricule@armee.sn)
                $emailParts = explode('@', $user->email);
                $matricule = strtoupper($emailParts[0] ?? '');
                
                // Extraire le nom et prénom du champ name
                $nameParts = explode(' ', $user->name, 2);
                $nom = $nameParts[0] ?? '';
                $prenom = $nameParts[1] ?? '';

                return [
                    'id' => $user->id,
                    'matricule' => $matricule,
                    'nom' => $nom,
                    'prenom' => $prenom,
                    'grade' => null,
                    'photo' => null,
                    'unite' => null,
                    'dateNaissance' => null,
                    'email' => $user->email,
                    'telephone' => null,
                    'posteAffectation' => null,
                    'chefPosteId' => null,
                    'actif' => true,
                    'statutCompte' => 'actif',
                    'statut' => null,
                    'notes' => null,
                ];
            });

            // Fusionner les deux listes en évitant les doublons
            // Prioriser les données de la table militaires sur celles des utilisateurs
            $militairesArray = $militairesData instanceof \Illuminate\Support\Collection 
                ? $militairesData->toArray() 
                : (is_array($militairesData) ? $militairesData : []);
            
            $usersArray = $usersData instanceof \Illuminate\Support\Collection 
                ? $usersData->toArray() 
                : (is_array($usersData) ? $usersData : []);
            
            // Créer un tableau indexé par ID pour éviter les doublons
            $militairesById = [];
            foreach ($militairesArray as $militaire) {
                $militairesById[$militaire['id']] = $militaire;
            }
            
            // Ajouter les utilisateurs seulement s'ils n'existent pas déjà dans militairesById
            foreach ($usersArray as $user) {
                if (!isset($militairesById[$user['id']])) {
                    $militairesById[$user['id']] = $user;
                }
            }
            
            // Convertir en collection et trier
            $allMilitairesData = collect($militairesById)
                ->sortByDesc(function ($item) {
                    // Trier par ID décroissant (plus récent en premier)
                    // Utiliser l'ID numérique pour un tri correct
                    return (int)($item['id'] ?? 0);
                })
                ->values();
            
            \Log::info('Fusion des données', [
                'total_militaires_table' => count($militairesArray),
                'total_users_sans_militaire' => count($usersArray),
                'total_apres_fusion' => $allMilitairesData->count(),
            ]);

            // Mettre à jour le total
            $total = $allMilitairesData->count();
            $page = (int) $request->get('page', 1);
            $lastPage = (int) ceil($total / $perPage);
            
            // Appliquer la pagination manuellement sur la collection fusionnée
            $militairesData = $allMilitairesData->slice(($page - 1) * $perPage, $perPage)->values();
            
            \Log::info('Militaires fusionnés avec utilisateurs', [
                'total_fusionne' => $total,
                'total_militaires_table' => $militairesData->count(),
                'total_users_sans_militaire' => $usersWithoutMilitaire->count(),
                'page' => $page,
                'per_page' => $perPage,
            ]);
        } catch (\Exception $e) {
            \Log::error('Erreur lors de la fusion des utilisateurs militaires', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            }
        }

        // Si aucune fusion n'a été effectuée, appliquer la pagination manuellement sur $militairesData
        if (!isset($allMilitairesData)) {
            $total = $militairesData->count();
            $page = (int) $request->get('page', 1);
            $lastPage = (int) ceil($total / $perPage);
            
            // Appliquer la pagination manuellement
            $militairesData = $militairesData->slice(($page - 1) * $perPage, $perPage)->values();
        } else {
            // S'assurer que les variables sont définies même si allMilitairesData existe
            if (!isset($total)) {
                $total = $militairesData->count();
            }
            if (!isset($page)) {
                $page = (int) $request->get('page', 1);
            }
            if (!isset($lastPage)) {
                $lastPage = (int) ceil($total / $perPage);
            }
        }

        // Si la table militaires est vide, retourner une liste vide
        // Ne plus faire de fallback sur les users (sauf si include_users=true)
        if ($militairesData->isEmpty() && !$includeUsers) {
            $total = 0;
            $page = (int) $request->get('page', 1);
            $lastPage = 1;
        }

        return response()->json([
            'data' => $militairesData,
            'message' => 'Liste des militaires récupérée avec succès',
            'pagination' => [
                'current_page' => (int) $page,
                'per_page' => (int) $perPage,
                'total' => (int) $total,
                'last_page' => (int) $lastPage,
            ],
        ], 200);
    }

    /**
     * Crée un nouveau militaire
     */
    public function store(Request $request): JsonResponse
    {
        // Utiliser les mêmes règles de validation que pour la mise à jour
        $request->validate([
            'nom' => ['required', 'string', 'max:255'],
            'prenom' => ['required', 'string', 'max:255'],
            'grade' => ['nullable', 'string', 'max:255'],
            'posteAffectation' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'telephone' => ['nullable', 'string', 'max:20'],
            'statutCompte' => ['nullable', 'string', 'in:actif,inactif'],
            'statut' => ['nullable', 'string', 'max:255'],
            'unite' => ['nullable', 'string', 'max:255'],
            'dateNaissance' => ['nullable', 'date'],
            'photo' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
            'chefPosteId' => ['nullable', 'integer'],
            'estChefPoste' => ['nullable', 'boolean'],
            'posteChef' => ['nullable', 'string', 'max:255'],
            'dateAffectationChef' => ['nullable', 'date'],
            'gardes' => ['nullable', 'array'],
            'gardes.*.posteId' => ['required_with:gardes', 'integer', 'exists:postes,id'],
            'gardes.*.dateGarde' => ['required_with:gardes', 'date'],
            'gardes.*.heureDebut' => ['required_with:gardes', 'date_format:H:i'],
            'gardes.*.heureFin' => ['required_with:gardes', 'date_format:H:i'],
            'gardes.*.fonctionJour' => ['nullable', 'string', 'max:255'],
            'gardes.*.heurePrevue' => ['nullable', 'date_format:H:i'],
            'gardes.*.statut' => ['nullable', 'string', 'in:Prévu,Présent,En retard,Absent,Remplacé'],
            'gardes.*.commentaire' => ['nullable', 'string'],
        ]);

        try {
            // Générer le matricule automatiquement si non fourni
            $matricule = $request->input('matricule');
            if (!$matricule) {
                $nomInitiales = strtoupper(substr($request->nom, 0, 2));
                $prenomInitiales = strtoupper(substr($request->prenom, 0, 2));
                $matricule = $nomInitiales . $prenomInitiales . '001';
                
                // Vérifier l'unicité et incrémenter si nécessaire
                $counter = 1;
                while (User::where('email', strtolower($matricule) . '@armee.sn')->exists()) {
                    $counter++;
                    $matricule = $nomInitiales . $prenomInitiales . str_pad($counter, 3, '0', STR_PAD_LEFT);
                }
            }

            // Créer l'utilisateur
            $user = User::create([
                'name' => trim($request->nom . ' ' . $request->prenom),
                'email' => strtolower($request->email),
                'password' => \Hash::make('Azerty2025@'), // Mot de passe par défaut
                'role' => 'militaire',
                'matricule' => strtoupper($matricule),
            ]);

            // Créer le militaire
            $militaire = MilitaireModel::create([
                'user_id' => $user->id,
                'matricule' => strtoupper($matricule),
                'nom' => $request->nom,
                'prenom' => $request->prenom,
                'grade' => $request->input('grade'),
                'posteAffectation' => $request->input('posteAffectation'),
                'telephone' => $request->input('telephone'),
                'statutCompte' => $request->input('statutCompte', 'actif'),
                'statut' => $request->input('statut'),
                'unite' => $request->input('unite'),
                'dateNaissance' => $request->input('dateNaissance'),
                'photo' => $request->input('photo'),
                'notes' => $request->input('notes'),
                'chefPosteId' => $request->input('chefPosteId'),
            ]);

            // Gérer la création du chef de poste si nécessaire
            $posteChefResponse = [
                'id' => null,
                'estChefPoste' => false,
                'poste' => '',
                'posteId' => null,
                'dateAffectation' => '',
            ];

            if ($request->input('estChefPoste')) {
                $posteChef = $request->input('posteChef');
                if ($posteChef) {
                    $chefPoste = ChefPoste::create([
                        'user_id' => $user->id,
                        'matricule' => strtoupper($matricule),
                        'nom' => $request->nom,
                        'prenom' => $request->prenom,
                        'poste' => $posteChef,
                        'dateAffectation' => $request->input('dateAffectationChef', now()->format('Y-m-d')),
                        'statutCompte' => $request->input('statutCompte', 'actif'),
                    ]);

                    $posteId = null;
                    $poste = Poste::where('nom', $posteChef)->first();
                    if ($poste) {
                        $posteId = $poste->id;
                    }

                    $posteChefResponse = [
                        'id' => $user->id,
                        'estChefPoste' => true,
                        'nom' => $request->nom,
                        'prenom' => $request->prenom,
                        'poste' => $posteChef,
                        'posteId' => $posteId,
                        'dateAffectation' => $request->input('dateAffectationChef', now()->format('Y-m-d')),
                    ];
                }
            }

            // Créer les gardes si fournies
            $gardesResponse = [];
            if ($request->has('gardes') && is_array($request->gardes)) {
                foreach ($request->gardes as $gardeData) {
                    $garde = Garde::create([
                        'militaireId' => $user->id,
                        'posteId' => $gardeData['posteId'],
                        'dateGarde' => $gardeData['dateGarde'],
                        'heureDebut' => strlen($gardeData['heureDebut']) === 5 ? $gardeData['heureDebut'] . ':00' : $gardeData['heureDebut'],
                        'heureFin' => strlen($gardeData['heureFin']) === 5 ? $gardeData['heureFin'] . ':00' : $gardeData['heureFin'],
                        'fonctionJour' => $gardeData['fonctionJour'] ?? null,
                        'heurePrevue' => isset($gardeData['heurePrevue']) ? (strlen($gardeData['heurePrevue']) === 5 ? $gardeData['heurePrevue'] . ':00' : $gardeData['heurePrevue']) : null,
                        'statut' => $gardeData['statut'] ?? 'Prévu',
                        'commentaire' => $gardeData['commentaire'] ?? null,
                    ]);

                    $garde->load('poste');
                    $gardesResponse[] = [
                        'id' => $garde->id,
                        'militaireId' => $garde->militaireId,
                        'posteId' => $garde->posteId,
                        'poste' => $garde->poste ? [
                            'id' => $garde->poste->id,
                            'nom' => $garde->poste->nom,
                            'codePoste' => $garde->poste->codePoste ?? null,
                        ] : null,
                        'dateGarde' => $garde->dateGarde ? (is_string($garde->dateGarde) ? $garde->dateGarde : $garde->dateGarde->format('Y-m-d')) : null,
                        'heureDebut' => $garde->heureDebut ? (is_string($garde->heureDebut) ? substr($garde->heureDebut, 0, 5) : \Carbon\Carbon::parse($garde->heureDebut)->format('H:i')) : null,
                        'heureFin' => $garde->heureFin ? (is_string($garde->heureFin) ? substr($garde->heureFin, 0, 5) : \Carbon\Carbon::parse($garde->heureFin)->format('H:i')) : null,
                        'fonctionJour' => $garde->fonctionJour,
                        'heurePrevue' => $garde->heurePrevue ? (is_string($garde->heurePrevue) ? substr($garde->heurePrevue, 0, 5) : \Carbon\Carbon::parse($garde->heurePrevue)->format('H:i')) : null,
                        'statut' => $garde->statut,
                        'commentaire' => $garde->commentaire,
                    ];

                    // Créer une notification pour chaque garde
                    try {
                        $posteNom = $garde->poste ? $garde->poste->nom : 'Poste non défini';
                        $dateGardeFormatted = \Carbon\Carbon::parse($gardeData['dateGarde'])->format('d/m/Y');
                        $heureDebutFormatted = strlen($gardeData['heureDebut']) === 5 ? $gardeData['heureDebut'] : substr($gardeData['heureDebut'], 0, 5);
                        $heureFinFormatted = strlen($gardeData['heureFin']) === 5 ? $gardeData['heureFin'] : substr($gardeData['heureFin'], 0, 5);
                        
                        $notification = Notification::create([
                            'militaireId' => $user->id,
                            'gardeId' => $garde->id,
                            'type' => 'Rappel',
                            'title' => 'Nouvelle garde affectée',
                            'message' => "Vous avez été affecté(e) à une garde au poste {$posteNom} le {$dateGardeFormatted} de {$heureDebutFormatted} à {$heureFinFormatted}.",
                            'seen' => false,
                        ]);
                        
                        // Envoyer l'email de notification
                        $this->sendNotificationEmail($notification);
                    } catch (\Exception $e) {
                        \Log::error('Erreur lors de la création de la notification pour la garde', [
                            'garde_id' => $garde->id,
                            'militaire_id' => $user->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            }

            // Créer une notification de bienvenue pour le nouveau militaire
            try {
                $notificationBienvenue = Notification::create([
                    'militaireId' => $user->id,
                    'gardeId' => null,
                    'type' => 'Info',
                    'title' => 'Bienvenue dans le système de gardes',
                    'message' => "Votre compte a été créé avec succès. Votre matricule est : {$matricule}. Votre mot de passe par défaut est : Azerty2025@. Veuillez le changer lors de votre première connexion." . (count($gardesResponse) > 0 ? " Vous avez " . count($gardesResponse) . " garde(s) affectée(s)." : ''),
                    'seen' => false,
                ]);
                
                // Envoyer l'email de notification
                $this->sendNotificationEmail($notificationBienvenue);
            } catch (\Exception $e) {
                \Log::error('Erreur lors de la création de la notification de bienvenue', [
                    'militaire_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);
            }

            return response()->json([
                'message' => 'Militaire créé avec succès. Les identifiants ont été envoyés par email.',
                'data' => [
                    'id' => $user->id,
                    'matricule' => $matricule,
                    'nom' => $militaire->nom,
                    'prenom' => $militaire->prenom,
                    'email' => $user->email,
                ],
                'user' => [
                    'id' => $user->id,
                    'matricule' => $matricule,
                    'email' => $user->email,
                ],
                'posteChef' => $posteChefResponse,
                'gardes' => $gardesResponse,
            ], 201);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Erreur de validation',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            \Log::error('Erreur lors de la création du militaire', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'message' => 'Erreur lors de la création du militaire',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Récupère un militaire par son ID
     */
    public function show(int $id): JsonResponse
    {
        $militaire = null;

        // Chercher d'abord dans la table militaires si elle existe
        try {
            // Vérifier d'abord si un enregistrement existe avec ce user_id
            $existsByUserId = MilitaireModel::where('user_id', $id)->exists();
            $existsById = MilitaireModel::where('id', $id)->exists();
            
            \Log::info('Recherche militaire', [
                'recherche_id' => $id,
                'existe_par_user_id' => $existsByUserId,
                'existe_par_id' => $existsById,
            ]);
            
            // Chercher d'abord par user_id (le plus courant)
            $militaire = MilitaireModel::with(['user', 'chefPoste'])
                ->where('user_id', $id)
                ->first();
            
            // Si pas trouvé par user_id, chercher par id
            if (!$militaire) {
                $militaire = MilitaireModel::with(['user', 'chefPoste'])
                    ->where('id', $id)
                    ->first();
            }
            
            // Log pour déboguer
            if ($militaire) {
                \Log::info('Militaire trouvé dans la table militaires', [
                    'militaire_id' => $militaire->id,
                    'user_id' => $militaire->user_id,
                    'matricule' => $militaire->matricule,
                    'nom' => $militaire->nom,
                    'prenom' => $militaire->prenom,
                    'grade' => $militaire->grade,
                    'posteAffectation' => $militaire->posteAffectation,
                    'telephone' => $militaire->telephone,
                ]);
            } else {
                // Vérifier tous les enregistrements pour déboguer
                $allMilitaires = MilitaireModel::select('id', 'user_id', 'matricule')->get();
                \Log::warning('Militaire non trouvé dans la table militaires', [
                    'recherche_id' => $id,
                    'total_militaires' => $allMilitaires->count(),
                    'militaires' => $allMilitaires->map(function($m) {
                        return ['id' => $m->id, 'user_id' => $m->user_id, 'matricule' => $m->matricule];
                    })->toArray(),
                ]);
            }
        } catch (\Exception $e) {
            // Si la table n'existe pas encore, on continue avec le fallback
            \Log::error('Erreur lors de la recherche du militaire', [
                'id' => $id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
        }

        // Si pas trouvé, chercher dans users
        if (!$militaire) {
            $user = User::where('role', 'militaire')
                ->where('id', $id)
                ->first();

            if (!$user) {
                return response()->json([
                    'message' => 'Militaire non trouvé',
                ], 404);
            }

            // Extraire le matricule de l'email
            $emailParts = explode('@', $user->email);
            $matricule = strtoupper($emailParts[0] ?? '');
            
            // Extraire le nom et prénom
            $nameParts = explode(' ', $user->name, 2);
            $nom = $nameParts[0] ?? '';
            $prenom = $nameParts[1] ?? '';

            // Fallback : retourner tous les champs même s'ils sont null
            // Essayer de récupérer les données depuis la table militaires si elles existent
            $militaireFromTable = null;
            try {
                $militaireFromTable = MilitaireModel::where('user_id', $id)->first();
                \Log::info('Fallback: recherche dans table militaires', [
                    'user_id' => $id,
                    'trouve' => $militaireFromTable ? 'oui' : 'non',
                ]);
            } catch (\Exception $e) {
                \Log::error('Erreur lors de la recherche dans le fallback', [
                    'user_id' => $id,
                    'error' => $e->getMessage(),
                ]);
            }
            
            // Construire la réponse en vérifiant que $militaireFromTable n'est pas null
            $militaireData = [
                'id' => $user->id,
                'matricule' => ($militaireFromTable && $militaireFromTable->matricule) ? $militaireFromTable->matricule : $matricule,
                'nom' => ($militaireFromTable && $militaireFromTable->nom) ? $militaireFromTable->nom : $nom,
                'prenom' => ($militaireFromTable && $militaireFromTable->prenom) ? $militaireFromTable->prenom : $prenom,
                'grade' => ($militaireFromTable) ? $militaireFromTable->grade : null,
                'photo' => ($militaireFromTable) ? $militaireFromTable->photo : null,
                'unite' => ($militaireFromTable) ? $militaireFromTable->unite : null,
                'dateNaissance' => ($militaireFromTable && $militaireFromTable->dateNaissance) ? $militaireFromTable->dateNaissance->format('Y-m-d') : null,
                'email' => $user->email,
                'telephone' => ($militaireFromTable) ? $militaireFromTable->telephone : null,
                'posteAffectation' => ($militaireFromTable) ? $militaireFromTable->posteAffectation : null,
                'chefPosteId' => ($militaireFromTable) ? $militaireFromTable->chefPosteId : null,
                'actif' => ($militaireFromTable && $militaireFromTable->statutCompte) ? ($militaireFromTable->statutCompte === 'actif') : true,
                'statutCompte' => ($militaireFromTable && $militaireFromTable->statutCompte) ? $militaireFromTable->statutCompte : 'actif',
                'statut' => ($militaireFromTable) ? $militaireFromTable->statut : null,
                'notes' => ($militaireFromTable) ? $militaireFromTable->notes : null,
            ];

            // Construire la réponse pour posteChef (fallback)
            $chefPoste = null;
            try {
                $chefPoste = ChefPoste::where('user_id', $user->id)->first();
            } catch (\Exception $e) {
                \Log::error('Erreur lors de la recherche du chef de poste (fallback)', [
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);
            }
            
            // Construire l'objet posteChef
            $posteChefResponse = [
                'id' => null,
                'estChefPoste' => false,
                'poste' => '',
                'posteId' => null,
                'dateAffectation' => '',
            ];
            
            if ($chefPoste) {
                // Récupérer l'ID du poste à partir de son nom
                $posteId = null;
                if ($chefPoste->poste) {
                    try {
                        $poste = Poste::where('nom', $chefPoste->poste)->first();
                        if ($poste) {
                            $posteId = $poste->id;
                        }
                    } catch (\Exception $e) {
                        \Log::error('Erreur lors de la recherche du poste (fallback)', [
                            'poste_nom' => $chefPoste->poste,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
                
                $posteChefResponse = [
                    'id' => $user->id,
                    'estChefPoste' => true,
                    'poste' => $chefPoste->poste ?? '',
                    'posteId' => $posteId,
                    'dateAffectation' => $chefPoste->dateAffectation 
                        ? (is_string($chefPoste->dateAffectation) 
                            ? $chefPoste->dateAffectation 
                            : $chefPoste->dateAffectation->format('Y-m-d')) 
                        : '',
                ];
            }

            // Charger les gardes du militaire (fallback)
            $gardesResponse = [];
            try {
                $gardes = Garde::with('poste')
                    ->where('militaireId', $user->id)
                    ->orderBy('dateGarde', 'desc')
                    ->orderBy('heureDebut', 'asc')
                    ->get();
                
                foreach ($gardes as $garde) {
                    $gardesResponse[] = [
                        'id' => $garde->id,
                        'militaireId' => $garde->militaireId,
                        'posteId' => $garde->posteId,
                        'poste' => $garde->poste ? [
                            'id' => $garde->poste->id,
                            'nom' => $garde->poste->nom,
                            'codePoste' => $garde->poste->codePoste ?? null,
                        ] : null,
                        'dateGarde' => $garde->dateGarde ? (is_string($garde->dateGarde) ? $garde->dateGarde : $garde->dateGarde->format('Y-m-d')) : null,
                        'heureDebut' => $garde->heureDebut ? (is_string($garde->heureDebut) ? substr($garde->heureDebut, 0, 5) : \Carbon\Carbon::parse($garde->heureDebut)->format('H:i')) : null,
                        'heureFin' => $garde->heureFin ? (is_string($garde->heureFin) ? substr($garde->heureFin, 0, 5) : \Carbon\Carbon::parse($garde->heureFin)->format('H:i')) : null,
                        'fonctionJour' => $garde->fonctionJour,
                        'heurePrevue' => $garde->heurePrevue ? (is_string($garde->heurePrevue) ? substr($garde->heurePrevue, 0, 5) : \Carbon\Carbon::parse($garde->heurePrevue)->format('H:i')) : null,
                        'statut' => $garde->statut,
                        'commentaire' => $garde->commentaire,
                    ];
                }
            } catch (\Exception $e) {
                \Log::error('Erreur lors du chargement des gardes (fallback)', [
                    'militaireId' => $user->id,
                    'error' => $e->getMessage(),
                ]);
            }

            return response()->json([
                'data' => $militaireData,
                'posteChef' => $posteChefResponse,
                'gardes' => $gardesResponse,
                'message' => 'Militaire récupéré avec succès',
            ], 200);
        }

        // Recharger les relations pour s'assurer que toutes les données sont à jour
        $militaire->refresh();
        $militaire->load(['user', 'chefPoste']);
        
        // Log pour déboguer les données récupérées
        \Log::info('Données du militaire récupérées', [
            'militaire_id' => $militaire->id,
            'user_id' => $militaire->user_id,
            'matricule' => $militaire->matricule,
            'grade' => $militaire->grade,
            'posteAffectation' => $militaire->posteAffectation,
            'telephone' => $militaire->telephone,
            'unite' => $militaire->unite,
            'dateNaissance' => $militaire->dateNaissance,
            'statut' => $militaire->statut,
            'notes' => $militaire->notes,
            'chefPosteId' => $militaire->chefPosteId,
            'statutCompte' => $militaire->statutCompte,
        ]);
        
        // Construire la réponse avec TOUS les champs, même s'ils sont null
        $militaireData = [
            'id' => $militaire->user_id ?? $militaire->id,
            'matricule' => $militaire->matricule ?? null,
            'nom' => $militaire->nom ?? null,
            'prenom' => $militaire->prenom ?? null,
            'grade' => $militaire->grade ?? null,
            'photo' => $militaire->photo ?? null,
            'unite' => $militaire->unite ?? null,
            'dateNaissance' => $militaire->dateNaissance ? $militaire->dateNaissance->format('Y-m-d') : null,
            'email' => $militaire->user->email ?? null,
            'telephone' => $militaire->telephone ?? null,
            'posteAffectation' => $militaire->posteAffectation ?? null,
            'chefPosteId' => $militaire->chefPosteId ?? null,
            'actif' => ($militaire->statutCompte ?? 'actif') === 'actif',
            'statutCompte' => $militaire->statutCompte ?? 'actif',
            'statut' => $militaire->statut ?? null,
            'notes' => $militaire->notes ?? null,
        ];

        // Construire la réponse pour posteChef
        // Vérifier si ce militaire est un chef de poste
        $chefPoste = null;
        $userId = $militaire->user_id ?? $militaire->id;
        
        try {
            $chefPoste = ChefPoste::where('user_id', $userId)->first();
        } catch (\Exception $e) {
            \Log::error('Erreur lors de la recherche du chef de poste', [
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);
        }
        
        // Construire l'objet posteChef
        $posteChefResponse = [
            'id' => null,
            'estChefPoste' => false,
            'poste' => '',
            'posteId' => null,
            'dateAffectation' => '',
        ];
        
        if ($chefPoste) {
            // Récupérer l'ID du poste à partir de son nom
            $posteId = null;
            if ($chefPoste->poste) {
                try {
                    $poste = Poste::where('nom', $chefPoste->poste)->first();
                    if ($poste) {
                        $posteId = $poste->id;
                    }
                } catch (\Exception $e) {
                    \Log::error('Erreur lors de la recherche du poste', [
                        'poste_nom' => $chefPoste->poste,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
            
            $posteChefResponse = [
                'id' => $userId,
                'estChefPoste' => true,
                'nom' => $chefPoste->nom ?? '',
                'prenom' => $chefPoste->prenom ?? '',
                'poste' => $chefPoste->poste ?? '',
                'posteId' => $posteId,
                'dateAffectation' => $chefPoste->dateAffectation 
                    ? (is_string($chefPoste->dateAffectation) 
                        ? $chefPoste->dateAffectation 
                        : $chefPoste->dateAffectation->format('Y-m-d')) 
                    : '',
            ];
        } elseif ($militaire->chefPosteId) {
            // Si le militaire a un chefPosteId assigné (chef de poste qui le supervise), récupérer ses informations
            try {
                $chefPosteSuperviseur = ChefPoste::where('user_id', $militaire->chefPosteId)->first();
                if ($chefPosteSuperviseur) {
                    // Récupérer l'ID du poste à partir de son nom
                    $posteId = null;
                    if ($chefPosteSuperviseur->poste) {
                        try {
                            $poste = Poste::where('nom', $chefPosteSuperviseur->poste)->first();
                            if ($poste) {
                                $posteId = $poste->id;
                            }
                        } catch (\Exception $e) {
                            \Log::error('Erreur lors de la recherche du poste du chef superviseur', [
                                'poste_nom' => $chefPosteSuperviseur->poste,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }
                    
                    $posteChefResponse = [
                        'id' => $militaire->chefPosteId,
                        'estChefPoste' => false, // Ce militaire n'est pas chef de poste, mais a un chef de poste assigné
                        'nom' => $chefPosteSuperviseur->nom ?? '',
                        'prenom' => $chefPosteSuperviseur->prenom ?? '',
                        'poste' => $chefPosteSuperviseur->poste ?? '',
                        'posteId' => $posteId,
                        'dateAffectation' => $chefPosteSuperviseur->dateAffectation 
                            ? (is_string($chefPosteSuperviseur->dateAffectation) 
                                ? $chefPosteSuperviseur->dateAffectation 
                                : $chefPosteSuperviseur->dateAffectation->format('Y-m-d')) 
                            : '',
                    ];
                }
            } catch (\Exception $e) {
                \Log::error('Erreur lors de la récupération du chef de poste superviseur', [
                    'chefPosteId' => $militaire->chefPosteId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // Charger les gardes du militaire
        $gardesResponse = [];
        try {
            $gardes = Garde::with('poste')
                ->where('militaireId', $userId)
                ->orderBy('dateGarde', 'desc')
                ->orderBy('heureDebut', 'asc')
                ->get();
            
            foreach ($gardes as $garde) {
                $gardesResponse[] = [
                    'id' => $garde->id,
                    'militaireId' => $garde->militaireId,
                    'posteId' => $garde->posteId,
                    'poste' => $garde->poste ? [
                        'id' => $garde->poste->id,
                        'nom' => $garde->poste->nom,
                        'codePoste' => $garde->poste->codePoste ?? null,
                    ] : null,
                    'dateGarde' => $garde->dateGarde ? (is_string($garde->dateGarde) ? $garde->dateGarde : $garde->dateGarde->format('Y-m-d')) : null,
                    'heureDebut' => $garde->heureDebut ? (is_string($garde->heureDebut) ? substr($garde->heureDebut, 0, 5) : \Carbon\Carbon::parse($garde->heureDebut)->format('H:i')) : null,
                    'heureFin' => $garde->heureFin ? (is_string($garde->heureFin) ? substr($garde->heureFin, 0, 5) : \Carbon\Carbon::parse($garde->heureFin)->format('H:i')) : null,
                    'fonctionJour' => $garde->fonctionJour,
                    'heurePrevue' => $garde->heurePrevue ? (is_string($garde->heurePrevue) ? substr($garde->heurePrevue, 0, 5) : \Carbon\Carbon::parse($garde->heurePrevue)->format('H:i')) : null,
                    'statut' => $garde->statut,
                    'commentaire' => $garde->commentaire,
                ];
            }
        } catch (\Exception $e) {
            \Log::error('Erreur lors du chargement des gardes', [
                'militaireId' => $userId,
                'error' => $e->getMessage(),
            ]);
        }

        return response()->json([
            'data' => $militaireData,
            'posteChef' => $posteChefResponse,
            'gardes' => $gardesResponse,
            'message' => 'Militaire récupéré avec succès',
        ], 200);
    }

    /**
     * Met à jour un militaire
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $request->validate([
            'matricule' => ['nullable', 'string', 'max:255'],
            'nom' => ['sometimes', 'required', 'string', 'max:255'],
            'prenom' => ['sometimes', 'required', 'string', 'max:255'],
            'grade' => ['nullable', 'string', 'max:255'],
            'posteAffectation' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'lowercase', 'email', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:20'],
            'statutCompte' => ['nullable', 'string', 'in:actif,inactif'],
            'statut' => ['nullable', 'string', 'max:255'],
            'unite' => ['nullable', 'string', 'max:255'],
            'dateNaissance' => ['nullable', 'date'],
            'photo' => ['nullable', 'string', function ($attribute, $value, $fail) {
                if ($value === null || $value === '') {
                    return; // Nullable, donc on accepte les valeurs vides
                }
                // Accepter soit une URL, soit une chaîne base64
                if (filter_var($value, FILTER_VALIDATE_URL)) {
                    // C'est une URL valide
                    if (strlen($value) > 500) {
                        $fail('L\'URL de la photo ne peut pas dépasser 500 caractères.');
                    }
                } elseif (preg_match('/^data:image\/(jpeg|jpg|png|gif|webp);base64,/', $value)) {
                    // C'est une chaîne base64 valide
                    // Vérifier la taille (max 5MB en base64 = environ 6.7MB de chaîne)
                    if (strlen($value) > 7000000) {
                        $fail('La photo est trop volumineuse. Taille maximale : 5MB.');
                    }
                } else {
                    $fail('La photo doit être une URL valide ou une image en base64 (data:image/...;base64,...).');
                }
            }],
            'notes' => ['nullable', 'string'],
            'chefPosteId' => [
                'nullable',
                'integer',
                function ($attribute, $value, $fail) {
                    if ($value === null || $value === '') {
                        return;
                    }
                    $valueInt = (int) $value;
                    if ($valueInt <= 0) {
                        return;
                    }
                    
                    // Vérifier si c'est un user_id valide avec rôle chef_poste
                    $userExists = User::where('id', $valueInt)
                        ->where('role', 'chef_poste')
                        ->exists();
                    
                    if ($userExists) {
                        return; // C'est un user_id valide
                    }
                    
                    // Sinon, vérifier si c'est un ID de chef de poste
                    $chefPoste = ChefPoste::find($valueInt);
                    if ($chefPoste && $chefPoste->user_id) {
                        $user = User::where('id', $chefPoste->user_id)
                            ->where('role', 'chef_poste')
                            ->first();
                        if (!$user) {
                            $fail('Le chef de poste sélectionné n\'a pas d\'utilisateur valide avec le rôle chef_poste.');
                        }
                        return; // C'est un ID de chef de poste valide
                    }
                    
                    // Ni user_id ni ID de chef de poste valide
                    $fail('Le chef de poste sélectionné n\'existe pas dans la base de données.');
                },
            ],
            // Champs pour chef de poste
            'estChefPoste' => ['nullable', 'boolean'],
            'posteChef' => ['nullable', 'string', 'max:255'],
            'dateAffectationChef' => ['nullable', 'date'],
            // Liste de gardes pour l'affectation (optionnel)
            'gardes' => ['nullable', 'array'],
            'gardes.*.posteId' => ['required_with:gardes', 'integer', 'exists:postes,id'],
            'gardes.*.dateGarde' => ['required_with:gardes', 'date'],
            'gardes.*.heureDebut' => ['required_with:gardes', 'date_format:H:i'],
            'gardes.*.heureFin' => ['required_with:gardes', 'date_format:H:i', 'after:gardes.*.heureDebut'],
            'gardes.*.fonctionJour' => ['nullable', 'string', 'max:255'],
            'gardes.*.heurePrevue' => ['nullable', 'date_format:H:i'],
            'gardes.*.statut' => ['nullable', 'string', 'in:Prévu,Présent,En retard,Absent,Remplacé'],
            'gardes.*.commentaire' => ['nullable', 'string'],
        ], [
            'nom.required' => 'Le champ nom est obligatoire.',
            'nom.string' => 'Le nom doit être une chaîne de caractères.',
            'nom.max' => 'Le nom ne peut pas dépasser 255 caractères.',
            'prenom.required' => 'Le champ prénom est obligatoire.',
            'prenom.string' => 'Le prénom doit être une chaîne de caractères.',
            'prenom.max' => 'Le prénom ne peut pas dépasser 255 caractères.',
            'grade.string' => 'Le grade doit être une chaîne de caractères.',
            'grade.max' => 'Le grade ne peut pas dépasser 255 caractères.',
            'posteAffectation.string' => 'Le poste d\'affectation doit être une chaîne de caractères.',
            'posteAffectation.max' => 'Le poste d\'affectation ne peut pas dépasser 255 caractères.',
            'email.email' => 'L\'adresse email doit être valide.',
            'email.max' => 'L\'email ne peut pas dépasser 255 caractères.',
            'telephone.string' => 'Le téléphone doit être une chaîne de caractères.',
            'telephone.max' => 'Le téléphone ne peut pas dépasser 20 caractères.',
            'statutCompte.in' => 'Le statut du compte doit être "actif" ou "inactif".',
            'dateNaissance.date' => 'La date de naissance doit être une date valide.',
            'photo.string' => 'La photo doit être une chaîne de caractères valide.',
            'chefPosteId.integer' => 'L\'identifiant du chef de poste doit être un nombre entier.',
            'chefPosteId.exists' => 'Le chef de poste sélectionné n\'existe pas dans la base de données.',
            // Messages d'erreur pour les gardes
            'gardes.array' => 'Les gardes doivent être une liste.',
            'gardes.*.posteId.required_with' => 'Le poste est obligatoire pour chaque garde.',
            'gardes.*.posteId.exists' => 'Le poste sélectionné n\'existe pas.',
            'gardes.*.dateGarde.required_with' => 'La date de garde est obligatoire.',
            'gardes.*.dateGarde.date' => 'La date de garde doit être une date valide.',
            'gardes.*.heureDebut.required_with' => 'L\'heure de début est obligatoire.',
            'gardes.*.heureDebut.date_format' => 'L\'heure de début doit être au format HH:MM (ex: 06:00).',
            'gardes.*.heureFin.required_with' => 'L\'heure de fin est obligatoire.',
            'gardes.*.heureFin.date_format' => 'L\'heure de fin doit être au format HH:MM (ex: 08:00).',
            'gardes.*.heureFin.after' => 'L\'heure de fin doit être après l\'heure de début.',
            'gardes.*.heurePrevue.date_format' => 'L\'heure prévue doit être au format HH:MM (ex: 06:00).',
            'gardes.*.statut.in' => 'Le statut de garde doit être l\'un des suivants : Prévu, Présent, En retard, Absent, Remplacé.',
        ]);

        // Chercher le militaire dans la table militaires
        $militaire = MilitaireModel::where('user_id', $id)
            ->orWhere('id', $id)
            ->first();

        if (!$militaire) {
            // Fallback : chercher dans users
            $user = User::where('role', 'militaire')
                ->where('id', $id)
                ->first();

            if (!$user) {
                return response()->json([
                    'message' => 'Militaire non trouvé',
                ], 404);
            }

            // Mettre à jour l'utilisateur
            $updateData = [];
            if ($request->has('nom') || $request->has('prenom')) {
                $nom = $request->nom ?? explode(' ', $user->name, 2)[0] ?? '';
                $prenom = $request->prenom ?? explode(' ', $user->name, 2)[1] ?? '';
                $updateData['name'] = trim($nom . ' ' . $prenom);
            }
            if ($request->has('email')) {
                $updateData['email'] = strtolower($request->email);
            }
            if (!empty($updateData)) {
                $user->update($updateData);
            }

            return response()->json([
                'message' => 'Militaire mis à jour avec succès',
                'data' => [
                    'id' => $user->id,
                    'nom' => explode(' ', $user->name, 2)[0] ?? '',
                    'prenom' => explode(' ', $user->name, 2)[1] ?? '',
                    'email' => $user->email,
                ],
            ], 200);
        }

        // Mettre à jour la table militaires
        $updateData = [];
        if ($request->has('nom')) {
            $updateData['nom'] = $request->nom;
        }
        if ($request->has('prenom')) {
            $updateData['prenom'] = $request->prenom;
        }
        if ($request->has('grade')) {
            $updateData['grade'] = $request->grade;
        }
        if ($request->has('posteAffectation')) {
            $updateData['posteAffectation'] = $request->posteAffectation;
        }
        if ($request->has('telephone')) {
            $updateData['telephone'] = $request->telephone;
        }
        if ($request->has('statutCompte')) {
            $updateData['statutCompte'] = $request->statutCompte;
        }
        if ($request->has('statut')) {
            $updateData['statut'] = $request->statut;
        }
        if ($request->has('unite')) {
            $updateData['unite'] = $request->unite;
        }
        if ($request->has('dateNaissance')) {
            $updateData['dateNaissance'] = $request->dateNaissance;
        }
        if ($request->has('photo')) {
            $updateData['photo'] = $request->photo;
        }
        if ($request->has('notes')) {
            $updateData['notes'] = $request->notes;
        }
        if ($request->has('chefPosteId')) {
            $chefPosteId = $request->chefPosteId;
            // Si chefPosteId est null ou vide, on le met à null
            if ($chefPosteId === null || $chefPosteId === '' || $chefPosteId === 'null') {
                $updateData['chefPosteId'] = null;
            } else {
                $chefPosteIdInt = (int) $chefPosteId;
                if ($chefPosteIdInt > 0) {
                    // D'abord, vérifier si c'est un user_id valide
                    $userExists = User::where('id', $chefPosteIdInt)
                        ->where('role', 'chef_poste')
                        ->exists();
                    
                    if ($userExists) {
                        // C'est un user_id valide
                        $updateData['chefPosteId'] = $chefPosteIdInt;
                    } else {
                        // Ce n'est pas un user_id, peut-être un ID de chef de poste
                        $chefPoste = ChefPoste::find($chefPosteIdInt);
                        if ($chefPoste && $chefPoste->user_id) {
                            // Vérifier que l'utilisateur associé a bien le rôle chef_poste
                            $user = User::where('id', $chefPoste->user_id)
                                ->where('role', 'chef_poste')
                                ->first();
                            if ($user) {
                                $updateData['chefPosteId'] = $chefPoste->user_id;
                            } else {
                                return response()->json([
                                    'message' => "Le chef de poste avec l'ID {$chefPosteIdInt} n'a pas d'utilisateur valide avec le rôle chef_poste.",
                                ], 422);
                            }
                        } else {
                            return response()->json([
                                'message' => "Le chef de poste avec l'ID {$chefPosteIdInt} n'existe pas dans la base de données.",
                            ], 422);
                        }
                    }
                } else {
                    $updateData['chefPosteId'] = null;
                }
            }
        }
        if ($request->has('matricule') && !empty($request->matricule)) {
            // Vérifier l'unicité du matricule si modifié
            $newMatricule = strtoupper(trim($request->matricule));
            if ($newMatricule !== $militaire->matricule) {
                $testEmail = strtolower($newMatricule) . '@armee.sn';
                if (User::where('email', $testEmail)
                    ->where('id', '!=', $militaire->user_id)
                    ->exists()) {
                    return response()->json([
                        'message' => 'Ce matricule est déjà utilisé par un autre militaire.',
                    ], 422);
                }
                $updateData['matricule'] = $newMatricule;
            }
        }

        $militaire->update($updateData);

        // Mettre à jour l'utilisateur associé si nécessaire
        $user = $militaire->user;
        if ($user) {
            $userUpdateData = [];
            if ($request->has('nom') || $request->has('prenom')) {
                $nom = $request->nom ?? $militaire->nom;
                $prenom = $request->prenom ?? $militaire->prenom;
                $userUpdateData['name'] = trim($nom . ' ' . $prenom);
            }
            if ($request->has('email')) {
                $newEmail = strtolower($request->email);
                // Vérifier l'unicité de l'email
                if ($newEmail !== $user->email && User::where('email', $newEmail)->exists()) {
                    return response()->json([
                        'message' => 'Cette adresse email est déjà utilisée.',
                    ], 422);
                }
                $userUpdateData['email'] = $newEmail;
            }
            if (!empty($userUpdateData)) {
                $user->update($userUpdateData);
            }
        }

        // Gérer la création/modification du chef de poste
        $userId = $militaire->user_id ?? $militaire->id;
        $chefPosteCreated = false;
        $posteChefResponse = [
            'id' => null,
            'estChefPoste' => false,
            'poste' => '',
            'posteId' => null,
            'dateAffectation' => '',
        ];
        
        // Vérifier si on doit créer/modifier un chef de poste
        $estChefPoste = false;
        if ($request->has('estChefPoste')) {
            $estChefPosteValue = $request->input('estChefPoste');
            if (is_bool($estChefPosteValue)) {
                $estChefPoste = $estChefPosteValue === true;
            } elseif (is_string($estChefPosteValue)) {
                $estChefPoste = in_array(strtolower(trim($estChefPosteValue)), ['true', '1', 'yes', 'on', 'oui'], true);
            } elseif (is_numeric($estChefPosteValue)) {
                $estChefPoste = (int)$estChefPosteValue === 1 || (float)$estChefPosteValue === 1.0;
            }
        }
        
        $posteChef = $request->input('posteChef');
        $posteChefTrimmed = $posteChef ? trim($posteChef) : '';
        $dateAffectationChef = $request->input('dateAffectationChef');
        
        if ($estChefPoste && !empty($posteChefTrimmed)) {
            try {
                // Vérifier si un chef de poste existe déjà pour ce militaire
                $existingChefPoste = ChefPoste::where('user_id', $userId)->first();
                
                if ($existingChefPoste) {
                    // Mettre à jour le chef de poste existant
                    $existingChefPoste->update([
                        'poste' => $posteChefTrimmed,
                        'dateAffectation' => $dateAffectationChef ?: now()->format('Y-m-d'),
                    ]);
                    $chefPosteCreated = true;
                    \Log::info('Chef de poste mis à jour', [
                        'user_id' => $userId,
                        'poste' => $posteChefTrimmed,
                    ]);
                } else {
                    // Créer un nouveau chef de poste
                    $newChefPoste = ChefPoste::create([
                        'user_id' => $userId,
                        'matricule' => $militaire->matricule ?? '',
                        'nom' => $militaire->nom ?? '',
                        'prenom' => $militaire->prenom ?? '',
                        'poste' => $posteChefTrimmed,
                        'dateAffectation' => $dateAffectationChef ?: now()->format('Y-m-d'),
                        'statutCompte' => $militaire->statutCompte ?? 'actif',
                    ]);
                    $chefPosteCreated = true;
                    \Log::info('Chef de poste créé lors de la mise à jour', [
                        'user_id' => $userId,
                        'poste' => $posteChefTrimmed,
                    ]);
                }
                
                // Récupérer l'ID du poste
                $posteId = null;
                try {
                    $poste = Poste::where('nom', $posteChefTrimmed)->first();
                    if ($poste) {
                        $posteId = $poste->id;
                    }
                } catch (\Exception $e) {
                    \Log::error('Erreur lors de la recherche du poste', [
                        'poste_nom' => $posteChefTrimmed,
                        'error' => $e->getMessage(),
                    ]);
                }
                
                $posteChefResponse = [
                    'id' => $userId,
                    'estChefPoste' => true,
                    'nom' => $militaire->nom ?? '',
                    'prenom' => $militaire->prenom ?? '',
                    'poste' => $posteChefTrimmed,
                    'posteId' => $posteId,
                    'dateAffectation' => $dateAffectationChef ?: now()->format('Y-m-d'),
                ];
            } catch (\Exception $e) {
                \Log::error('Erreur lors de la création/mise à jour du chef de poste', [
                    'user_id' => $userId,
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString(),
                ]);
            }
        } elseif ($estChefPoste && empty($posteChefTrimmed)) {
            // Si estChefPoste est true mais posteChef est vide, on retourne quand même estChefPoste: true
            $posteChefResponse = [
                'id' => $userId,
                'estChefPoste' => true,
                'nom' => $militaire->nom ?? '',
                'prenom' => $militaire->prenom ?? '',
                'poste' => '',
                'posteId' => null,
                'dateAffectation' => $dateAffectationChef ?: '',
            ];
        }
        
        // Si le militaire a un chefPosteId assigné (chef de poste qui le supervise), récupérer ses informations
        if ($militaire->chefPosteId && $posteChefResponse['estChefPoste'] === false) {
            try {
                $chefPosteSuperviseur = ChefPoste::where('user_id', $militaire->chefPosteId)->first();
                if ($chefPosteSuperviseur) {
                    // Récupérer l'ID du poste à partir de son nom
                    $posteId = null;
                    if ($chefPosteSuperviseur->poste) {
                        try {
                            $poste = Poste::where('nom', $chefPosteSuperviseur->poste)->first();
                            if ($poste) {
                                $posteId = $poste->id;
                            }
                        } catch (\Exception $e) {
                            \Log::error('Erreur lors de la recherche du poste du chef superviseur', [
                                'poste_nom' => $chefPosteSuperviseur->poste,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }
                    
                    $posteChefResponse = [
                        'id' => $militaire->chefPosteId,
                        'estChefPoste' => false, // Ce militaire n'est pas chef de poste, mais a un chef de poste assigné
                        'nom' => $chefPosteSuperviseur->nom ?? '',
                        'prenom' => $chefPosteSuperviseur->prenom ?? '',
                        'poste' => $chefPosteSuperviseur->poste ?? '',
                        'posteId' => $posteId,
                        'dateAffectation' => $chefPosteSuperviseur->dateAffectation 
                            ? (is_string($chefPosteSuperviseur->dateAffectation) 
                                ? $chefPosteSuperviseur->dateAffectation 
                                : $chefPosteSuperviseur->dateAffectation->format('Y-m-d')) 
                            : '',
                    ];
                }
            } catch (\Exception $e) {
                \Log::error('Erreur lors de la récupération du chef de poste superviseur', [
                    'chefPosteId' => $militaire->chefPosteId,
                    'error' => $e->getMessage(),
                ]);
            }
        }
        
        // Gérer la création des nouvelles gardes
        $gardesCreated = [];
        $gardesPayload = $request->input('gardes');
        
        if (is_array($gardesPayload) && count($gardesPayload) > 0) {
            \Log::info('=== DÉBUT CRÉATION DE GARDES LORS DE LA MISE À JOUR MILITAIRE ===', [
                'user_id' => $userId,
                'militaire_id' => $militaire->id,
                'nombre_gardes' => count($gardesPayload),
            ]);
            
            foreach ($gardesPayload as $gardeData) {
                try {
                    $gardePosteId = $gardeData['posteId'] ?? null;
                    $gardeDateGarde = $gardeData['dateGarde'] ?? null;
                    $gardeHeureDebut = $gardeData['heureDebut'] ?? null;
                    $gardeHeureFin = $gardeData['heureFin'] ?? null;
                    
                    if ($gardePosteId && $gardeDateGarde && $gardeHeureDebut && $gardeHeureFin) {
                        // Vérifier si le militaire peut être affecté à cette garde (pas de chevauchement)
                        $canAssign = Garde::canAssignGarde($userId, $gardeDateGarde, $gardeHeureDebut, $gardeHeureFin);
                        
                        if (!$canAssign['canAssign']) {
                            \Log::warning('Impossible de créer la garde : chevauchement détecté ou heure invalide', [
                                'message' => $canAssign['message'],
                                'user_id' => $userId,
                                'garde_data' => $gardeData,
                            ]);
                            // Continuer avec les autres gardes
                            continue;
                        }
                        
                        // Normaliser les heures pour la base de données (HH:MM:SS)
                        $heureDebutNormalisee = strlen($gardeHeureDebut) === 5 ? $gardeHeureDebut . ':00' : $gardeHeureDebut;
                        $heureFinNormalisee = strlen($gardeHeureFin) === 5 ? $gardeHeureFin . ':00' : $gardeHeureFin;
                        $heurePrevueNormalisee = ($gardeData['heurePrevue'] ?? null) 
                            ? (strlen($gardeData['heurePrevue']) === 5 ? $gardeData['heurePrevue'] . ':00' : $gardeData['heurePrevue'])
                            : null;
                        
                        // Créer la garde
                        $newGarde = Garde::create([
                            'militaireId' => $userId,
                            'posteId' => $gardePosteId,
                            'dateGarde' => $gardeDateGarde,
                            'heureDebut' => $heureDebutNormalisee,
                            'heureFin' => $heureFinNormalisee,
                            'fonctionJour' => $gardeData['fonctionJour'] ?? null,
                            'heurePrevue' => $heurePrevueNormalisee,
                            'statut' => $gardeData['statut'] ?? 'Prévu',
                            'commentaire' => $gardeData['commentaire'] ?? null,
                        ]);
                        
                        $newGarde->load('poste'); // Charger la relation poste
                        $gardesCreated[] = $newGarde;
                        
                        // Créer automatiquement une notification pour le militaire
                        try {
                            $posteNom = $newGarde->poste ? $newGarde->poste->nom : 'Poste non défini';
                            $dateGardeFormatted = \Carbon\Carbon::parse($gardeDateGarde)->format('d/m/Y');
                            $heureDebutFormatted = strlen($gardeHeureDebut) === 5 ? $gardeHeureDebut : substr($gardeHeureDebut, 0, 5);
                            $heureFinFormatted = strlen($gardeHeureFin) === 5 ? $gardeHeureFin : substr($gardeHeureFin, 0, 5);
                            
                            $notification = Notification::create([
                                'militaireId' => $userId,
                                'gardeId' => $newGarde->id,
                                'type' => 'Rappel',
                                'title' => 'Nouvelle garde affectée',
                                'message' => "Vous avez été affecté(e) à une garde au poste {$posteNom} le {$dateGardeFormatted} de {$heureDebutFormatted} à {$heureFinFormatted}.",
                                'seen' => false,
                            ]);
                            
                            // Envoyer l'email de notification
                            $this->sendNotificationEmail($notification);
                            
                            \Log::info('Notification créée automatiquement pour la garde', [
                                'garde_id' => $newGarde->id,
                                'militaire_id' => $userId,
                            ]);
                        } catch (\Exception $e) {
                            // Ne pas faire échouer la création de la garde si la notification échoue
                            \Log::error('Erreur lors de la création automatique de la notification', [
                                'garde_id' => $newGarde->id,
                                'militaire_id' => $userId,
                                'error' => $e->getMessage(),
                            ]);
                        }
                        
                        \Log::info('Garde créée avec succès lors de la mise à jour du militaire', [
                            'garde_id' => $newGarde->id,
                            'militaire_id' => $userId,
                            'poste_id' => $gardePosteId,
                        ]);
                    } else {
                        \Log::warning('Données de garde incomplètes, impossible de créer la garde', [
                            'garde_data' => $gardeData,
                            'user_id' => $userId,
                        ]);
                    }
                } catch (\Exception $e) {
                    \Log::error('Erreur lors de la création d\'une garde individuelle lors de la mise à jour du militaire', [
                        'user_id' => $userId,
                        'garde_data' => $gardeData,
                        'error' => $e->getMessage(),
                        'trace' => $e->getTraceAsString(),
                    ]);
                }
            }
        }
        
        // Recharger les relations
        $militaire->refresh();
        $militaire->load(['user', 'chefPoste']);
        
        // Charger les gardes du militaire pour la réponse
        $gardesResponse = [];
        try {
            $gardes = Garde::with('poste')
                ->where('militaireId', $userId)
                ->orderBy('dateGarde', 'desc')
                ->orderBy('heureDebut', 'asc')
                ->get();
            
            foreach ($gardes as $garde) {
                $gardesResponse[] = [
                    'id' => $garde->id,
                    'militaireId' => $garde->militaireId,
                    'posteId' => $garde->posteId,
                    'poste' => $garde->poste ? [
                        'id' => $garde->poste->id,
                        'nom' => $garde->poste->nom,
                        'codePoste' => $garde->poste->codePoste ?? null,
                    ] : null,
                    'dateGarde' => $garde->dateGarde ? (is_string($garde->dateGarde) ? $garde->dateGarde : $garde->dateGarde->format('Y-m-d')) : null,
                    'heureDebut' => $garde->heureDebut ? (is_string($garde->heureDebut) ? substr($garde->heureDebut, 0, 5) : \Carbon\Carbon::parse($garde->heureDebut)->format('H:i')) : null,
                    'heureFin' => $garde->heureFin ? (is_string($garde->heureFin) ? substr($garde->heureFin, 0, 5) : \Carbon\Carbon::parse($garde->heureFin)->format('H:i')) : null,
                    'fonctionJour' => $garde->fonctionJour,
                    'heurePrevue' => $garde->heurePrevue ? (is_string($garde->heurePrevue) ? substr($garde->heurePrevue, 0, 5) : \Carbon\Carbon::parse($garde->heurePrevue)->format('H:i')) : null,
                    'statut' => $garde->statut,
                    'commentaire' => $garde->commentaire,
                ];
            }
        } catch (\Exception $e) {
            \Log::error('Erreur lors du chargement des gardes', [
                'militaireId' => $userId,
                'error' => $e->getMessage(),
            ]);
        }

        $militaireData = [
            'id' => $militaire->user_id ?? $militaire->id,
            'matricule' => $militaire->matricule,
            'nom' => $militaire->nom,
            'prenom' => $militaire->prenom,
            'grade' => $militaire->grade,
            'photo' => $militaire->photo,
            'unite' => $militaire->unite,
            'dateNaissance' => $militaire->dateNaissance ? $militaire->dateNaissance->format('Y-m-d') : null,
            'email' => $militaire->user->email ?? null,
            'telephone' => $militaire->telephone,
            'posteAffectation' => $militaire->posteAffectation,
            'chefPosteId' => $militaire->chefPosteId,
            'actif' => $militaire->statutCompte === 'actif',
            'statutCompte' => $militaire->statutCompte,
            'statut' => $militaire->statut,
            'notes' => $militaire->notes,
        ];
        
        $message = 'Militaire mis à jour avec succès';
        if ($chefPosteCreated) {
            $message .= '. Le compte chef de poste a également été créé/mis à jour.';
        }
        if (count($gardesCreated) > 0) {
            $message .= ' ' . count($gardesCreated) . ' garde(s) ont été affectée(s) avec succès.';
        }

        return response()->json([
            'message' => $message,
            'data' => $militaireData,
            'posteChef' => $posteChefResponse,
            'gardes' => $gardesResponse,
        ], 200);
    }

    /**
     * Supprime un militaire
     */
    public function destroy(int $id): JsonResponse
    {
        // Chercher le militaire dans la table militaires
        $militaire = MilitaireModel::where('user_id', $id)
            ->orWhere('id', $id)
            ->first();

        if (!$militaire) {
            // Fallback : chercher dans users
            $user = User::where('role', 'militaire')
                ->where('id', $id)
                ->first();

            if (!$user) {
                return response()->json([
                    'message' => 'Militaire non trouvé',
                ], 404);
            }

            // Supprimer l'utilisateur (cascade supprimera aussi l'entrée dans militaires si elle existe)
            $user->delete();

            return response()->json([
                'message' => 'Militaire supprimé avec succès',
            ], 200);
        }

        // Supprimer l'utilisateur associé (cascade supprimera aussi l'entrée dans militaires)
        $user = $militaire->user;
        if ($user) {
            $user->delete();
        } else {
            // Si pas d'utilisateur associé, supprimer directement le militaire
            $militaire->delete();
        }

        return response()->json([
            'message' => 'Militaire supprimé avec succès',
        ], 200);
    }

    /**
     * Récupère le profil du militaire connecté
     */
    public function getMyProfile(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            
            if (!$user || $user->role !== 'militaire') {
                return response()->json([
                    'message' => 'Accès non autorisé',
                ], 403);
            }

            $militaire = MilitaireModel::where('user_id', $user->id)->first();

            if (!$militaire) {
                return response()->json([
                    'message' => 'Profil militaire non trouvé',
                ], 404);
            }

            // Récupérer le poste habituel (le poste le plus fréquent dans les gardes)
            $posteHabituel = null;
            $gardeCounts = Garde::where('militaireId', $user->id)
                ->whereNotNull('posteId')
                ->selectRaw('posteId, COUNT(*) as count')
                ->groupBy('posteId')
                ->orderByDesc('count')
                ->first();
            
            if ($gardeCounts) {
                $poste = Poste::find($gardeCounts->posteId);
                $posteHabituel = $poste ? $poste->nom : null;
            }

            return response()->json([
                'data' => [
                    'militaryInfo' => [
                        'matricule' => $militaire->matricule,
                        'nom' => $militaire->nom,
                        'prenom' => $militaire->prenom,
                        'grade' => $militaire->grade,
                        'unite' => $militaire->unite ?? 'Non spécifiée',
                        'fonction' => $militaire->posteAffectation ?? 'Non spécifiée',
                        'statut' => $militaire->statut ?? 'Actif',
                        'dateIncorporation' => $militaire->dateNaissance ? $militaire->dateNaissance->format('Y-m-d') : null,
                        'posteHabituel' => $posteHabituel,
                    ],
                    'personalInfo' => [
                        'phone' => $militaire->telephone ?? '',
                        'email' => $user->email ?? '',
                        'address' => '', // Pas de champ adresse dans le modèle actuel
                        'photoUrl' => $militaire->photo ? 'data:image/jpeg;base64,' . base64_encode($militaire->photo) : '/assets/images/militaire.jpg',
                    ],
                    'accountInfo' => [
                        'username' => $user->matricule ?? $user->email,
                        'lastLogin' => $user->updated_at ? $user->updated_at->toIso8601String() : now()->toIso8601String(),
                        'lastLoginDevice' => 'Application Web', // À implémenter si nécessaire
                    ],
                ],
                'message' => 'Profil récupéré avec succès',
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Erreur lors de la récupération du profil', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'message' => 'Erreur lors de la récupération du profil',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Met à jour les informations personnelles du militaire connecté
     */
    public function updateMyProfile(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            
            if (!$user || $user->role !== 'militaire') {
                return response()->json([
                    'message' => 'Accès non autorisé',
                ], 403);
            }

            $militaire = MilitaireModel::where('user_id', $user->id)->first();

            if (!$militaire) {
                return response()->json([
                    'message' => 'Profil militaire non trouvé',
                ], 404);
            }

            $request->validate([
                'phone' => ['nullable', 'string', 'max:20'],
                'email' => ['nullable', 'email', 'max:255'],
                'address' => ['nullable', 'string', 'max:500'],
                'photoUrl' => ['nullable', 'string'],
            ], [
                'phone.max' => 'Le numéro de téléphone ne peut pas dépasser 20 caractères.',
                'email.email' => 'L\'adresse email doit être valide.',
                'email.max' => 'L\'adresse email ne peut pas dépasser 255 caractères.',
                'address.max' => 'L\'adresse ne peut pas dépasser 500 caractères.',
            ]);

            // Mettre à jour le téléphone
            if ($request->has('phone')) {
                $militaire->telephone = $request->input('phone');
            }

            // Mettre à jour l'email dans la table users
            if ($request->has('email')) {
                $user->email = $request->input('email');
                $user->save();
            }

            // Mettre à jour la photo si fournie (base64)
            if ($request->has('photoUrl') && $request->input('photoUrl')) {
                $photoUrl = $request->input('photoUrl');
                // Si c'est une URL base64, extraire les données
                if (strpos($photoUrl, 'data:image') === 0) {
                    $base64Data = explode(',', $photoUrl)[1] ?? null;
                    if ($base64Data) {
                        $militaire->photo = base64_decode($base64Data);
                    }
                }
            }

            $militaire->save();

            return response()->json([
                'data' => [
                    'phone' => $militaire->telephone,
                    'email' => $user->email,
                    'address' => '', // Pas de champ adresse dans le modèle
                    'photoUrl' => $militaire->photo ? 'data:image/jpeg;base64,' . base64_encode($militaire->photo) : '/assets/images/militaire.jpg',
                ],
                'message' => 'Informations personnelles mises à jour avec succès',
            ], 200);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Erreur de validation',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            \Log::error('Erreur lors de la mise à jour du profil', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'message' => 'Erreur lors de la mise à jour du profil',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Change le mot de passe du militaire connecté
     */
    public function changePassword(Request $request): JsonResponse
    {
        try {
            $user = $request->user();
            
            if (!$user || $user->role !== 'militaire') {
                return response()->json([
                    'message' => 'Accès non autorisé',
                ], 403);
            }

            $request->validate([
                'currentPassword' => ['required', 'string'],
                'newPassword' => ['required', 'string', 'min:8'],
                'confirmPassword' => ['required', 'string', 'same:newPassword'],
            ], [
                'currentPassword.required' => 'L\'ancien mot de passe est obligatoire.',
                'newPassword.required' => 'Le nouveau mot de passe est obligatoire.',
                'newPassword.min' => 'Le nouveau mot de passe doit contenir au moins 8 caractères.',
                'confirmPassword.required' => 'La confirmation du mot de passe est obligatoire.',
                'confirmPassword.same' => 'La confirmation ne correspond pas au nouveau mot de passe.',
            ]);

            // Vérifier l'ancien mot de passe
            if (!\Hash::check($request->input('currentPassword'), $user->password)) {
                return response()->json([
                    'message' => 'L\'ancien mot de passe est incorrect',
                ], 422);
            }

            // Vérifier que le nouveau mot de passe est différent de l'ancien
            if (\Hash::check($request->input('newPassword'), $user->password)) {
                return response()->json([
                    'message' => 'Le nouveau mot de passe doit être différent de l\'ancien',
                ], 422);
            }

            // Mettre à jour le mot de passe
            $user->password = \Hash::make($request->input('newPassword'));
            $user->save();

            return response()->json([
                'message' => 'Mot de passe mis à jour avec succès',
            ], 200);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Erreur de validation',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            \Log::error('Erreur lors du changement de mot de passe', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'message' => 'Erreur lors du changement de mot de passe',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Envoie un email de notification au destinataire
     */
    private function sendNotificationEmail(Notification $notification): void
    {
        try {
            $recipient = null;
            $recipientEmail = null;

            // Déterminer le destinataire selon le type de notification
            if ($notification->militaireId) {
                // Notification pour un militaire
                // militaireId correspond à un user_id, donc on peut chercher directement dans users
                $recipient = User::find($notification->militaireId);
                if ($recipient && $recipient->email) {
                    $recipientEmail = $recipient->email;
                }
            } elseif ($notification->recipientId && $notification->recipientType) {
                // Notification pour admin ou chef de poste
                $recipient = User::find($notification->recipientId);
                if ($recipient && $recipient->email) {
                    $recipientEmail = $recipient->email;
                }
            }

            // Si aucun destinataire trouvé ou pas d'email, on ne peut pas envoyer
            if (!$recipientEmail) {
                \Log::warning('Impossible d\'envoyer l\'email de notification : destinataire ou email introuvable', [
                    'notification_id' => $notification->id,
                    'militaireId' => $notification->militaireId,
                    'recipientId' => $notification->recipientId,
                    'recipientType' => $notification->recipientType,
                ]);
                return;
            }

            // Charger les relations nécessaires
            $notification->load(['sender']);

            // Récupérer le nom de l'expéditeur
            $senderName = null;
            if ($notification->sender) {
                $senderName = trim(($notification->sender->prenom ?? '') . ' ' . ($notification->sender->nom ?? ''));
                if ($notification->sender->matricule) {
                    $senderName .= ' (' . $notification->sender->matricule . ')';
                }
                if (empty(trim($senderName))) {
                    $senderName = $notification->sender->name ?? $notification->sender->email ?? 'Système';
                }
            } else {
                $senderName = 'Système';
            }

            // Envoyer l'email
            Mail::to($recipientEmail)->send(
                new NotificationEmail(
                    $notification->title,
                    $notification->message,
                    $notification->type,
                    $senderName
                )
            );

            \Log::info('Email de notification envoyé avec succès', [
                'notification_id' => $notification->id,
                'recipient_email' => $recipientEmail,
                'type' => $notification->type,
            ]);
        } catch (\Exception $e) {
            // Log l'erreur mais ne pas faire échouer la création de la notification
            \Log::error('Erreur lors de l\'envoi de l\'email de notification', [
                'notification_id' => $notification->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
        }
    }
}

