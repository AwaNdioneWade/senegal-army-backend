<?php

namespace App\Http\Controllers;

use App\Models\Poste;
use App\Models\User;
use App\Models\ChefPoste;
use App\Models\AffectationPoste;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PosteController extends Controller
{
    /**
     * Récupère la liste de tous les postes
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = (int) $request->get('per_page', 100);
        $page = (int) $request->get('page', 1);

        $query = Poste::with('chefPoste')
            ->orderBy('id', 'desc');

        // Filtrer par statut si fourni
        if ($request->has('statut')) {
            $query->where('statut', $request->get('statut'));
        }

        $postes = $query->paginate($perPage, ['*'], 'page', $page);

        $postesData = $postes->map(function ($poste) {
            return [
                'id' => $poste->id,
                'nom' => $poste->nom,
                'codePoste' => $poste->codePoste,
                'description' => $poste->description,
                'unite' => $poste->unite,
                'type' => $poste->type,
                'gradeMinimalRequis' => $poste->gradeMinimalRequis,
                'statut' => $poste->statut,
                'chefPosteId' => $poste->chefPosteId,
            ];
        });

        return response()->json([
            'data' => $postesData,
            'message' => 'Liste des postes récupérée avec succès',
            'pagination' => [
                'current_page' => $postes->currentPage(),
                'per_page' => $postes->perPage(),
                'total' => $postes->total(),
                'last_page' => $postes->lastPage(),
            ],
        ], 200);
    }

    /**
     * Récupère un poste par son ID
     */
    public function show(int $id): JsonResponse
    {
        $poste = Poste::with(['chefPoste', 'affectations.militaire'])->find($id);

        if (!$poste) {
            return response()->json([
                'message' => 'Poste non trouvé',
            ], 404);
        }

        $posteData = [
            'id' => $poste->id,
            'nom' => $poste->nom,
            'codePoste' => $poste->codePoste,
            'description' => $poste->description,
            'unite' => $poste->unite,
            'type' => $poste->type,
            'gradeMinimalRequis' => $poste->gradeMinimalRequis,
            'statut' => $poste->statut,
            'chefPosteId' => $poste->chefPosteId,
        ];

        return response()->json([
            'data' => $posteData,
            'message' => 'Poste récupéré avec succès',
        ], 200);
    }

    /**
     * Crée un nouveau poste
     */
    public function store(Request $request): JsonResponse
    {
        // Log des données reçues pour déboguer
        Log::info('Création de poste - Données reçues', [
            'all_inputs' => $request->all(),
            'affectations' => $request->input('affectations'),
            'affectations_type' => gettype($request->input('affectations')),
            'affectations_count' => is_array($request->input('affectations')) ? count($request->input('affectations')) : 0,
        ]);
        
        try {
            $request->validate([
            'nom' => ['required', 'string', 'max:255'],
            'codePoste' => ['nullable', 'string', 'max:255', 'unique:postes,codePoste'],
            'description' => ['nullable', 'string'],
            'unite' => ['nullable', 'string', 'max:255'],
            'type' => ['required', 'string', 'in:monovalent,polyvalent'],
            'gradeMinimalRequis' => ['nullable', 'string', 'max:255'],
            'statut' => ['nullable', 'string', 'in:actif,inactif'],
            'chefPosteId' => ['nullable', 'integer'],
            'affectations' => ['nullable', 'array'],
            'affectations.*.militaireId' => ['required', 'integer', 'exists:militaires,user_id'],
            'affectations.*.dateDebut' => ['required', 'date'],
            'affectations.*.statutAffectation' => ['nullable', 'string', 'in:en cours,terminée,suspendue'],
        ], [
            'nom.required' => 'Le champ nom est obligatoire.',
            'nom.string' => 'Le nom doit être une chaîne de caractères.',
            'nom.max' => 'Le nom ne peut pas dépasser 255 caractères.',
            'codePoste.unique' => 'Ce code poste est déjà utilisé.',
            'type.required' => 'Le champ type est obligatoire.',
            'type.in' => 'Le type doit être "monovalent" ou "polyvalent".',
            'statut.in' => 'Le statut doit être "actif" ou "inactif".',
            'affectations.*.militaireId.exists' => 'Le militaire sélectionné n\'existe pas dans la base de données.',
            'affectations.*.militaireId.required' => 'L\'identifiant du militaire est obligatoire pour chaque affectation.',
            'affectations.*.dateDebut.required' => 'La date de début est obligatoire pour chaque affectation.',
            'affectations.*.dateDebut.date' => 'La date de début doit être une date valide.',
        ]);
        } catch (ValidationException $e) {
            Log::error('Erreur de validation lors de la création du poste', [
                'errors' => $e->errors(),
                'affectations' => $request->input('affectations'),
            ]);
            throw $e;
        }

        // Générer un codePoste si non fourni
        $codePoste = $request->input('codePoste');
        if (!$codePoste) {
            $lastPoste = Poste::orderBy('id', 'desc')->first();
            $nextNum = $lastPoste ? ((int) preg_replace('/[^0-9]/', '', $lastPoste->codePoste ?? '0')) + 1 : 1;
            $codePoste = 'PST-' . str_pad((string) $nextNum, 3, '0', STR_PAD_LEFT);
            
            // Vérifier l'unicité
            while (Poste::where('codePoste', $codePoste)->exists()) {
                $nextNum++;
                $codePoste = 'PST-' . str_pad((string) $nextNum, 3, '0', STR_PAD_LEFT);
            }
        }

        // Convertir chefPosteId : accepter soit l'ID du chef de poste, soit le user_id
        $chefPosteId = null;
        $chefPosteIdInput = $request->input('chefPosteId');
        if ($chefPosteIdInput !== null && $chefPosteIdInput !== '') {
            $chefPosteIdValue = (int) $chefPosteIdInput;
            if ($chefPosteIdValue > 0) {
                // D'abord, vérifier si c'est un user_id valide (chef de poste)
                $user = User::where('id', $chefPosteIdValue)
                    ->where('role', 'chef_poste')
                    ->first();
                
                if ($user) {
                    $chefPosteId = $user->id;
                        } else {
                        // Sinon, vérifier si c'est un ID de la table chefs_postes
                        $chefPoste = ChefPoste::find($chefPosteIdValue);
                    if ($chefPoste && $chefPoste->user_id) {
                        // Vérifier que l'utilisateur associé a bien le rôle chef_poste
                        $user = User::where('id', $chefPoste->user_id)
                            ->where('role', 'chef_poste')
                            ->first();
                        if ($user) {
                            $chefPosteId = $chefPoste->user_id;
                            Log::info('chefPosteId converti depuis ID chef de poste vers user_id', [
                                'chef_poste_id' => $chefPosteIdValue,
                                'user_id' => $chefPosteId,
                            ]);
                        } else {
                            Log::warning('chefPosteId fourni n\'a pas d\'utilisateur valide avec le rôle chef_poste', [
                                'chefPosteId' => $chefPosteIdValue,
                            ]);
                        }
                    } else {
                        Log::warning('chefPosteId fourni n\'existe ni dans users ni dans chefs_postes', [
                            'chefPosteId' => $chefPosteIdValue,
                        ]);
                    }
                }
            }
        }

        // Créer le poste dans une transaction pour gérer les affectations
        DB::beginTransaction();
        try {
            $poste = Poste::create([
                'nom' => $request->input('nom'),
                'codePoste' => $codePoste,
                'description' => $request->input('description'),
                'unite' => $request->input('unite'),
                'type' => $request->input('type'),
                'gradeMinimalRequis' => $request->input('gradeMinimalRequis'),
                'statut' => $request->input('statut', 'actif'),
                'chefPosteId' => $chefPosteId,
            ]);

            // Créer les affectations si elles sont fournies
            $affectations = $request->input('affectations', []);
            $affectationsCreees = [];
            
            Log::info('Traitement des affectations', [
                'affectations_received' => $affectations,
                'affectations_count' => is_array($affectations) ? count($affectations) : 0,
                'is_empty' => empty($affectations),
            ]);
            
            if (!empty($affectations) && is_array($affectations)) {
                Log::info('Début de la création des affectations', [
                    'count' => count($affectations),
                ]);
                
                foreach ($affectations as $index => $affectationData) {
                    Log::info('Traitement affectation ' . ($index + 1), [
                        'affectation_data' => $affectationData,
                        'militaireId' => $affectationData['militaireId'] ?? null,
                        'dateDebut' => $affectationData['dateDebut'] ?? null,
                        'statutAffectation' => $affectationData['statutAffectation'] ?? null,
                    ]);
                    // Vérifier que le militaire n'a pas déjà une affectation active
                    $affectationActive = AffectationPoste::where('militaireId', $affectationData['militaireId'])
                        ->where('statutAffectation', 'en cours')
                        ->first();
                    
                    if ($affectationActive) {
                        DB::rollBack();
                        return response()->json([
                            'message' => 'Le militaire avec l\'ID ' . $affectationData['militaireId'] . ' a déjà une affectation active. Clôturez d\'abord son affectation actuelle.',
                        ], 422);
                    }
                    
                    try {
                        $affectation = AffectationPoste::create([
                            'posteId' => $poste->id,
                            'militaireId' => $affectationData['militaireId'],
                            'dateDebut' => $affectationData['dateDebut'],
                            'dateFin' => $affectationData['dateFin'] ?? null,
                            'statutAffectation' => $affectationData['statutAffectation'] ?? 'en cours',
                        ]);
                        
                        Log::info('Affectation créée avec succès', [
                            'affectation_id' => $affectation->id,
                            'posteId' => $affectation->posteId,
                            'militaireId' => $affectation->militaireId,
                        ]);
                        
                        $affectationsCreees[] = $affectation;
                    } catch (\Exception $affectationException) {
                        Log::error('Erreur lors de la création d\'une affectation', [
                            'affectation_data' => $affectationData,
                            'error' => $affectationException->getMessage(),
                            'trace' => $affectationException->getTraceAsString(),
                        ]);
                        // Re-lancer l'exception pour être capturée par le catch externe
                        throw $affectationException;
                    }
                }
            }

            DB::commit();

            Log::info('Poste créé avec succès', [
                'poste_id' => $poste->id,
                'nom' => $poste->nom,
                'codePoste' => $poste->codePoste,
                'affectations_count' => count($affectationsCreees),
                'affectations_ids' => array_map(function($a) { return $a->id; }, $affectationsCreees),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Erreur lors de la création du poste', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw $e;
        }

        $posteData = [
            'id' => $poste->id,
            'nom' => $poste->nom,
            'codePoste' => $poste->codePoste,
            'description' => $poste->description,
            'unite' => $poste->unite,
            'type' => $poste->type,
            'gradeMinimalRequis' => $poste->gradeMinimalRequis,
            'statut' => $poste->statut,
            'chefPosteId' => $poste->chefPosteId,
        ];
        
        // Inclure les affectations créées dans la réponse
        if (!empty($affectationsCreees)) {
            $posteData['affectations'] = array_map(function($aff) {
                return [
                    'id' => $aff->id,
                    'posteId' => $aff->posteId,
                    'militaireId' => $aff->militaireId,
                    'dateDebut' => $aff->dateDebut->format('Y-m-d'),
                    'dateFin' => $aff->dateFin ? $aff->dateFin->format('Y-m-d') : null,
                    'statutAffectation' => $aff->statutAffectation,
                ];
            }, $affectationsCreees);
        }

        return response()->json([
            'message' => 'Poste créé avec succès',
            'data' => $posteData,
        ], 201);
    }

    /**
     * Met à jour un poste
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $poste = Poste::find($id);

        if (!$poste) {
            return response()->json([
                'message' => 'Poste non trouvé',
            ], 404);
        }

        $request->validate([
            'nom' => ['sometimes', 'required', 'string', 'max:255'],
            'codePoste' => ['nullable', 'string', 'max:255', 'unique:postes,codePoste,' . $id],
            'description' => ['nullable', 'string'],
            'unite' => ['nullable', 'string', 'max:255'],
            'type' => ['sometimes', 'required', 'string', 'in:monovalent,polyvalent'],
            'gradeMinimalRequis' => ['nullable', 'string', 'max:255'],
            'statut' => ['nullable', 'string', 'in:actif,inactif'],
            'chefPosteId' => ['nullable', 'integer'],
        ], [
            'nom.required' => 'Le champ nom est obligatoire.',
            'nom.string' => 'Le nom doit être une chaîne de caractères.',
            'nom.max' => 'Le nom ne peut pas dépasser 255 caractères.',
            'codePoste.unique' => 'Ce code poste est déjà utilisé.',
            'type.required' => 'Le champ type est obligatoire.',
            'type.in' => 'Le type doit être "monovalent" ou "polyvalent".',
            'statut.in' => 'Le statut doit être "actif" ou "inactif".',
        ]);

        $updateData = [];
        if ($request->has('nom')) {
            $updateData['nom'] = $request->input('nom');
        }
        if ($request->has('codePoste')) {
            $updateData['codePoste'] = $request->input('codePoste');
        }
        if ($request->has('description')) {
            $updateData['description'] = $request->input('description');
        }
        if ($request->has('unite')) {
            $updateData['unite'] = $request->input('unite');
        }
        if ($request->has('type')) {
            $updateData['type'] = $request->input('type');
        }
        if ($request->has('gradeMinimalRequis')) {
            $updateData['gradeMinimalRequis'] = $request->input('gradeMinimalRequis');
        }
        if ($request->has('statut')) {
            $updateData['statut'] = $request->input('statut');
        }
        if ($request->has('chefPosteId')) {
            // Convertir chefPosteId : accepter soit l'ID du chef de poste, soit le user_id
            $chefPosteId = null;
            $chefPosteIdInput = $request->input('chefPosteId');
            if ($chefPosteIdInput !== null && $chefPosteIdInput !== '') {
                $chefPosteIdValue = (int) $chefPosteIdInput;
                if ($chefPosteIdValue > 0) {
                    // D'abord, vérifier si c'est un user_id valide (chef de poste)
                    $user = User::where('id', $chefPosteIdValue)
                        ->where('role', 'chef_poste')
                        ->first();
                    
                    if ($user) {
                        $chefPosteId = $user->id;
                    } else {
                        // Sinon, vérifier si c'est un ID de la table chefs_postes
                        $chefPoste = ChefPoste::find($chefPosteIdValue);
                        if ($chefPoste && $chefPoste->user_id) {
                            // Vérifier que l'utilisateur associé a bien le rôle chef_poste
                            $user = User::where('id', $chefPoste->user_id)
                                ->where('role', 'chef_poste')
                                ->first();
                            if ($user) {
                                $chefPosteId = $chefPoste->user_id;
                                Log::info('chefPosteId converti depuis ID chef de poste vers user_id', [
                                    'chef_poste_id' => $chefPosteIdValue,
                                    'user_id' => $chefPosteId,
                                ]);
                            } else {
                                Log::warning('chefPosteId fourni n\'a pas d\'utilisateur valide avec le rôle chef_poste', [
                                    'chefPosteId' => $chefPosteIdValue,
                                ]);
                            }
                        } else {
                            Log::warning('chefPosteId fourni n\'existe ni dans users ni dans chefs_postes', [
                                'chefPosteId' => $chefPosteIdValue,
                            ]);
                        }
                    }
                }
            }
            $updateData['chefPosteId'] = $chefPosteId;
        }

        $poste->update($updateData);
        $poste->refresh();

        $posteData = [
            'id' => $poste->id,
            'nom' => $poste->nom,
            'codePoste' => $poste->codePoste,
            'description' => $poste->description,
            'unite' => $poste->unite,
            'type' => $poste->type,
            'gradeMinimalRequis' => $poste->gradeMinimalRequis,
            'statut' => $poste->statut,
            'chefPosteId' => $poste->chefPosteId,
        ];

        return response()->json([
            'message' => 'Poste mis à jour avec succès',
            'data' => $posteData,
        ], 200);
    }

    /**
     * Supprime un poste
     */
    public function destroy(int $id): JsonResponse
    {
        $poste = Poste::find($id);

        if (!$poste) {
            return response()->json([
                'message' => 'Poste non trouvé',
            ], 404);
        }

        // Vérifier s'il y a des affectations actives (si vous avez une table affectations)
        // Pour l'instant, on vérifie juste s'il y a un chef de poste assigné
        if ($poste->chefPosteId) {
            return response()->json([
                'message' => 'Impossible de supprimer : un chef de poste est encore assigné à ce poste',
            ], 422);
        }

        $poste->delete();

        return response()->json([
            'message' => 'Poste supprimé avec succès',
        ], 200);
    }

    /**
     * Liste les affectations d'un poste
     */
    public function listAffectations(int $id): JsonResponse
    {
        $poste = Poste::find($id);

        if (!$poste) {
            return response()->json([
                'message' => 'Poste non trouvé',
            ], 404);
        }

        $affectations = AffectationPoste::with('militaire')
            ->where('posteId', $id)
            ->orderBy('dateDebut', 'desc')
            ->get();

        $affectationsData = $affectations->map(function ($affectation) {
            $militaire = $affectation->militaire;
            return [
                'id' => $affectation->id,
                'posteId' => $affectation->posteId,
                'militaireId' => $affectation->militaireId,
                'dateDebut' => $affectation->dateDebut->format('Y-m-d'),
                'dateFin' => $affectation->dateFin ? $affectation->dateFin->format('Y-m-d') : null,
                'statutAffectation' => $affectation->statutAffectation,
                'militaireNom' => $militaire ? $militaire->nom : null,
                'militairePrenom' => $militaire ? $militaire->prenom : null,
                'militaireMatricule' => $militaire ? $militaire->matricule : null,
                'militaireGrade' => $militaire ? $militaire->grade : null,
            ];
        });

        return response()->json([
            'data' => $affectationsData,
            'message' => 'Affectations récupérées avec succès',
        ], 200);
    }

    /**
     * Crée une affectation pour un poste
     */
    public function createAffectation(Request $request, int $id): JsonResponse
    {
        $poste = Poste::find($id);

        if (!$poste) {
            return response()->json([
                'message' => 'Poste non trouvé',
            ], 404);
        }

        $request->validate([
            'militaireId' => ['required', 'integer', 'exists:militaires,user_id'],
            'dateDebut' => ['required', 'date'],
            'dateFin' => ['nullable', 'date'],
            'statutAffectation' => ['nullable', 'string', 'in:en cours,terminée,suspendue'],
        ], [
            'militaireId.required' => 'Le militaire est obligatoire.',
            'militaireId.exists' => 'Le militaire sélectionné n\'existe pas.',
            'dateDebut.required' => 'La date de début est obligatoire.',
            'dateDebut.date' => 'La date de début doit être une date valide.',
        ]);

        // Vérifier que le militaire n'a pas déjà une affectation active
        $affectationActive = AffectationPoste::where('militaireId', $request->input('militaireId'))
            ->where('statutAffectation', 'en cours')
            ->first();

        if ($affectationActive) {
            return response()->json([
                'message' => 'Ce militaire a déjà une affectation active. Clôturez d\'abord son affectation actuelle.',
            ], 422);
        }

        $affectation = AffectationPoste::create([
            'posteId' => $id,
            'militaireId' => $request->input('militaireId'),
            'dateDebut' => $request->input('dateDebut'),
            'dateFin' => $request->input('dateFin'),
            'statutAffectation' => $request->input('statutAffectation', 'en cours'),
        ]);

        $affectation->load('militaire');
        $militaire = $affectation->militaire;

        $affectationData = [
            'id' => $affectation->id,
            'posteId' => $affectation->posteId,
            'militaireId' => $affectation->militaireId,
            'dateDebut' => $affectation->dateDebut->format('Y-m-d'),
            'dateFin' => $affectation->dateFin ? $affectation->dateFin->format('Y-m-d') : null,
            'statutAffectation' => $affectation->statutAffectation,
            'militaireNom' => $militaire ? $militaire->nom : null,
            'militairePrenom' => $militaire ? $militaire->prenom : null,
            'militaireMatricule' => $militaire ? $militaire->matricule : null,
            'militaireGrade' => $militaire ? $militaire->grade : null,
        ];

        return response()->json([
            'message' => 'Affectation créée avec succès',
            'data' => $affectationData,
        ], 201);
    }

    /**
     * Termine une affectation
     */
    public function terminerAffectation(int $posteId, int $affectationId): JsonResponse
    {
        $affectation = AffectationPoste::where('posteId', $posteId)
            ->where('id', $affectationId)
            ->first();

        if (!$affectation) {
            return response()->json([
                'message' => 'Affectation non trouvée',
            ], 404);
        }

        $affectation->update([
            'dateFin' => now(),
            'statutAffectation' => 'terminée',
        ]);

        return response()->json([
            'message' => 'Affectation terminée avec succès',
        ], 200);
    }
}

