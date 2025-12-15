<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class UserController extends Controller
{
    /**
     * Récupère la liste des utilisateurs avec filtrage par rôle
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = User::query();

            // Filtrer par rôle si fourni
            if ($request->has('role')) {
                $role = $request->input('role');
                $query->where('role', $role);
            }

            // Pagination
            $perPage = $request->input('per_page', 15);
            $perPage = min(max(1, (int)$perPage), 100); // Limiter entre 1 et 100

            $users = $query->orderBy('created_at', 'desc')
                ->paginate($perPage);

            return response()->json([
                'data' => $users->items(),
                'message' => 'Liste des utilisateurs récupérée avec succès',
                'pagination' => [
                    'current_page' => $users->currentPage(),
                    'per_page' => $users->perPage(),
                    'total' => $users->total(),
                    'last_page' => $users->lastPage(),
                ],
            ], 200);
        } catch (\Exception $e) {
            Log::error('Erreur lors de la récupération des utilisateurs', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'message' => 'Erreur lors de la récupération des utilisateurs',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Récupère un utilisateur par son ID
     */
    public function show(int $id): JsonResponse
    {
        try {
            $user = User::find($id);

            if (!$user) {
                return response()->json([
                    'message' => 'Utilisateur non trouvé',
                ], 404);
            }

            return response()->json([
                'data' => $user,
                'message' => 'Utilisateur récupéré avec succès',
            ], 200);
        } catch (\Exception $e) {
            Log::error('Erreur lors de la récupération de l\'utilisateur', [
                'id' => $id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'message' => 'Erreur lors de la récupération de l\'utilisateur',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}

