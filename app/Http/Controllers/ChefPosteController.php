<?php

namespace App\Http\Controllers;

use App\Models\ChefPoste;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChefPosteController extends Controller
{
    /**
     * Récupère la liste de tous les chefs de poste avec pagination
     * Cette API retourne uniquement les militaires qui sont chefs de poste (estChefPoste: true)
     */
    public function index(Request $request): JsonResponse
    {
        // Paramètres de pagination
        $perPage = (int) $request->get('per_page', 100);
        $page = (int) $request->get('page', 1);
        
        try {
            // Récupérer uniquement les chefs de poste qui ont un user avec le rôle 'chef_poste'
            $query = ChefPoste::query()
                ->whereHas('user', function ($q) {
                    $q->where('role', 'chef_poste');
                });
            
            // Appliquer les filtres si nécessaire
            if ($request->has('statutCompte')) {
                $query->where('statutCompte', $request->get('statutCompte'));
            }
            
            if ($request->has('poste')) {
                $query->where('poste', 'like', '%' . $request->get('poste') . '%');
            }
            
            // Paginer les résultats
            $chefsPostes = $query->orderBy('created_at', 'desc')
                ->paginate($perPage, ['*'], 'page', $page);
            
            // Formater les données pour la réponse
            $data = $chefsPostes->items();
            $formattedData = array_map(function ($chefPoste) {
                return [
                    'id' => $chefPoste->id,
                    'matricule' => $chefPoste->matricule,
                    'nom' => $chefPoste->nom,
                    'prenom' => $chefPoste->prenom,
                    'genre' => $chefPoste->genre,
                    'dateNaissance' => $chefPoste->dateNaissance ? $chefPoste->dateNaissance->format('Y-m-d') : null,
                    'telephone' => $chefPoste->telephone,
                    'poste' => $chefPoste->poste,
                    'typePoste' => $chefPoste->typePoste,
                    'dateAffectation' => $chefPoste->dateAffectation ? $chefPoste->dateAffectation->format('Y-m-d') : null,
                    'quartTravail' => $chefPoste->quartTravail,
                    'email' => $chefPoste->email,
                    'statutCompte' => $chefPoste->statutCompte,
                    'user_id' => $chefPoste->user_id,
                ];
            }, $data);
            
            return response()->json([
                'data' => $formattedData,
                'message' => 'Liste des chefs de poste récupérée avec succès',
                'pagination' => [
                    'current_page' => $chefsPostes->currentPage(),
                    'per_page' => $chefsPostes->perPage(),
                    'total' => $chefsPostes->total(),
                    'last_page' => $chefsPostes->lastPage(),
                ],
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Erreur lors de la récupération des chefs de poste', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            
            return response()->json([
                'data' => [],
                'message' => 'Erreur lors de la récupération des chefs de poste',
                'error' => $e->getMessage(),
                'pagination' => [
                    'current_page' => 1,
                    'per_page' => $perPage,
                    'total' => 0,
                    'last_page' => 1,
                ],
            ], 500);
        }
    }
    
    /**
     * Récupère un chef de poste par son ID
     */
    public function show(int $id): JsonResponse
    {
        try {
            // Récupérer uniquement si l'utilisateur associé a le rôle 'chef_poste'
            $chefPoste = ChefPoste::where('id', $id)
                ->whereHas('user', function ($q) {
                    $q->where('role', 'chef_poste');
                })
                ->first();
            
            if (!$chefPoste) {
                return response()->json([
                    'message' => 'Chef de poste non trouvé',
                ], 404);
            }
            
            return response()->json([
                'data' => [
                    'id' => $chefPoste->id,
                    'matricule' => $chefPoste->matricule,
                    'nom' => $chefPoste->nom,
                    'prenom' => $chefPoste->prenom,
                    'genre' => $chefPoste->genre,
                    'dateNaissance' => $chefPoste->dateNaissance ? $chefPoste->dateNaissance->format('Y-m-d') : null,
                    'telephone' => $chefPoste->telephone,
                    'poste' => $chefPoste->poste,
                    'typePoste' => $chefPoste->typePoste,
                    'dateAffectation' => $chefPoste->dateAffectation ? $chefPoste->dateAffectation->format('Y-m-d') : null,
                    'quartTravail' => $chefPoste->quartTravail,
                    'email' => $chefPoste->email,
                    'statutCompte' => $chefPoste->statutCompte,
                    'user_id' => $chefPoste->user_id,
                ],
                'message' => 'Chef de poste récupéré avec succès',
            ], 200);
        } catch (\Exception $e) {
            \Log::error('Erreur lors de la récupération du chef de poste', [
                'id' => $id,
                'error' => $e->getMessage(),
            ]);
            
            return response()->json([
                'message' => 'Erreur lors de la récupération du chef de poste',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}

