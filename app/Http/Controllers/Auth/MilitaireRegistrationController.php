<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\MilitaireAccountCreated;
use App\Mail\NotificationEmail;
use App\Notifications\CompteMilitaireCreeNotification;
use App\Models\Militaire;
use App\Models\ChefPoste;
use App\Models\Poste;
use App\Models\User;
use App\Models\Garde;
use App\Models\Notification;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;
use Carbon\Carbon;

class MilitaireRegistrationController extends Controller
{
    /**
     * Gère une demande d'inscription militaire.
     *
     * @throws ValidationException
     */
    /**
     * Génère un mot de passe sécurisé avec les critères requis :
     * - Au moins 8 caractères
     * - Au moins une majuscule
     * - Au moins une minuscule
     * - Au moins un chiffre
     * - Au moins un caractère spécial
     */
    private function generateSecurePassword(int $length = 12): string
    {
        // Caractères possibles
        $lowercase = 'abcdefghijklmnopqrstuvwxyz';
        $uppercase = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $numbers = '0123456789';
        $special = '!@#$%^&*()_+-=[]{}|;:,.<>?';
        
        // S'assurer qu'on a au moins un de chaque type
        $password = '';
        $password .= $lowercase[random_int(0, strlen($lowercase) - 1)]; // Au moins une minuscule
        $password .= $uppercase[random_int(0, strlen($uppercase) - 1)]; // Au moins une majuscule
        $password .= $numbers[random_int(0, strlen($numbers) - 1)]; // Au moins un chiffre
        $password .= $special[random_int(0, strlen($special) - 1)]; // Au moins un caractère spécial
        
        // Remplir le reste avec des caractères aléatoires de tous les types
        $allChars = $lowercase . $uppercase . $numbers . $special;
        $remainingLength = $length - strlen($password);
        
        for ($i = 0; $i < $remainingLength; $i++) {
            $password .= $allChars[random_int(0, strlen($allChars) - 1)];
        }
        
        // Mélanger les caractères pour éviter un pattern prévisible
        return str_shuffle($password);
    }

    /**
     * Génère un matricule unique basé sur les premières lettres du prénom et nom
     * Format: 2 premières lettres du prénom + 2 premières lettres du nom + numéro séquentiel global
     * Le numéro est continu globalement (ex: ANW001, CAN002, MAM003, etc.)
     */
    private function generateMatricule(string $prenom, string $nom): string
    {
        // Nettoyer et normaliser les noms
        $prenom = trim($prenom);
        $nom = trim($nom);
        
        // Prendre les 2 premières lettres du prénom et les 2 premières lettres du nom
        $prenomPrefix = strtoupper(substr($prenom, 0, 2));
        $nomPrefix = strtoupper(substr($nom, 0, 2));
        
        // Si le prénom ou nom a moins de 2 caractères, compléter avec X
        $prenomPrefix = str_pad($prenomPrefix, 2, 'X', STR_PAD_RIGHT);
        $nomPrefix = str_pad($nomPrefix, 2, 'X', STR_PAD_RIGHT);
        
        // Base du matricule : PRENOM + NOM (ex: CAN pour Cissé Ndiaye)
        $baseMatricule = $prenomPrefix . $nomPrefix;
        
        // Obtenir le prochain numéro dans la séquence globale pour cette base
        $nextNumber = $this->getNextMatriculeNumberForBase($baseMatricule);
        
        // Construire le matricule avec le numéro séquentiel
        $matricule = $baseMatricule . str_pad((string)$nextNumber, 3, '0', STR_PAD_LEFT);
        
        // Vérifier l'unicité dans la colonne matricule de la table users
        // ET dans les emails (au cas où il y aurait un conflit)
        $counter = 0;
        while (User::where('matricule', $matricule)->exists() || 
               User::where('email', 'LIKE', strtolower($matricule) . '@%')->exists()) {
            $nextNumber++;
            $matricule = $baseMatricule . str_pad((string)$nextNumber, 3, '0', STR_PAD_LEFT);
            $counter++;
            
            // Sécurité : éviter une boucle infinie
            if ($counter > 100) {
                throw new \Exception('Impossible de générer un matricule unique après plusieurs tentatives.');
            }
        }
        
        return $matricule;
    }
    
    /**
     * Trouve le prochain numéro de matricule pour une base donnée
     * (ex: pour base "AWWA", trouve le prochain numéro disponible)
     */
    private function getNextMatriculeNumberForBase(string $baseMatricule): int
    {
        // Récupérer tous les matricules qui commencent par cette base
        $existingMatricules = User::where('matricule', 'LIKE', $baseMatricule . '%')
            ->orWhere('email', 'LIKE', strtolower($baseMatricule) . '%@armee.sn')
            ->get(['matricule', 'email']);
        
        $maxNumber = 0;
        
        foreach ($existingMatricules as $user) {
            $matriculeToCheck = null;
            
            // Priorité : utiliser la colonne matricule si elle existe
            if ($user->matricule && strtoupper(substr($user->matricule, 0, 4)) === $baseMatricule) {
                $matriculeToCheck = strtoupper($user->matricule);
            } 
            // Sinon, extraire depuis l'email
            elseif ($user->email) {
                $emailParts = explode('@', $user->email);
                if (count($emailParts) > 0) {
                    $emailMatricule = strtoupper($emailParts[0]);
                    if (substr($emailMatricule, 0, 4) === $baseMatricule) {
                        $matriculeToCheck = $emailMatricule;
                    }
                }
            }
            
            // Extraire le numéro à la fin du matricule (les 3 derniers chiffres)
            if ($matriculeToCheck && preg_match('/(\d{3})$/', $matriculeToCheck, $matches)) {
                $number = (int)$matches[1];
                if ($number > $maxNumber) {
                    $maxNumber = $number;
                }
            }
        }
        
        // Retourner le prochain numéro (maxNumber + 1)
        return $maxNumber + 1;
    }

    public function store(Request $request): JsonResponse
    {
        // Log toutes les données de la requête pour déboguer
        Log::info('=== DÉBUT CRÉATION MILITAIRE ===', [
            'all_inputs' => $request->all(),
            'posteChef' => $request->input('posteChef'),
            'posteChef_type' => gettype($request->input('posteChef')),
            'posteChef_empty' => empty($request->input('posteChef')),
            'estChefPoste' => $request->input('estChefPoste'),
            'estChefPoste_type' => gettype($request->input('estChefPoste')),
            'dateAffectationChef' => $request->input('dateAffectationChef'),
        ]);
        
        $request->validate([
            'matricule' => ['nullable', 'string', 'max:255'], // Maintenant optionnel
            'nom' => ['required', 'string', 'max:255'],
            'prenom' => ['required', 'string', 'max:255'],
            'grade' => ['required', 'string', 'max:255'],
            'posteAffectation' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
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
            'chefPosteId' => ['nullable', 'integer'],
            // Champs pour la création d'un chef de poste
            'estChefPoste' => ['nullable', 'boolean'],
            'posteChef' => ['nullable', 'string', 'max:255', 'required_if:estChefPoste,true'],
            'dateAffectationChef' => ['nullable', 'date'],
            // Liste de gardes pour l'affectation (optionnel)
            'gardes' => ['nullable', 'array'],
            'gardes.*.posteId' => ['required_with:gardes', 'integer', 'exists:postes,id'],
            'gardes.*.dateGarde' => ['required_with:gardes', 'date'],
            'gardes.*.heureDebut' => ['required_with:gardes', 'date_format:H:i'],
            'gardes.*.heureFin' => ['required_with:gardes', 'date_format:H:i'],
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
            'grade.required' => 'Le champ grade est obligatoire.',
            'grade.string' => 'Le grade doit être une chaîne de caractères.',
            'grade.max' => 'Le grade ne peut pas dépasser 255 caractères.',
            'posteAffectation.required' => 'Le champ poste d\'affectation est obligatoire.',
            'posteAffectation.string' => 'Le poste d\'affectation doit être une chaîne de caractères.',
            'posteAffectation.max' => 'Le poste d\'affectation ne peut pas dépasser 255 caractères.',
            'email.email' => 'L\'adresse email doit être valide.',
            'email.unique' => 'Cette adresse email est déjà utilisée.',
            'email.max' => 'L\'email ne peut pas dépasser 255 caractères.',
            'telephone.string' => 'Le téléphone doit être une chaîne de caractères.',
            'telephone.max' => 'Le téléphone ne peut pas dépasser 20 caractères.',
            'statutCompte.in' => 'Le statut du compte doit être "actif" ou "inactif".',
            'dateNaissance.date' => 'La date de naissance doit être une date valide.',
            'photo.string' => 'La photo doit être une chaîne de caractères valide.',
            'chefPosteId.integer' => 'L\'identifiant du chef de poste doit être un nombre entier.',
            'estChefPoste.boolean' => 'Le champ est chef de poste doit être un booléen.',
            'posteChef.required_if' => 'Le poste à diriger est obligatoire si le militaire est chef de poste.',
            'posteChef.string' => 'Le poste à diriger doit être une chaîne de caractères.',
            'posteChef.max' => 'Le poste à diriger ne peut pas dépasser 255 caractères.',
            'dateAffectationChef.date' => 'La date d\'affectation comme chef doit être une date valide.',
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
            'gardes.*.heurePrevue.date_format' => 'L\'heure prévue doit être au format HH:MM (ex: 06:00).',
            'gardes.*.statut.in' => 'Le statut de garde doit être l\'un des suivants : Prévu, Présent, En retard, Absent, Remplacé.',
        ]);

        // Générer le matricule automatiquement (toujours généré, même si fourni)
        // Cela garantit l'unicité et la cohérence du système
        $matricule = $this->generateMatricule($request->prenom, $request->nom);
        
        Log::info('Matricule généré automatiquement', [
            'matricule' => $matricule,
            'prenom' => $request->prenom,
            'nom' => $request->nom,
        ]);

        // Vérifier que l'email est unique (si fourni)
        if ($request->email) {
            // L'email est déjà validé comme unique dans les règles de validation
            $email = strtolower($request->email);
        } else {
            // Générer un email si non fourni (basé sur le matricule)
            // Vérifier que l'email généré n'existe pas déjà
            $baseEmail = strtolower($matricule) . '@armee.sn';
            $email = $baseEmail;
            $counter = 1;
            while (User::where('email', $email)->exists()) {
                $email = strtolower($matricule) . $counter . '@armee.sn';
                $counter++;
            }
        }
        
        // Générer un mot de passe sécurisé automatiquement (toujours généré)
        // Le mot de passe doit avoir au moins 8 caractères avec majuscule, minuscule, chiffre et caractère spécial
        // Le mot de passe est toujours généré automatiquement pour garantir la sécurité
        $password = $this->generateSecurePassword(12); // 12 caractères par défaut
        
        Log::info('Mot de passe sécurisé généré automatiquement', [
            'password_length' => strlen($password),
            'has_uppercase' => preg_match('/[A-Z]/', $password),
            'has_lowercase' => preg_match('/[a-z]/', $password),
            'has_number' => preg_match('/[0-9]/', $password),
            'has_special' => preg_match('/[^A-Za-z0-9]/', $password),
        ]);

        // Déterminer le rôle : si estChefPoste est true, le rôle sera 'chef_poste', sinon 'militaire'
        // Vérifier d'abord dans le JSON brut pour capturer les valeurs booléennes JavaScript
        $estChefPoste = false;
        $rawInput = $request->getContent();
        if ($rawInput) {
            $jsonData = json_decode($rawInput, true);
            if (isset($jsonData['estChefPoste'])) {
                $rawValue = $jsonData['estChefPoste'];
                if (is_bool($rawValue)) {
                    $estChefPoste = $rawValue === true;
                } elseif (is_string($rawValue)) {
                    $estChefPoste = in_array(strtolower(trim($rawValue)), ['true', '1', 'yes', 'on', 'oui'], true);
                } elseif (is_numeric($rawValue)) {
                    $estChefPoste = (int)$rawValue === 1 || (float)$rawValue === 1.0;
                }
            }
        }
        
        // Si pas trouvé dans le JSON brut, vérifier dans les inputs de la requête
        if (!$estChefPoste) {
            $estChefPosteInput = $request->input('estChefPoste');
            if ($estChefPosteInput !== null && $estChefPosteInput !== '') {
                // Si c'est déjà un booléen
                if (is_bool($estChefPosteInput)) {
                    $estChefPoste = $estChefPosteInput === true;
                } 
                // Si c'est une chaîne
                elseif (is_string($estChefPosteInput)) {
                    $estChefPoste = in_array(strtolower(trim($estChefPosteInput)), ['true', '1', 'yes', 'on', 'oui'], true);
                } 
                // Si c'est un nombre
                elseif (is_numeric($estChefPosteInput)) {
                    $estChefPoste = (int)$estChefPosteInput === 1 || (float)$estChefPosteInput === 1.0;
                }
                // Utiliser filter_var en dernier recours
                else {
                    $filtered = filter_var($estChefPosteInput, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                    if ($filtered !== null) {
                        $estChefPoste = $filtered;
                    }
                }
            }
        }
        
        // Vérification de secours : si posteChef est présent, considérer estChefPoste comme true
        if (!$estChefPoste && $request->has('posteChef') && $request->input('posteChef')) {
            Log::info('Vérification de secours : posteChef est présent, estChefPoste sera considéré comme true');
            $estChefPoste = true;
        }
        
        // Déterminer le rôle : si estChefPoste est true, le rôle sera 'chef_poste', sinon 'militaire'
        $role = $estChefPoste ? 'chef_poste' : 'militaire';
        
        // Log pour déboguer
        Log::info('Détermination du rôle pour l\'utilisateur', [
            'estChefPoste_input' => $request->input('estChefPoste'),
            'estChefPoste_input_type' => gettype($request->input('estChefPoste')),
            'estChefPoste_result' => $estChefPoste,
            'raw_json_estChefPoste' => isset($jsonData['estChefPoste']) ? $jsonData['estChefPoste'] : 'not_found',
            'raw_json_estChefPoste_type' => isset($jsonData['estChefPoste']) ? gettype($jsonData['estChefPoste']) : 'not_found',
            'posteChef_present' => $request->has('posteChef'),
            'posteChef_value' => $request->input('posteChef'),
            'role_final' => $role,
        ]);

        // Créer l'utilisateur avec le rôle approprié et le matricule
        // Le rôle est déterminé par estChefPoste : 'chef_poste' si true, 'militaire' si false
        $user = User::create([
            'name' => trim($request->nom . ' ' . $request->prenom),
            'email' => $email,
            'matricule' => $matricule,
            'password' => Hash::make($password),
            'role' => $role, // 'chef_poste' ou 'militaire' selon estChefPoste
        ]);
        
        Log::info('Utilisateur créé avec rôle et matricule', [
            'user_id' => $user->id,
            'matricule' => $user->matricule,
            'role' => $user->role,
            'email' => $user->email,
            'estChefPoste' => $estChefPoste,
        ]);

        // Créer l'enregistrement dans la table militaires avec les informations supplémentaires
        $militaire = null;
        $creationError = null;
        try {
            // Log des données reçues pour déboguer
            Log::info('Données reçues pour création militaire', [
                'user_id' => $user->id,
                'matricule' => $matricule,
                'grade' => $request->grade,
                'posteAffectation' => $request->posteAffectation,
                'telephone' => $request->telephone,
                'unite' => $request->unite,
                'dateNaissance' => $request->dateNaissance,
                'statut' => $request->statut,
                'notes' => $request->notes,
                'chefPosteId' => $request->chefPosteId,
                'statutCompte' => $request->statutCompte,
                'photo' => $request->photo ? (strlen($request->photo) > 50 ? substr($request->photo, 0, 50) . '...' : $request->photo) : null,
            ]);
            
            // Vérifier d'abord si un enregistrement existe déjà pour cet user_id
            $existingMilitaire = Militaire::where('user_id', $user->id)->first();
            if ($existingMilitaire) {
                Log::warning('Un enregistrement militaire existe déjà pour cet user_id', [
                    'user_id' => $user->id,
                    'militaire_id' => $existingMilitaire->id,
                ]);
                $militaire = $existingMilitaire;
            } else {
                // Préparer les données pour la création - s'assurer que tous les champs sont présents
                // Vérifier que chefPosteId existe dans la table users si fourni
                // Le chefPosteId peut être soit un user_id direct, soit un ID de la table chefs_postes
                $chefPosteIdInput = $request->input('chefPosteId');
                $chefPosteId = null;
                
                if ($chefPosteIdInput !== null && $chefPosteIdInput !== '') {
                    // Convertir en entier si c'est une chaîne
                    $chefPosteIdValue = (int) $chefPosteIdInput;
                    
                    if ($chefPosteIdValue > 0) {
                        // D'abord, vérifier si c'est un user_id valide
                        if (User::where('id', $chefPosteIdValue)->exists()) {
                            $chefPosteId = $chefPosteIdValue;
                        } else {
                            // Sinon, vérifier si c'est un ID de la table chefs_postes
                            $chefPoste = ChefPoste::find($chefPosteIdValue);
                            if ($chefPoste && $chefPoste->user_id) {
                                // Utiliser le user_id correspondant au chef de poste
                                $chefPosteId = $chefPoste->user_id;
                                Log::info('chefPosteId converti depuis ID chef de poste vers user_id', [
                                    'chef_poste_id' => $chefPosteIdValue,
                                    'user_id' => $chefPosteId,
                                    'militaire_user_id' => $user->id,
                                ]);
                            } else {
                                Log::warning('chefPosteId fourni n\'existe ni dans users ni dans chefs_postes', [
                                    'chefPosteId' => $chefPosteIdValue,
                                    'user_id' => $user->id,
                                ]);
                                $chefPosteId = null;
                            }
                        }
                    }
                }
                
                // Préparer dateNaissance - convertir en format date si fourni
                $dateNaissance = $request->input('dateNaissance');
                if ($dateNaissance === '' || $dateNaissance === null) {
                    $dateNaissance = null;
                } elseif (is_string($dateNaissance)) {
                    try {
                        $dateNaissance = Carbon::parse($dateNaissance)->format('Y-m-d');
                    } catch (\Exception $e) {
                        Log::warning('Format de date invalide pour dateNaissance', [
                            'dateNaissance' => $dateNaissance,
                            'error' => $e->getMessage(),
                        ]);
                        $dateNaissance = null;
                    }
                }
                
                // Préparer tous les champs avec des valeurs explicites (même null)
                $militaireData = [
                    'user_id' => $user->id,
                    'matricule' => $matricule,
                    'nom' => $request->input('nom') ?? '',
                    'prenom' => $request->input('prenom') ?? '',
                    'grade' => $request->input('grade') ?? null,
                    'photo' => $request->input('photo') ?? null,
                    'unite' => $request->input('unite') ?? null,
                    'dateNaissance' => $dateNaissance,
                    'telephone' => $request->input('telephone') ?? null,
                    'posteAffectation' => $request->input('posteAffectation') ?? null,
                    'chefPosteId' => $chefPosteId,
                    'statutCompte' => $request->input('statutCompte') ?? 'actif',
                    'statut' => $request->input('statut') ?? null,
                    'notes' => $request->input('notes') ?? null,
                ];
                
                // Log des données qui seront sauvegardées
                Log::info('Données à sauvegarder dans la table militaires', [
                    'militaire_data' => array_map(function($value) {
                        if (is_string($value) && strlen($value) > 100) {
                            return substr($value, 0, 100) . '... (tronqué)';
                        }
                        return $value;
                    }, $militaireData),
                ]);
                
                // Créer l'enregistrement avec TOUS les champs
                Log::info('Tentative de création du militaire', [
                    'militaire_data' => $militaireData,
                ]);
                
                try {
                    $militaire = Militaire::create($militaireData);
                    Log::info('Militaire créé avec succès (avant refresh)', [
                        'militaire_id' => $militaire->id,
                        'user_id' => $militaire->user_id,
                    ]);
                    
                    // Recharger l'enregistrement pour s'assurer que toutes les données sont présentes
                    $militaire->refresh();
                    
                    Log::info('Militaire rechargé après refresh', [
                        'militaire_id' => $militaire->id,
                        'user_id' => $militaire->user_id,
                        'matricule' => $militaire->matricule,
                    ]);
                } catch (\Illuminate\Database\QueryException $queryException) {
                    Log::error('Erreur QueryException lors de la création du militaire', [
                        'error' => $queryException->getMessage(),
                        'sql' => $queryException->getSql(),
                        'bindings' => $queryException->getBindings(),
                        'code' => $queryException->getCode(),
                    ]);
                    throw $queryException; // Re-lancer pour être capturé par le catch externe
                } catch (\Exception $createException) {
                    Log::error('Erreur générale lors de la création du militaire', [
                        'error' => $createException->getMessage(),
                        'trace' => $createException->getTraceAsString(),
                    ]);
                    throw $createException; // Re-lancer pour être capturé par le catch externe
                }
            }
            
            // Vérifier que l'enregistrement existe bien dans la base de données
            $verification = Militaire::where('user_id', $user->id)->first();
            if (!$verification) {
                Log::error('L\'enregistrement militaire n\'a pas été créé malgré l\'absence d\'erreur', [
                    'user_id' => $user->id,
                    'matricule' => $matricule,
                ]);
            } else {
                // Log pour confirmer la création avec TOUS les champs sauvegardés
                Log::info('Enregistrement militaire créé avec succès - Vérification', [
                    'militaire_id' => $verification->id,
                    'user_id' => $verification->user_id,
                    'matricule' => $verification->matricule,
                    'nom' => $verification->nom,
                    'prenom' => $verification->prenom,
                    'grade' => $verification->grade,
                    'posteAffectation' => $verification->posteAffectation,
                    'telephone' => $verification->telephone,
                    'unite' => $verification->unite,
                    'dateNaissance' => $verification->dateNaissance ? $verification->dateNaissance->format('Y-m-d') : null,
                    'statut' => $verification->statut,
                    'notes' => $verification->notes,
                    'chefPosteId' => $verification->chefPosteId,
                    'statutCompte' => $verification->statutCompte,
                    'photo' => $verification->photo ? (strlen($verification->photo) > 50 ? substr($verification->photo, 0, 50) . '...' : $verification->photo) : null,
                ]);
            }
            
            // Log pour confirmer la création
            Log::info('Enregistrement militaire créé avec succès', [
                'militaire_id' => $militaire->id,
                'user_id' => $militaire->user_id,
                'matricule' => $militaire->matricule,
                'grade' => $militaire->grade,
                'posteAffectation' => $militaire->posteAffectation,
                'telephone' => $militaire->telephone,
                'unite' => $militaire->unite,
                'dateNaissance' => $militaire->dateNaissance ? $militaire->dateNaissance->format('Y-m-d') : null,
                'statut' => $militaire->statut,
                'notes' => $militaire->notes,
                'chefPosteId' => $militaire->chefPosteId,
                'statutCompte' => $militaire->statutCompte,
                'photo' => $militaire->photo ? (strlen($militaire->photo) > 50 ? substr($militaire->photo, 0, 50) . '...' : $militaire->photo) : null,
            ]);
        } catch (\Exception $e) {
            // Logger l'erreur détaillée
            $errorMessage = $e->getMessage();
            Log::error('Impossible de créer l\'enregistrement militaire', [
                'user_id' => $user->id,
                'matricule' => $matricule,
                'error' => $errorMessage,
                'trace' => $e->getTraceAsString(),
                'request_data' => [
                    'nom' => $request->input('nom'),
                    'prenom' => $request->input('prenom'),
                    'grade' => $request->input('grade'),
                    'posteAffectation' => $request->input('posteAffectation'),
                    'telephone' => $request->input('telephone'),
                    'unite' => $request->input('unite'),
                    'dateNaissance' => $request->input('dateNaissance'),
                    'statut' => $request->input('statut'),
                    'notes' => $request->input('notes'),
                    'chefPosteId' => $request->input('chefPosteId'),
                ],
            ]);
            
            // Si c'est une erreur de contrainte de clé étrangère ou de taille, essayer de créer sans le champ problématique
            if (strpos($errorMessage, 'foreign key constraint') !== false || strpos($errorMessage, 'Data too long') !== false) {
                try {
                    // Préparer chefPosteId pour le retry
                    $retryChefPosteId = null;
                    if (strpos($errorMessage, 'chefPosteId') === false && $request->input('chefPosteId')) {
                        // Si ce n'est pas un problème de chefPosteId, vérifier s'il existe
                        $chefPosteIdValue = $request->input('chefPosteId');
                        if ($chefPosteIdValue !== null && $chefPosteIdValue !== '') {
                            $chefPosteIdValue = (int) $chefPosteIdValue;
                            if ($chefPosteIdValue > 0 && User::where('id', $chefPosteIdValue)->exists()) {
                                $retryChefPosteId = $chefPosteIdValue;
                            }
                        }
                    }
                    
                    // Préparer dateNaissance pour le retry
                    $retryDateNaissance = $request->input('dateNaissance');
                    if ($retryDateNaissance === '' || $retryDateNaissance === null) {
                        $retryDateNaissance = null;
                    } elseif (is_string($retryDateNaissance)) {
                        try {
                            $retryDateNaissance = Carbon::parse($retryDateNaissance)->format('Y-m-d');
                        } catch (\Exception $e) {
                            $retryDateNaissance = null;
                        }
                    }
                    
                    // Préparer photo pour le retry - mettre à null si c'est un problème de taille
                    $retryPhoto = null;
                    if (strpos($errorMessage, 'photo') === false && $request->input('photo')) {
                        // Si ce n'est pas un problème de photo, essayer de la sauvegarder
                        $photoData = $request->input('photo');
                        // Si la photo est en base64 et fait moins de 5MB, essayer de la sauvegarder
                        if (strlen($photoData) < 5000000) {
                            $retryPhoto = $photoData;
                        }
                    }
                    
                    // Réessayer avec tous les champs, en gérant les problèmes identifiés
                    $retryData = [
                        'user_id' => $user->id,
                        'matricule' => $matricule,
                        'nom' => $request->input('nom') ?? '',
                        'prenom' => $request->input('prenom') ?? '',
                        'grade' => $request->input('grade') ?? null,
                        'photo' => $retryPhoto,
                        'unite' => $request->input('unite') ?? null,
                        'dateNaissance' => $retryDateNaissance,
                        'telephone' => $request->input('telephone') ?? null,
                        'posteAffectation' => $request->input('posteAffectation') ?? null,
                        'chefPosteId' => $retryChefPosteId,
                        'statutCompte' => $request->input('statutCompte') ?? 'actif',
                        'statut' => $request->input('statut') ?? null,
                        'notes' => $request->input('notes') ?? null,
                    ];
                    
                    $militaire = Militaire::create($retryData);
                    $militaire->refresh();
                    
                    Log::info('Enregistrement militaire créé après retry', [
                        'militaire_id' => $militaire->id,
                        'user_id' => $user->id,
                        'grade' => $militaire->grade,
                        'photo' => $militaire->photo ? 'présente' : 'null',
                        'unite' => $militaire->unite,
                        'dateNaissance' => $militaire->dateNaissance,
                        'telephone' => $militaire->telephone,
                        'posteAffectation' => $militaire->posteAffectation,
                        'chefPosteId' => $militaire->chefPosteId,
                        'statutCompte' => $militaire->statutCompte,
                        'statut' => $militaire->statut,
                        'notes' => $militaire->notes,
                    ]);
                } catch (\Exception $retryException) {
                    Log::error('Échec du retry de création militaire', [
                        'user_id' => $user->id,
                        'error' => $retryException->getMessage(),
                        'trace' => $retryException->getTraceAsString(),
                    ]);
                    $creationError = $retryException;
                }
            } else {
                // Si ce n'est pas une erreur de contrainte, stocker l'erreur
                $creationError = $e;
            }
        }

        // Vérifier que le militaire a bien été créé
        if (!$militaire) {
            // Recharger depuis la base de données pour être sûr
            $militaire = Militaire::where('user_id', $user->id)->first();
        }
        
        // Si le militaire n'existe toujours pas, c'est un problème critique
        if (!$militaire) {
            $errorDetails = [];
            
            // Vérifier s'il y a un conflit de matricule
            $existingMatricule = Militaire::where('matricule', $matricule)->first();
            if ($existingMatricule) {
                $errorDetails[] = "Le matricule '$matricule' est déjà utilisé";
                Log::error('CRITIQUE: Conflit de matricule', [
                    'user_id' => $user->id,
                    'matricule' => $matricule,
                    'existing_militaire_id' => $existingMatricule->id,
                    'existing_user_id' => $existingMatricule->user_id,
                ]);
            }
            
            // Vérifier s'il y a un conflit de user_id
            $existingUserId = Militaire::where('user_id', $user->id)->first();
            if ($existingUserId) {
                $errorDetails[] = "Un militaire existe déjà pour cet utilisateur";
                Log::error('CRITIQUE: Conflit de user_id (mais non trouvé précédemment)', [
                    'user_id' => $user->id,
                    'matricule' => $matricule,
                    'existing_militaire_id' => $existingUserId->id,
                ]);
            }
            
            // Vérifier chefPosteId
            $chefPosteIdInput = $request->input('chefPosteId');
            if ($chefPosteIdInput) {
                $chefPosteExists = User::where('id', $chefPosteIdInput)->exists();
                if (!$chefPosteExists) {
                    $errorDetails[] = "Le chef de poste (ID: $chefPosteIdInput) n'existe pas";
                }
            }
            
            // Construire le message d'erreur
            $errorMessage = 'La création du profil militaire a échoué';
            if (!empty($errorDetails)) {
                $errorMessage .= ': ' . implode(', ', $errorDetails);
            } elseif ($creationError) {
                $errorMessage .= ': ' . $creationError->getMessage();
            }
            
            Log::error('CRITIQUE: Le militaire n\'a pas été créé', [
                'user_id' => $user->id,
                'matricule' => $matricule,
                'chefPosteId' => $chefPosteIdInput,
                'chefPosteId_exists' => $chefPosteIdInput ? User::where('id', $chefPosteIdInput)->exists() : false,
                'creation_error' => $creationError ? $creationError->getMessage() : null,
                'error_details' => $errorDetails,
            ]);
            
            // Supprimer l'utilisateur créé pour éviter une incohérence
            try {
                $user->delete();
                Log::info('Utilisateur supprimé car le militaire n\'a pas pu être créé', [
                    'user_id' => $user->id,
                ]);
            } catch (\Exception $deleteException) {
                Log::error('Impossible de supprimer l\'utilisateur après échec de création militaire', [
                    'user_id' => $user->id,
                    'error' => $deleteException->getMessage(),
                ]);
            }
            
            return response()->json([
                'message' => 'Erreur lors de la création du compte militaire. ' . ($errorMessage !== 'La création du profil militaire a échoué' ? $errorMessage : 'Veuillez réessayer.'),
                'success' => false,
                'error' => $errorMessage,
                'details' => $errorDetails,
            ], 500);
        }

        // Si le militaire est aussi chef de poste, créer le compte chef de poste
        // LOGIQUE SIMPLIFIÉE : Si posteChef est présent, créer le chef de poste
        $chefPosteCreated = null;
        
        // Récupérer posteChef de plusieurs façons pour être sûr
        // D'abord depuis input() qui fonctionne pour form-data et JSON
        $posteChef = $request->input('posteChef');
        
        // Si posteChef est null ou vide, essayer depuis le JSON brut
        if (($posteChef === null || $posteChef === '' || (is_string($posteChef) && trim($posteChef) === ''))) {
            $rawInput = $request->getContent();
            if ($rawInput) {
                $jsonData = json_decode($rawInput, true);
                if (isset($jsonData['posteChef']) && $jsonData['posteChef'] !== null && $jsonData['posteChef'] !== '') {
                    $posteChef = $jsonData['posteChef'];
                    Log::info('posteChef récupéré depuis JSON brut', [
                        'posteChef' => $posteChef,
                        'posteChef_type' => gettype($posteChef),
                    ]);
                }
            }
            
            // Essayer aussi depuis all()
            $allInputs = $request->all();
            if (isset($allInputs['posteChef']) && $allInputs['posteChef'] !== null && $allInputs['posteChef'] !== '') {
                $posteChef = $allInputs['posteChef'];
                Log::info('posteChef récupéré depuis all()', [
                    'posteChef' => $posteChef,
                    'posteChef_type' => gettype($posteChef),
                ]);
            }
        }
        
        // Normaliser posteChef : convertir en string et trim
        $posteChefTrimmed = '';
        if ($posteChef !== null && $posteChef !== '') {
            $posteChefTrimmed = trim((string)$posteChef);
        }
        
        // Log détaillé pour voir ce qui est reçu
        Log::info('Récupération posteChef - détail', [
            'posteChef_from_input' => $request->input('posteChef'),
            'posteChef_from_all' => $request->all()['posteChef'] ?? 'NOT_IN_ALL',
            'posteChef_final' => $posteChef,
            'posteChef_trimmed' => $posteChefTrimmed,
            'request_method' => $request->method(),
            'content_type' => $request->header('Content-Type'),
            'is_json' => $request->isJson(),
        ]);
        
        // Log pour déboguer
        Log::info('Vérification création chef de poste - début', [
            'posteChef_raw' => $posteChef,
            'posteChef_type' => gettype($posteChef),
            'posteChef_trimmed' => $posteChefTrimmed,
            'posteChef_empty' => empty($posteChefTrimmed),
            'estChefPoste' => $estChefPoste,
            'estChefPoste_type' => gettype($estChefPoste),
            'user_id' => $user->id,
            'all_inputs' => array_keys($request->all()),
            'has_posteChef_in_input' => $request->has('posteChef'),
            'all_inputs_posteChef' => $request->all()['posteChef'] ?? 'NOT_FOUND',
            'request_all' => $request->all(), // Log complet pour voir toutes les données
        ]);
        
        // Condition simple : créer si estChefPoste est true ET posteChef est présent ET non vide
        $shouldCreateChefPoste = $estChefPoste && !empty($posteChefTrimmed);
        
        Log::info('Évaluation shouldCreateChefPoste', [
            'estChefPoste' => $estChefPoste,
            'estChefPoste_bool' => (bool)$estChefPoste,
            'posteChefTrimmed' => $posteChefTrimmed,
            'posteChefTrimmed_length' => strlen($posteChefTrimmed),
            'empty_posteChefTrimmed' => empty($posteChefTrimmed),
            'shouldCreateChefPoste' => $shouldCreateChefPoste,
        ]);
        
        // Logique alternative : si estChefPoste est true, on doit créer même si posteChef est vide (mais on préfère qu'il soit rempli)
        // Pour l'instant, on exige que posteChef soit rempli
        if (!$shouldCreateChefPoste && $estChefPoste) {
            Log::warning('estChefPoste est true mais posteChef est vide', [
                'estChefPoste' => $estChefPoste,
                'posteChef' => $posteChef,
                'posteChefTrimmed' => $posteChefTrimmed,
                'posteChefTrimmed_length' => strlen($posteChefTrimmed),
            ]);
        }
        
        Log::info('Décision création chef de poste', [
            'shouldCreateChefPoste' => $shouldCreateChefPoste,
            'posteChefTrimmed' => $posteChefTrimmed,
            'posteChef' => $posteChef,
            'posteChef_empty' => empty($posteChefTrimmed),
            'estChefPoste' => $estChefPoste,
            'estChefPoste_type' => gettype($estChefPoste),
        ]);
        
        if ($shouldCreateChefPoste) {
            Log::info('=== DÉBUT CRÉATION CHEF DE POSTE ===', [
                'user_id' => $user->id,
                'matricule' => $matricule,
                'posteChefTrimmed' => $posteChefTrimmed,
            ]);
            try {
                // Vérifier si un chef de poste existe déjà pour cet utilisateur
                $existingChefPoste = ChefPoste::where('user_id', $user->id)->first();
                
                if ($existingChefPoste) {
                    $chefPosteCreated = $existingChefPoste;
                    Log::info('Chef de poste existant récupéré', [
                        'chef_poste_id' => $existingChefPoste->id,
                        'user_id' => $user->id,
                    ]);
                } else {
                    // Préparer les données
                    $dateAffectationChef = $request->input('dateAffectationChef');
                    $dateAffectation = $dateAffectationChef 
                        ? Carbon::parse($dateAffectationChef)->format('Y-m-d') 
                        : Carbon::now()->format('Y-m-d');
                    
                    $chefDateNaissance = null;
                    if ($request->input('dateNaissance')) {
                        try {
                            $chefDateNaissance = Carbon::parse($request->input('dateNaissance'))->format('Y-m-d');
                        } catch (\Exception $e) {
                            // Ignorer si la date est invalide
                        }
                    }
                    
                    $telephoneChef = $request->input('telephone');
                    if ($telephoneChef === '' || $telephoneChef === null) {
                        $telephoneChef = null;
                    }
                    
                    // Créer l'enregistrement chef de poste
                    // IMPORTANT: S'assurer que posteChefTrimmed n'est pas vide
                    if (empty($posteChefTrimmed)) {
                        Log::error('posteChefTrimmed est vide lors de la création du ChefPoste', [
                            'posteChef' => $posteChef,
                            'posteChefTrimmed' => $posteChefTrimmed,
                            'estChefPoste' => $estChefPoste,
                        ]);
                        throw new \Exception('Le poste à diriger (posteChef) est requis pour créer un chef de poste');
                    }
                    
                    $chefPosteData = [
                        'user_id' => $user->id,
                        'matricule' => $matricule,
                        'nom' => $request->input('nom'),
                        'prenom' => $request->input('prenom'),
                        'genre' => null,
                        'dateNaissance' => $chefDateNaissance,
                        'telephone' => $telephoneChef,
                        'poste' => $posteChefTrimmed, // Utiliser posteChefTrimmed qui est garanti non vide
                        'typePoste' => null,
                        'dateAffectation' => $dateAffectation,
                        'quartTravail' => null,
                        'email' => $email,
                        'statutCompte' => $request->input('statutCompte') ?? 'actif',
                    ];
                    
                    // Log pour vérifier que poste est bien dans les données
                    Log::info('chefPosteData préparé', [
                        'poste' => $chefPosteData['poste'],
                        'poste_not_empty' => !empty($chefPosteData['poste']),
                        'poste_length' => strlen($chefPosteData['poste']),
                    ]);
                    
                    Log::info('Création du chef de poste', [
                        'user_id' => $user->id,
                        'matricule' => $matricule,
                        'poste' => $posteChef,
                        'chefPosteData' => array_map(function($value) {
                            if (is_string($value) && strlen($value) > 100) {
                                return substr($value, 0, 100) . '... (tronqué)';
                            }
                            return $value;
                        }, $chefPosteData),
                    ]);
                    
                    // Vérifier d'abord si un chef de poste avec ce matricule existe déjà
                    $existingByMatricule = ChefPoste::where('matricule', $matricule)->first();
                    if ($existingByMatricule) {
                        Log::warning('Un chef de poste avec ce matricule existe déjà', [
                            'matricule' => $matricule,
                            'existing_id' => $existingByMatricule->id,
                            'existing_user_id' => $existingByMatricule->user_id,
                        ]);
                        // Utiliser l'existant si c'est le même user_id, sinon créer un nouveau avec un matricule différent
                        if ($existingByMatricule->user_id === $user->id) {
                            $chefPosteCreated = $existingByMatricule;
                            Log::info('Chef de poste existant récupéré par matricule', [
                                'chef_poste_id' => $chefPosteCreated->id,
                            ]);
                        } else {
                            throw new \Exception("Un chef de poste avec le matricule {$matricule} existe déjà pour un autre utilisateur");
                        }
                    } else {
                        // Créer le chef de poste
                        Log::info('Tentative de création du chef de poste', [
                            'chefPosteData' => $chefPosteData,
                            'user_id' => $user->id,
                            'matricule' => $matricule,
                        ]);
                        
                        try {
                            // Log avant création pour vérifier les données
                            Log::info('Données avant création ChefPoste', [
                                'chefPosteData' => $chefPosteData,
                                'poste_value' => $chefPosteData['poste'] ?? 'NOT_SET',
                                'poste_type' => isset($chefPosteData['poste']) ? gettype($chefPosteData['poste']) : 'NOT_SET',
                                'poste_empty' => isset($chefPosteData['poste']) ? empty($chefPosteData['poste']) : 'NOT_SET',
                            ]);
                            
                            $chefPosteCreated = ChefPoste::create($chefPosteData);
                            
                            // Vérifier que le poste a bien été sauvegardé
                            $chefPosteCreated->refresh();
                            
                            Log::info('Chef de poste créé (après refresh)', [
                                'chef_poste_id' => $chefPosteCreated->id ?? null,
                                'user_id' => $chefPosteCreated->user_id ?? null,
                                'poste' => $chefPosteCreated->poste ?? 'NOT_SET',
                                'poste_saved' => !empty($chefPosteCreated->poste),
                            ]);
                            
                            // Vérifier que la création a réussi
                            if (!$chefPosteCreated || !$chefPosteCreated->id) {
                                throw new \Exception('La création du chef de poste a échoué : aucun ID retourné');
                            }
                            
                            // Recharger pour s'assurer d'avoir toutes les données
                            $chefPosteCreated->refresh();
                            
                            Log::info('Chef de poste rechargé après refresh', [
                                'chef_poste_id' => $chefPosteCreated->id,
                                'user_id' => $chefPosteCreated->user_id,
                                'matricule' => $chefPosteCreated->matricule,
                                'poste' => $chefPosteCreated->poste,
                            ]);
                            
                            // Vérifier à nouveau après le refresh
                            $verificationChefPoste = ChefPoste::find($chefPosteCreated->id);
                            if (!$verificationChefPoste) {
                                throw new \Exception('Le chef de poste créé n\'a pas pu être retrouvé après création');
                            }
                            
                            Log::info('Chef de poste créé avec succès - Vérification OK', [
                                'chef_poste_id' => $chefPosteCreated->id,
                                'user_id' => $chefPosteCreated->user_id,
                                'poste' => $chefPosteCreated->poste,
                                'matricule' => $chefPosteCreated->matricule,
                                'nom' => $chefPosteCreated->nom,
                                'prenom' => $chefPosteCreated->prenom,
                                'dateAffectation' => $chefPosteCreated->dateAffectation ? (is_string($chefPosteCreated->dateAffectation) ? $chefPosteCreated->dateAffectation : $chefPosteCreated->dateAffectation->format('Y-m-d')) : null,
                                'statutCompte' => $chefPosteCreated->statutCompte,
                                'verification_ok' => $verificationChefPoste !== null,
                            ]);
                        } catch (\Illuminate\Database\QueryException $qe) {
                            // Capturer les erreurs SQL spécifiques (contraintes, etc.)
                            Log::error('Erreur SQL lors de la création du chef de poste', [
                                'error' => $qe->getMessage(),
                                'sql_state' => $qe->getCode(),
                                'sql' => $qe->getSql(),
                                'bindings' => $qe->getBindings(),
                                'chefPosteData' => $chefPosteData,
                            ]);
                            throw $qe; // Re-lancer pour être capturé par le catch externe
                        } catch (\Exception $createException) {
                            Log::error('Erreur générale lors de la création du chef de poste', [
                                'error' => $createException->getMessage(),
                                'trace' => $createException->getTraceAsString(),
                                'chefPosteData' => $chefPosteData,
                            ]);
                            throw $createException; // Re-lancer pour être capturé par le catch externe
                        }
                    }
                }
            } catch (\Exception $e) {
                Log::error('Erreur lors de la création du chef de poste', [
                    'user_id' => $user->id,
                    'matricule' => $matricule,
                    'posteChef' => $posteChef,
                    'posteChefTrimmed' => $posteChefTrimmed,
                    'error' => $e->getMessage(),
                    'error_code' => $e->getCode(),
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                    'trace' => $e->getTraceAsString(),
                ]);
                // Ne pas mettre à null si on a réussi à créer avant l'erreur
                // Mais en général, si on arrive ici, c'est qu'il y a eu une erreur
                $chefPosteCreated = null;
            }
        } else {
            Log::warning('Création chef de poste non déclenchée', [
                'shouldCreateChefPoste' => $shouldCreateChefPoste,
                'posteChef' => $posteChef,
                'posteChefTrimmed' => $posteChefTrimmed,
                'estChefPoste' => $estChefPoste,
            ]);
        }
        
        // Log final pour vérifier l'état de $chefPosteCreated
        Log::info('État final de chefPosteCreated', [
            'chefPosteCreated' => $chefPosteCreated ? [
                'id' => $chefPosteCreated->id,
                'user_id' => $chefPosteCreated->user_id,
                'poste' => $chefPosteCreated->poste,
                'matricule' => $chefPosteCreated->matricule,
            ] : null,
            'posteChef' => $request->input('posteChef'),
            'user_id' => $user->id,
        ]);
        
        // Vérification supplémentaire : si posteChef était présent mais chefPosteCreated est null, logger un avertissement
        if ($posteChef && !$chefPosteCreated) {
            Log::warning('posteChef était présent mais chefPosteCreated est null', [
                'user_id' => $user->id,
                'matricule' => $matricule,
                'posteChef' => $posteChef,
            ]);
        }

        // Créer les gardes si une liste de gardes est fournie
        $gardesCreated = [];
        $gardes = $request->input('gardes', []);
        
        if (is_array($gardes) && count($gardes) > 0 && $militaire) {
            Log::info('=== DÉBUT CRÉATION GARDES LORS DE LA CRÉATION MILITAIRE ===', [
                'user_id' => $user->id,
                'militaire_id' => $militaire->id,
                'nombre_gardes' => count($gardes),
            ]);
            
            foreach ($gardes as $index => $gardeData) {
                try {
                    $posteId = $gardeData['posteId'] ?? null;
                    $dateGarde = $gardeData['dateGarde'] ?? null;
                    $heureDebut = $gardeData['heureDebut'] ?? null;
                    $heureFin = $gardeData['heureFin'] ?? null;
                    
                    if (!$posteId || !$dateGarde || !$heureDebut || !$heureFin) {
                        Log::warning('Garde incomplète ignorée', [
                            'index' => $index,
                            'garde_data' => $gardeData,
                        ]);
                        continue;
                    }
                    
                    // Vérifier que l'heure de fin est après l'heure de début
                    if ($heureFin <= $heureDebut) {
                        Log::warning('Garde ignorée : heure de fin doit être après heure de début', [
                            'index' => $index,
                            'heureDebut' => $heureDebut,
                            'heureFin' => $heureFin,
                        ]);
                        continue;
                    }
                    
                    // Vérifier si le militaire peut être affecté à cette garde (pas de chevauchement)
                    $canAssign = Garde::canAssignGarde($user->id, $dateGarde, $heureDebut, $heureFin);
                    
                    if (!$canAssign['canAssign']) {
                        Log::warning('Impossible de créer la garde : chevauchement détecté', [
                            'index' => $index,
                            'message' => $canAssign['message'],
                            'user_id' => $user->id,
                            'dateGarde' => $dateGarde,
                            'heureDebut' => $heureDebut,
                            'heureFin' => $heureFin,
                        ]);
                        continue;
                    }
                    
                    // Normaliser les heures pour la base de données (HH:MM:SS)
                    $heureDebutNormalisee = strlen($heureDebut) === 5 ? $heureDebut . ':00' : $heureDebut;
                    $heureFinNormalisee = strlen($heureFin) === 5 ? $heureFin . ':00' : $heureFin;
                    $heurePrevueNormalisee = isset($gardeData['heurePrevue']) && $gardeData['heurePrevue']
                        ? (strlen($gardeData['heurePrevue']) === 5 ? $gardeData['heurePrevue'] . ':00' : $gardeData['heurePrevue'])
                        : null;
                    
                    // Créer la garde
                    $gardeCreated = Garde::create([
                        'militaireId' => $user->id,
                        'posteId' => $posteId,
                        'dateGarde' => $dateGarde,
                        'heureDebut' => $heureDebutNormalisee,
                        'heureFin' => $heureFinNormalisee,
                        'fonctionJour' => $gardeData['fonctionJour'] ?? null,
                        'heurePrevue' => $heurePrevueNormalisee,
                        'statut' => $gardeData['statut'] ?? 'Prévu',
                        'commentaire' => $gardeData['commentaire'] ?? null,
                    ]);
                    
                    $gardesCreated[] = $gardeCreated;
                    
                    // Créer automatiquement une notification pour le militaire
                    try {
                        $gardeCreated->load('poste');
                        $posteNom = $gardeCreated->poste ? $gardeCreated->poste->nom : 'Poste non défini';
                        $dateGardeFormatted = Carbon::parse($dateGarde)->format('d/m/Y');
                        $heureDebutFormatted = strlen($heureDebut) === 5 ? $heureDebut : substr($heureDebut, 0, 5);
                        $heureFinFormatted = strlen($heureFin) === 5 ? $heureFin : substr($heureFin, 0, 5);
                        
                        $notification = Notification::create([
                            'militaireId' => $user->id,
                            'gardeId' => $gardeCreated->id,
                            'type' => 'Rappel',
                            'title' => 'Nouvelle garde affectée',
                            'message' => "Vous avez été affecté(e) à une garde au poste {$posteNom} le {$dateGardeFormatted} de {$heureDebutFormatted} à {$heureFinFormatted}.",
                            'seen' => false,
                        ]);
                        
                        // Envoyer l'email de notification
                        $this->sendNotificationEmail($notification);
                        
                        Log::info('Notification créée automatiquement pour la garde', [
                            'garde_id' => $gardeCreated->id,
                            'militaire_id' => $user->id,
                        ]);
                    } catch (\Exception $e) {
                        // Ne pas faire échouer la création de la garde si la notification échoue
                        Log::error('Erreur lors de la création automatique de la notification', [
                            'garde_id' => $gardeCreated->id,
                            'militaire_id' => $user->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                    
                    Log::info('Garde créée avec succès', [
                        'garde_id' => $gardeCreated->id,
                        'militaire_id' => $user->id,
                        'poste_id' => $posteId,
                        'dateGarde' => $dateGarde,
                    ]);
                } catch (\Exception $e) {
                    Log::error('Erreur lors de la création d\'une garde', [
                        'index' => $index,
                        'user_id' => $user->id,
                        'error' => $e->getMessage(),
                        'trace' => $e->getTraceAsString(),
                        'garde_data' => $gardeData,
                    ]);
                    // Continuer avec les autres gardes même si une échoue
                }
            }
            
            Log::info('=== FIN CRÉATION GARDES ===', [
                'user_id' => $user->id,
                'gardes_crees' => count($gardesCreated),
                'gardes_total' => count($gardes),
            ]);
        }

        event(new Registered($user));

        // Envoyer l'email avec les identifiants via Notification
        $emailSent = false;
        $emailError = null;
        try {
            // Envoyer la notification au militaire
            $user->notify(new CompteMilitaireCreeNotification($matricule, $password));
            $emailSent = true;
            Log::info('Email de création de compte militaire envoyé avec succès via Notification', [
                'user_id' => $user->id,
                'email' => $email,
                'matricule' => $matricule,
            ]);
        } catch (\Exception $e) {
            // Logger l'erreur mais ne pas faire échouer la création du compte
            $emailError = $e->getMessage();
            Log::error('Erreur lors de l\'envoi de l\'email de création de compte militaire', [
                'user_id' => $user->id,
                'email' => $email,
                'matricule' => $matricule,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'mail_config' => [
                    'mailer' => config('mail.default'),
                    'host' => config('mail.mailers.smtp.host'),
                    'port' => config('mail.mailers.smtp.port'),
                ],
            ]);
            
            // Si le driver est 'log', informer l'utilisateur
            if (config('mail.default') === 'log') {
                Log::warning('Le driver mail est configuré sur "log". Les emails ne sont pas envoyés réellement. Voir CONFIGURATION_EMAIL.md pour configurer l\'envoi d\'emails.');
            }
        }

        // Préparer la réponse avec TOUS les champs du militaire, même s'ils sont null
        // Toujours utiliser les données de l'enregistrement militaire si créé, sinon utiliser les données de la requête
        if ($militaire) {
            // Recharger pour s'assurer d'avoir les dernières données
            $militaire->refresh();
            
            $responseData = [
                'id' => $user->id,
                'matricule' => $militaire->matricule ?? $matricule,
                'nom' => $militaire->nom ?? $request->input('nom'),
                'prenom' => $militaire->prenom ?? $request->input('prenom'),
                'email' => $user->email,
                'grade' => $militaire->grade,
                'posteAffectation' => $militaire->posteAffectation,
                'telephone' => $militaire->telephone,
                'statutCompte' => $militaire->statutCompte ?? 'actif',
                'statut' => $militaire->statut,
                'unite' => $militaire->unite,
                'dateNaissance' => $militaire->dateNaissance ? $militaire->dateNaissance->format('Y-m-d') : null,
                'photo' => $militaire->photo,
                'notes' => $militaire->notes,
                'chefPosteId' => $militaire->chefPosteId,
            ];
        } else {
            // Fallback : utiliser les données de la requête si l'enregistrement militaire n'a pas été créé
            $responseData = [
                'id' => $user->id,
                'matricule' => $matricule,
                'nom' => $request->input('nom'),
                'prenom' => $request->input('prenom'),
                'email' => $user->email,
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
            ];
        }

        // Construire le message de succès
        if ($emailSent) {
            $message = 'Compte militaire créé avec succès. Les identifiants ont été envoyés par email.';
        } else {
            $message = 'Compte militaire créé avec succès.';
            if ($emailError) {
                // Ne pas exposer l'erreur technique à l'utilisateur, mais logger
                $message .= ' Note: L\'envoi de l\'email a échoué. Veuillez vérifier la configuration email (voir CONFIGURATION_EMAIL.md).';
            } else {
                $message .= ' Note: L\'email n\'a pas pu être envoyé.';
            }
        }
        
        if ($chefPosteCreated) {
            $message .= ' Le compte chef de poste a également été créé pour le poste "' . $request->input('posteChef') . '".';
        }
        if (count($gardesCreated) > 0) {
            $message .= ' ' . count($gardesCreated) . ' garde(s) ont été affectée(s) avec succès.';
        }
        
        // Construire la réponse pour posteChef (nouvelle structure)
        // IMPORTANT: Toujours retourner un objet posteChef, même si aucun chef de poste n'est créé
        $posteChefResponse = [
            'id' => null,
            'estChefPoste' => false,
            'poste' => '',
            'posteId' => null,
            'dateAffectation' => '',
        ];
        
        // Log avant construction de la réponse
        Log::info('Construction de la réponse posteChef', [
            'chefPosteCreated_exists' => $chefPosteCreated !== null,
            'chefPosteCreated_id' => $chefPosteCreated ? $chefPosteCreated->id : null,
            'chefPosteCreated_user_id' => $chefPosteCreated ? $chefPosteCreated->user_id : null,
            'chefPosteCreated_poste' => $chefPosteCreated ? $chefPosteCreated->poste : null,
            'posteChef' => $request->input('posteChef'),
            'posteChefTrimmed' => $posteChefTrimmed,
            'estChefPoste' => $estChefPoste,
        ]);
        
        // Si un chef de poste a été créé, remplir les valeurs
        if ($chefPosteCreated && $estChefPoste) {
            try {
                // Récupérer l'ID du poste à partir de son nom
                $posteId = null;
                if ($posteChefTrimmed) {
                    $poste = Poste::where('nom', $posteChefTrimmed)->first();
                    if ($poste) {
                        $posteId = $poste->id;
                    } else {
                        Log::warning('Poste non trouvé par nom', [
                            'poste_nom' => $posteChefTrimmed,
                        ]);
                    }
                }
                
                // Construire la réponse avec la nouvelle structure
                $posteChefResponse = [
                    'id' => $user->id, // ID du militaire (user_id)
                    'estChefPoste' => true,
                    'poste' => $chefPosteCreated->poste ?? $posteChefTrimmed,
                    'posteId' => $posteId,
                    'dateAffectation' => ($chefPosteCreated->dateAffectation ?? null) 
                        ? (is_string($chefPosteCreated->dateAffectation) 
                            ? $chefPosteCreated->dateAffectation 
                            : $chefPosteCreated->dateAffectation->format('Y-m-d')) 
                        : ($request->input('dateAffectationChef') ?? ''),
                ];
                
                Log::info('posteChefResponse construit avec succès', [
                    'posteChefResponse' => $posteChefResponse,
                ]);
            } catch (\Exception $e) {
                Log::error('Erreur lors de la construction de posteChefResponse', [
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString(),
                    'chefPosteCreated' => $chefPosteCreated ? [
                        'id' => $chefPosteCreated->id ?? 'N/A',
                        'user_id' => $chefPosteCreated->user_id ?? 'N/A',
                        'poste' => $chefPosteCreated->poste ?? 'N/A',
                    ] : null,
                ]);
                // Essayer de construire une réponse minimale en cas d'erreur
                try {
                    $posteChefResponse = [
                        'id' => $user->id, // ID du militaire (user_id)
                        'estChefPoste' => true,
                        'poste' => $chefPosteCreated->poste ?? $posteChefTrimmed ?? '',
                        'posteId' => null,
                        'dateAffectation' => $request->input('dateAffectationChef') ?? '',
                    ];
                } catch (\Exception $e2) {
                    Log::error('Impossible de construire même une réponse minimale', [
                        'error' => $e2->getMessage(),
                    ]);
                    // Garder les valeurs par défaut
                }
            }
        } else {
            // Aucun chef de poste créé : utiliser les valeurs par défaut
            // Mais on peut quand même mettre l'ID du militaire si estChefPoste était true
            if ($estChefPoste) {
                $posteChefResponse['id'] = $user->id;
                $posteChefResponse['estChefPoste'] = true;
                $posteChefResponse['poste'] = $posteChefTrimmed ?? '';
                $posteChefResponse['dateAffectation'] = $request->input('dateAffectationChef') ?? '';
            }
            
            Log::info('posteChefResponse avec valeurs par défaut', [
                'chefPosteCreated_exists' => $chefPosteCreated !== null,
                'estChefPoste' => $estChefPoste,
                'posteChef' => $request->input('posteChef'),
                'posteChefTrimmed' => $posteChefTrimmed,
                'posteChefResponse' => $posteChefResponse,
            ]);
        }
        
        // Vérification finale : si posteChef était présent mais chefPosteCreated est null, c'est un problème
        if ($posteChef && !$chefPosteCreated) {
            Log::error('PROBLÈME: posteChef était présent mais chefPosteCreated est null', [
                'user_id' => $user->id,
                'matricule' => $matricule,
                'posteChef' => $posteChef,
                'estChefPoste' => $estChefPoste,
                'shouldCreateChefPoste' => $shouldCreateChefPoste,
            ]);
        }
        
        // Préparer la liste des gardes créées pour la réponse
        $gardesResponse = [];
        if (count($gardesCreated) > 0) {
            foreach ($gardesCreated as $garde) {
                // Recharger avec les relations pour avoir les détails du poste
                $garde->load(['poste']);
                
                $gardesResponse[] = [
                    'id' => $garde->id,
                    'militaireId' => $garde->militaireId,
                    'posteId' => $garde->posteId,
                    'poste' => $garde->poste ? [
                        'id' => $garde->poste->id,
                        'nom' => $garde->poste->nom,
                        'codePoste' => $garde->poste->codePoste,
                    ] : null,
                    'dateGarde' => $garde->dateGarde ? (is_string($garde->dateGarde) ? $garde->dateGarde : $garde->dateGarde->format('Y-m-d')) : null,
                    'heureDebut' => $garde->heureDebut ? (is_string($garde->heureDebut) ? substr($garde->heureDebut, 0, 5) : Carbon::parse($garde->heureDebut)->format('H:i')) : null,
                    'heureFin' => $garde->heureFin ? (is_string($garde->heureFin) ? substr($garde->heureFin, 0, 5) : Carbon::parse($garde->heureFin)->format('H:i')) : null,
                    'fonctionJour' => $garde->fonctionJour,
                    'heurePrevue' => $garde->heurePrevue ? (is_string($garde->heurePrevue) ? substr($garde->heurePrevue, 0, 5) : Carbon::parse($garde->heurePrevue)->format('H:i')) : null,
                    'statut' => $garde->statut,
                    'commentaire' => $garde->commentaire,
                ];
            }
        }
        
        // Log final avant la réponse avec tous les détails
        Log::info('Réponse finale avant envoi', [
            'posteChefResponse' => $posteChefResponse,
            'chefPosteCreated' => $chefPosteCreated ? [
                'id' => $chefPosteCreated->id,
                'user_id' => $chefPosteCreated->user_id,
                'poste' => $chefPosteCreated->poste,
                'matricule' => $chefPosteCreated->matricule,
            ] : null,
            'posteChef_input' => $request->input('posteChef'),
            'estChefPoste' => $estChefPoste,
            'shouldCreateChefPoste' => $shouldCreateChefPoste,
            'gardes_crees' => count($gardesCreated),
            'gardes_response' => $gardesResponse,
        ]);
        
        return response()->json([
            'message' => $message,
            'success' => true,
            'user' => $responseData,
            'posteChef' => $posteChefResponse,
            'gardes' => $gardesResponse,
            // Le mot de passe n'est plus retourné dans la réponse pour des raisons de sécurité
        ], 201);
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
                Log::warning('Impossible d\'envoyer l\'email de notification : destinataire ou email introuvable', [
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

            Log::info('Email de notification envoyé avec succès', [
                'notification_id' => $notification->id,
                'recipient_email' => $recipientEmail,
                'type' => $notification->type,
            ]);
        } catch (\Exception $e) {
            // Log l'erreur mais ne pas faire échouer la création de la notification
            Log::error('Erreur lors de l\'envoi de l\'email de notification', [
                'notification_id' => $notification->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
        }
    }
}

