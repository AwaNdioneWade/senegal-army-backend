<?php

namespace App\Http\Controllers;

use App\Models\Garde;
use App\Models\Militaire;
use App\Models\ChefPoste;
use App\Models\User;
use App\Models\CommentaireGarde;
use App\Models\Notification;
use App\Mail\NotificationEmail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class GardeController extends Controller
{
    /**
     * Récupère la liste de toutes les gardes avec pagination
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = (int) $request->get('per_page', 100);
        $page = (int) $request->get('page', 1);

        try {
            $query = Garde::with(['militaire', 'poste', 'remplaceParMilitaire']);

            // Filtres optionnels
            if ($request->has('militaireId')) {
                $query->where('militaireId', $request->get('militaireId'));
            }

            if ($request->has('dateGarde')) {
                $query->where('dateGarde', $request->get('dateGarde'));
            }

            if ($request->has('statut')) {
                $query->where('statut', $request->get('statut'));
            }

            $gardes = $query->orderBy('dateGarde', 'desc')
                ->orderBy('heureDebut', 'desc')
                ->paginate($perPage, ['*'], 'page', $page);

            $data = $gardes->items();
            $formattedData = array_map(function ($garde) {
                // Récupérer le chef de poste du poste
                $chefPosteNom = null;
                $chefPosteId = null;
                if ($garde->poste && $garde->poste->chefPosteId) {
                    try {
                        $chefPoste = \App\Models\ChefPoste::where('user_id', $garde->poste->chefPosteId)->first();
                        if ($chefPoste) {
                            $chefPosteNom = trim($chefPoste->nom . ' ' . $chefPoste->prenom);
                            $chefPosteId = $chefPoste->user_id;
                        } else {
                            // Fallback : chercher dans users
                            $user = \App\Models\User::find($garde->poste->chefPosteId);
                            if ($user) {
                                $nameParts = explode(' ', $user->name, 2);
                                $chefPosteNom = trim(($nameParts[1] ?? '') . ' ' . ($nameParts[0] ?? ''));
                                $chefPosteId = $user->id;
                            }
                        }
                    } catch (\Exception $e) {
                        Log::warning('Erreur lors de la récupération du chef de poste', [
                            'poste_id' => $garde->poste->id,
                            'chefPosteId' => $garde->poste->chefPosteId,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
                
                return [
                    'id' => $garde->id,
                    'militaireId' => $garde->militaireId,
                    'militaireMatricule' => $garde->militaire ? $garde->militaire->matricule : null,
                    'militaireNom' => $garde->militaire ? $garde->militaire->nom : null,
                    'militairePrenom' => $garde->militaire ? $garde->militaire->prenom : null,
                    'militaireGrade' => $garde->militaire ? $garde->militaire->grade : null,
                    'militaire' => $garde->militaire ? [
                        'id' => $garde->militaire->user_id ?? $garde->militaire->id,
                        'matricule' => $garde->militaire->matricule,
                        'nom' => $garde->militaire->nom,
                        'prenom' => $garde->militaire->prenom,
                        'grade' => $garde->militaire->grade,
                    ] : null,
                    'posteId' => $garde->posteId,
                    'posteNom' => $garde->poste ? $garde->poste->nom : null,
                    'poste' => $garde->poste ? [
                        'id' => $garde->poste->id,
                        'nom' => $garde->poste->nom,
                        'codePoste' => $garde->poste->codePoste,
                        'type' => $garde->poste->type,
                    ] : null,
                    'chefPosteId' => $chefPosteId,
                    'chefPosteNom' => $chefPosteNom,
                    'dateGarde' => $garde->dateGarde->format('Y-m-d'),
                    'heureDebut' => $this->formatTime($garde->getRawOriginal('heureDebut')),
                    'heureFin' => $this->formatTime($garde->getRawOriginal('heureFin')),
                    'heureDebutEffective' => $this->formatTime($garde->getRawOriginal('heureArrivee')), // heureArrivee = heure début effective
                    'heureFinEffective' => $this->formatTime($garde->getRawOriginal('heureFinEffective')),
                    'fonctionJour' => $garde->fonctionJour,
                    'heurePrevue' => $this->formatTime($garde->getRawOriginal('heurePrevue')),
                    'heureArrivee' => $this->formatTime($garde->getRawOriginal('heureArrivee')),
                    'statut' => $garde->statut,
                    'commentaire' => $garde->commentaire,
                    'remarques' => $garde->commentaire, // Alias pour compatibilité frontend
                    'remplacePar' => $garde->remplacePar,
                    'remplaceParMilitaire' => $garde->remplaceParMilitaire ? [
                        'id' => $garde->remplaceParMilitaire->user_id ?? $garde->remplaceParMilitaire->id,
                        'matricule' => $garde->remplaceParMilitaire->matricule,
                        'nom' => $garde->remplaceParMilitaire->nom,
                        'prenom' => $garde->remplaceParMilitaire->prenom,
                    ] : null,
                    // Champs du rapport
                    'etatGarde' => $garde->etatGarde,
                    'observations' => $garde->observations,
                    'signalementIncident' => $garde->signalementIncident ?? false,
                    'heureSoumissionRapport' => $garde->heureSoumissionRapport 
                        ? (is_string($garde->heureSoumissionRapport) 
                            ? $garde->heureSoumissionRapport 
                            : $garde->heureSoumissionRapport->format('Y-m-d H:i:s'))
                        : null,
                ];
            }, $data);

            return response()->json([
                'data' => $formattedData,
                'message' => 'Liste des gardes récupérée avec succès',
                'pagination' => [
                    'current_page' => $gardes->currentPage(),
                    'per_page' => $gardes->perPage(),
                    'total' => $gardes->total(),
                    'last_page' => $gardes->lastPage(),
                ],
            ], 200);
        } catch (\Exception $e) {
            Log::error('Erreur lors de la récupération des gardes', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'data' => [],
                'message' => 'Erreur lors de la récupération des gardes',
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
     * Récupère une garde par son ID
     */
    public function show(int $id): JsonResponse
    {
        try {
            $garde = Garde::with(['militaire', 'poste', 'remplaceParMilitaire', 'commentaires.user'])->find($id);

            if (!$garde) {
                return response()->json([
                    'message' => 'Garde non trouvée',
                ], 404);
            }

            // Récupérer le chef de poste du poste
            $chefPosteNom = null;
            $chefPosteId = null;
            if ($garde->poste && $garde->poste->chefPosteId) {
                try {
                    $chefPoste = ChefPoste::where('user_id', $garde->poste->chefPosteId)->first();
                    if ($chefPoste) {
                        $chefPosteNom = trim($chefPoste->nom . ' ' . $chefPoste->prenom);
                        $chefPosteId = $chefPoste->user_id;
                    } else {
                        // Fallback : chercher dans users
                        $user = User::find($garde->poste->chefPosteId);
                        if ($user) {
                            $nameParts = explode(' ', $user->name, 2);
                            $chefPosteNom = trim(($nameParts[1] ?? '') . ' ' . ($nameParts[0] ?? ''));
                            $chefPosteId = $user->id;
                        }
                    }
                } catch (\Exception $e) {
                    Log::warning('Erreur lors de la récupération du chef de poste', [
                        'poste_id' => $garde->poste->id,
                        'chefPosteId' => $garde->poste->chefPosteId,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            return response()->json([
                'data' => [
                    'id' => $garde->id,
                    'militaireId' => $garde->militaireId,
                    'militaireMatricule' => $garde->militaire ? $garde->militaire->matricule : null,
                    'militaireNom' => $garde->militaire ? $garde->militaire->nom : null,
                    'militairePrenom' => $garde->militaire ? $garde->militaire->prenom : null,
                    'militaireGrade' => $garde->militaire ? $garde->militaire->grade : null,
                    'militaire' => $garde->militaire ? [
                        'id' => $garde->militaire->user_id ?? $garde->militaire->id,
                        'matricule' => $garde->militaire->matricule,
                        'nom' => $garde->militaire->nom,
                        'prenom' => $garde->militaire->prenom,
                        'grade' => $garde->militaire->grade,
                    ] : null,
                    'posteId' => $garde->posteId,
                    'posteNom' => $garde->poste ? $garde->poste->nom : null,
                    'poste' => $garde->poste ? [
                        'id' => $garde->poste->id,
                        'nom' => $garde->poste->nom,
                        'codePoste' => $garde->poste->codePoste,
                        'type' => $garde->poste->type,
                    ] : null,
                    'chefPosteId' => $chefPosteId,
                    'chefPosteNom' => $chefPosteNom,
                    'dateGarde' => $garde->dateGarde->format('Y-m-d'),
                    'heureDebut' => $this->formatTime($garde->getRawOriginal('heureDebut')),
                    'heureFin' => $this->formatTime($garde->getRawOriginal('heureFin')),
                    'heureDebutEffective' => $this->formatTime($garde->getRawOriginal('heureArrivee')),
                    'heureFinEffective' => null,
                    'fonctionJour' => $garde->fonctionJour,
                    'heurePrevue' => $this->formatTime($garde->getRawOriginal('heurePrevue')),
                    'heureArrivee' => $this->formatTime($garde->getRawOriginal('heureArrivee')),
                    'statut' => $garde->statut,
                    'commentaire' => $garde->commentaire,
                    'remarques' => $garde->commentaire,
                    'remplacePar' => $garde->remplacePar,
                    'remplaceParMilitaire' => $garde->remplaceParMilitaire ? [
                        'id' => $garde->remplaceParMilitaire->user_id ?? $garde->remplaceParMilitaire->id,
                        'matricule' => $garde->remplaceParMilitaire->matricule,
                        'nom' => $garde->remplaceParMilitaire->nom,
                        'prenom' => $garde->remplaceParMilitaire->prenom,
                    ] : null,
                    'commentaires' => $garde->commentaires ? $garde->commentaires->map(function ($commentaire) {
                        return [
                            'id' => $commentaire->id,
                            'gardeId' => $commentaire->gardeId,
                            'userId' => $commentaire->userId,
                            'commentaire' => $commentaire->commentaire,
                            'createdAt' => $commentaire->created_at->format('Y-m-d H:i:s'),
                            'updatedAt' => $commentaire->updated_at->format('Y-m-d H:i:s'),
                            'user' => $commentaire->user ? [
                                'id' => $commentaire->user->id,
                                'name' => $commentaire->user->name,
                                'email' => $commentaire->user->email,
                            ] : null,
                        ];
                    })->toArray() : [],
                ],
                'message' => 'Garde récupérée avec succès',
            ], 200);
        } catch (\Exception $e) {
            Log::error('Erreur lors de la récupération de la garde', [
                'id' => $id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'Erreur lors de la récupération de la garde',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Crée une nouvelle garde
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'militaireId' => ['required', 'integer', 'exists:militaires,user_id'],
                'posteId' => ['required', 'integer', 'exists:postes,id'],
                'dateGarde' => ['required', 'date'],
                'heureDebut' => ['required', 'date_format:H:i'],
                'heureFin' => ['required', 'date_format:H:i'],
                'fonctionJour' => ['nullable', 'string', 'max:255'],
                'heurePrevue' => ['nullable', 'date_format:H:i'],
                'statut' => ['nullable', 'string', 'in:Prévu,Présent,En retard,Absent,Remplacé,Fin de garde validée'],
                'commentaire' => ['nullable', 'string'],
            ], [
                'militaireId.required' => 'Le militaire est obligatoire.',
                'militaireId.exists' => 'Le militaire sélectionné n\'existe pas.',
                'posteId.required' => 'Le poste est obligatoire.',
                'posteId.exists' => 'Le poste sélectionné n\'existe pas.',
                'dateGarde.required' => 'La date de la garde est obligatoire.',
                'dateGarde.date' => 'La date de la garde doit être une date valide.',
                'heureDebut.required' => 'L\'heure de début est obligatoire.',
                'heureDebut.date_format' => 'L\'heure de début doit être au format HH:MM (ex: 06:00).',
                'heureFin.required' => 'L\'heure de fin est obligatoire.',
                'heureFin.date_format' => 'L\'heure de fin doit être au format HH:MM (ex: 18:00).',
                'heurePrevue.date_format' => 'L\'heure prévue doit être au format HH:MM (ex: 06:00).',
                'statut.in' => 'Le statut doit être l\'un des suivants : Prévu, Présent, En retard, Absent, Remplacé, Fin de garde validée.',
            ]);

            $militaireId = $request->input('militaireId');
            $posteId = $request->input('posteId');
            $dateGarde = $request->input('dateGarde');
            $heureDebut = $request->input('heureDebut');
            $heureFin = $request->input('heureFin');
            
            // Normaliser les heures au format HH:MM:SS pour la base de données
            $heureDebutNormalisee = strlen($heureDebut) === 5 ? $heureDebut . ':00' : $heureDebut;
            $heureFinNormalisee = strlen($heureFin) === 5 ? $heureFin . ':00' : $heureFin;

            // Vérifier si le militaire peut être affecté (pas de chevauchement d'intervalles)
            $canAssign = Garde::canAssignGarde($militaireId, $dateGarde, $heureDebut, $heureFin);

            if (!$canAssign['canAssign']) {
                return response()->json([
                    'message' => $canAssign['message'],
                    'error' => 'Limite de gardes atteinte',
                    'existingCount' => $canAssign['existingCount'],
                ], 422);
            }

            // Vérifier que le militaire existe
            $militaire = Militaire::where('user_id', $militaireId)->first();
            if (!$militaire) {
                return response()->json([
                    'message' => 'Militaire non trouvé',
                ], 404);
            }

            // Normaliser les heures pour la base de données
            $heurePrevueNormalisee = $request->input('heurePrevue') 
                ? (strlen($request->input('heurePrevue')) === 5 ? $request->input('heurePrevue') . ':00' : $request->input('heurePrevue'))
                : null;
            
            // Créer la garde
            $garde = Garde::create([
                'militaireId' => $militaireId,
                'posteId' => $posteId,
                'dateGarde' => $dateGarde,
                'heureDebut' => $heureDebutNormalisee,
                'heureFin' => $heureFinNormalisee,
                'fonctionJour' => $request->input('fonctionJour'),
                'heurePrevue' => $heurePrevueNormalisee,
                'statut' => $request->input('statut', 'Prévu'),
                'commentaire' => $request->input('commentaire'),
            ]);

            // Recharger avec les relations
            $garde->load(['militaire', 'poste', 'remplaceParMilitaire']);

            // Créer automatiquement une notification pour le militaire
            try {
                $posteNom = $garde->poste ? $garde->poste->nom : 'Poste non défini';
                $dateGardeFormatted = \Carbon\Carbon::parse($dateGarde)->format('d/m/Y');
                $heureDebutFormatted = $this->formatTime($heureDebutNormalisee);
                
                $notification = Notification::create([
                    'militaireId' => $militaireId,
                    'gardeId' => $garde->id,
                    'type' => 'Rappel',
                    'title' => 'Nouvelle garde affectée',
                    'message' => "Vous avez été affecté(e) à une garde au poste {$posteNom} le {$dateGardeFormatted} de {$heureDebutFormatted} à {$this->formatTime($heureFinNormalisee)}.",
                    'seen' => false,
                ]);
                
                // Envoyer l'email de notification
                $this->sendNotificationEmail($notification);
                
                Log::info('Notification créée automatiquement pour la garde', [
                    'garde_id' => $garde->id,
                    'militaire_id' => $militaireId,
                ]);
            } catch (\Exception $e) {
                // Ne pas faire échouer la création de la garde si la notification échoue
                Log::error('Erreur lors de la création automatique de la notification', [
                    'garde_id' => $garde->id,
                    'militaire_id' => $militaireId,
                    'error' => $e->getMessage(),
                ]);
            }

            return response()->json([
                'data' => [
                    'id' => $garde->id,
                    'militaireId' => $garde->militaireId,
                    'militaire' => $garde->militaire ? [
                        'id' => $garde->militaire->user_id ?? $garde->militaire->id,
                        'matricule' => $garde->militaire->matricule,
                        'nom' => $garde->militaire->nom,
                        'prenom' => $garde->militaire->prenom,
                        'grade' => $garde->militaire->grade,
                    ] : null,
                    'posteId' => $garde->posteId,
                    'poste' => $garde->poste ? [
                        'id' => $garde->poste->id,
                        'nom' => $garde->poste->nom,
                        'codePoste' => $garde->poste->codePoste,
                        'type' => $garde->poste->type,
                    ] : null,
                    'dateGarde' => $garde->dateGarde->format('Y-m-d'),
                    'heureDebut' => $this->formatTime($garde->getRawOriginal('heureDebut')),
                    'heureFin' => $this->formatTime($garde->getRawOriginal('heureFin')),
                    'fonctionJour' => $garde->fonctionJour,
                    'heurePrevue' => $garde->heurePrevue ? (is_string($garde->heurePrevue) ? substr($garde->heurePrevue, 0, 5) : $garde->heurePrevue->format('H:i')) : null,
                    'statut' => $garde->statut,
                    'commentaire' => $garde->commentaire,
                ],
                'message' => 'Garde créée avec succès',
            ], 201);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Erreur de validation',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Erreur lors de la création de la garde', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request_data' => $request->all(),
            ]);

            return response()->json([
                'message' => 'Erreur lors de la création de la garde',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Met à jour une garde
     */
    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $garde = Garde::find($id);

            if (!$garde) {
                return response()->json([
                    'message' => 'Garde non trouvée',
                ], 404);
            }

            $request->validate([
                'militaireId' => ['sometimes', 'integer', 'exists:militaires,user_id'],
                'posteId' => ['sometimes', 'integer', 'exists:postes,id'],
                'dateGarde' => ['sometimes', 'date'],
                'heureDebut' => ['sometimes', 'date_format:H:i'],
                'heureFin' => ['sometimes', 'date_format:H:i'],
                'fonctionJour' => ['nullable', 'string', 'max:255'],
                'heurePrevue' => ['nullable', 'date_format:H:i'],
                'heureArrivee' => ['nullable', 'date_format:H:i'],
                'statut' => ['nullable', 'string', 'in:Prévu,Présent,En retard,Absent,Remplacé,Fin de garde validée'],
                'commentaire' => ['nullable', 'string'],
                'remplacePar' => ['nullable', 'integer', 'exists:militaires,user_id'],
            ]);

            // Si on change la date/heure ou le militaire, vérifier la contrainte
            if ($request->has('militaireId') || $request->has('dateGarde') || $request->has('heureDebut') || $request->has('heureFin')) {
                $militaireId = $request->input('militaireId', $garde->militaireId);
                $dateGarde = $request->input('dateGarde', $garde->dateGarde->format('Y-m-d'));
                
                // Récupérer les heures (nouvelles ou existantes)
                $heureDebutRaw = $request->input('heureDebut');
                if (!$heureDebutRaw) {
                    $heureDebutRaw = $garde->heureDebut 
                        ? (is_string($garde->heureDebut) ? substr($garde->heureDebut, 0, 5) : \Carbon\Carbon::parse($garde->heureDebut)->format('H:i'))
                        : null;
                }
                
                $heureFinRaw = $request->input('heureFin');
                if (!$heureFinRaw) {
                    $heureFinRaw = $garde->heureFin 
                        ? (is_string($garde->heureFin) ? substr($garde->heureFin, 0, 5) : \Carbon\Carbon::parse($garde->heureFin)->format('H:i'))
                        : null;
                }
                
                if ($heureDebutRaw && $heureFinRaw) {
                    // Vérifier les chevauchements d'intervalles
                    $canAssign = Garde::canAssignGarde($militaireId, $dateGarde, $heureDebutRaw, $heureFinRaw, $id);
                    
                    if (!$canAssign['canAssign']) {
                        return response()->json([
                            'message' => $canAssign['message'],
                            'error' => 'Chevauchement de gardes',
                            'existingCount' => $canAssign['existingCount'],
                        ], 422);
                    }
                }
            }

            // Préparer les données à mettre à jour avec normalisation des heures
            $updateData = $request->only([
                'militaireId',
                'posteId',
                'dateGarde',
                'fonctionJour',
                'statut',
                'commentaire',
                'remplacePar',
            ]);
            
            // Normaliser les heures
            if ($request->has('heureDebut')) {
                $updateData['heureDebut'] = strlen($request->input('heureDebut')) === 5 
                    ? $request->input('heureDebut') . ':00' 
                    : $request->input('heureDebut');
            }
            
            if ($request->has('heureFin')) {
                $updateData['heureFin'] = strlen($request->input('heureFin')) === 5 
                    ? $request->input('heureFin') . ':00' 
                    : $request->input('heureFin');
            }
            
            if ($request->has('heurePrevue')) {
                $updateData['heurePrevue'] = $request->input('heurePrevue')
                    ? (strlen($request->input('heurePrevue')) === 5 
                        ? $request->input('heurePrevue') . ':00' 
                        : $request->input('heurePrevue'))
                    : null;
            }
            
            if ($request->has('heureArrivee')) {
                $updateData['heureArrivee'] = $request->input('heureArrivee')
                    ? (strlen($request->input('heureArrivee')) === 5 
                        ? $request->input('heureArrivee') . ':00' 
                        : $request->input('heureArrivee'))
                    : null;
            }
            
            $garde->update($updateData);

            $garde->load(['militaire', 'poste', 'remplaceParMilitaire']);

            return response()->json([
                'data' => [
                    'id' => $garde->id,
                    'militaireId' => $garde->militaireId,
                    'militaire' => $garde->militaire ? [
                        'id' => $garde->militaire->user_id ?? $garde->militaire->id,
                        'matricule' => $garde->militaire->matricule,
                        'nom' => $garde->militaire->nom,
                        'prenom' => $garde->militaire->prenom,
                        'grade' => $garde->militaire->grade,
                    ] : null,
                    'posteId' => $garde->posteId,
                    'poste' => $garde->poste ? [
                        'id' => $garde->poste->id,
                        'nom' => $garde->poste->nom,
                        'codePoste' => $garde->poste->codePoste,
                        'type' => $garde->poste->type,
                    ] : null,
                    'dateGarde' => $garde->dateGarde->format('Y-m-d'),
                    'heureDebut' => $this->formatTime($garde->getRawOriginal('heureDebut')),
                    'heureFin' => $this->formatTime($garde->getRawOriginal('heureFin')),
                    'fonctionJour' => $garde->fonctionJour,
                    'heurePrevue' => $this->formatTime($garde->getRawOriginal('heurePrevue')),
                    'heureArrivee' => $this->formatTime($garde->getRawOriginal('heureArrivee')),
                    'statut' => $garde->statut,
                    'commentaire' => $garde->commentaire,
                    'remplacePar' => $garde->remplacePar,
                ],
                'message' => 'Garde mise à jour avec succès',
            ], 200);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Erreur de validation',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Erreur lors de la mise à jour de la garde', [
                'id' => $id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'Erreur lors de la mise à jour de la garde',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Supprime une garde
     */
    public function destroy(int $id): JsonResponse
    {
        try {
            $garde = Garde::find($id);

            if (!$garde) {
                return response()->json([
                    'message' => 'Garde non trouvée',
                ], 404);
            }

            $garde->delete();

            return response()->json([
                'message' => 'Garde supprimée avec succès',
            ], 200);
        } catch (\Exception $e) {
            Log::error('Erreur lors de la suppression de la garde', [
                'id' => $id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'Erreur lors de la suppression de la garde',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
    
    /**
     * Ajoute un commentaire à une garde
     */
    public function addCommentaire(Request $request, int $id): JsonResponse
    {
        try {
            $request->validate([
                'commentaire' => ['required', 'string', 'min:1', 'max:5000'],
            ], [
                'commentaire.required' => 'Le commentaire est obligatoire.',
                'commentaire.string' => 'Le commentaire doit être une chaîne de caractères.',
                'commentaire.min' => 'Le commentaire doit contenir au moins 1 caractère.',
                'commentaire.max' => 'Le commentaire ne peut pas dépasser 5000 caractères.',
            ]);

            $garde = Garde::find($id);

            if (!$garde) {
                return response()->json([
                    'message' => 'Garde non trouvée',
                ], 404);
            }

            $user = Auth::user();
            if (!$user) {
                return response()->json([
                    'message' => 'Utilisateur non authentifié',
                ], 401);
            }

            $commentaire = CommentaireGarde::create([
                'gardeId' => $garde->id,
                'userId' => $user->id,
                'commentaire' => $request->input('commentaire'),
            ]);

            // Recharger avec les relations
            $commentaire->load('user');

            return response()->json([
                'data' => [
                    'id' => $commentaire->id,
                    'gardeId' => $commentaire->gardeId,
                    'userId' => $commentaire->userId,
                    'commentaire' => $commentaire->commentaire,
                    'createdAt' => $commentaire->created_at->format('Y-m-d H:i:s'),
                    'updatedAt' => $commentaire->updated_at->format('Y-m-d H:i:s'),
                    'user' => $commentaire->user ? [
                        'id' => $commentaire->user->id,
                        'name' => $commentaire->user->name,
                        'email' => $commentaire->user->email,
                    ] : null,
                ],
                'message' => 'Commentaire ajouté avec succès',
            ], 201);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Erreur de validation',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Erreur lors de l\'ajout du commentaire', [
                'garde_id' => $id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'message' => 'Erreur lors de l\'ajout du commentaire',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Formate une heure depuis la base de données (TIME) vers HH:MM
     */
    private function formatTime($value): ?string
    {
        if (!$value) return null;
        
        if (is_string($value)) {
            // Si c'est déjà au format HH:MM:SS, extraire HH:MM
            return strlen($value) >= 5 ? substr($value, 0, 5) : $value;
        }
        
        // Si c'est un objet Carbon ou DateTime
        try {
            return \Carbon\Carbon::parse($value)->format('H:i');
        } catch (\Exception $e) {
            return null;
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
                Log::warning('Impossible d\'envoyer l\'email de notification : destinataire ou email introuvable', [
                    'notification_id' => $notification->id,
                    'militaireId' => $notification->militaireId,
                    'recipientId' => $notification->recipientId,
                    'recipientType' => $notification->recipientType,
                ]);
                return;
            }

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

    /**
     * Signale la fin de garde par le militaire
     */
    public function signalerFinGarde(Request $request, int $id): JsonResponse
    {
        try {
            $request->validate([
                'commentaire' => ['nullable', 'string', 'max:1000'],
                'heureFinEffective' => ['nullable', 'string', 'regex:/^([0-1][0-9]|2[0-3]):[0-5][0-9]$/'],
                'rapport' => ['nullable', 'array'],
                'rapport.etatGarde' => ['nullable', 'string', 'in:normale,incident_mineur,incident_grave'],
                'rapport.observations' => ['nullable', 'string', 'max:5000'],
                'rapport.signalementIncident' => ['nullable', 'boolean'],
            ], [
                'commentaire.string' => 'Le commentaire doit être une chaîne de caractères.',
                'commentaire.max' => 'Le commentaire ne peut pas dépasser 1000 caractères.',
                'heureFinEffective.regex' => 'L\'heure de fin effective doit être au format HH:MM.',
                'rapport.etatGarde.in' => 'L\'état de la garde doit être : normale, incident_mineur ou incident_grave.',
                'rapport.observations.max' => 'Les observations ne peuvent pas dépasser 5000 caractères.',
            ]);

            $garde = Garde::find($id);
            if (!$garde) {
                return response()->json([
                    'message' => 'Garde non trouvée',
                ], 404);
            }

            $user = Auth::user();
            if (!$user) {
                return response()->json([
                    'message' => 'Utilisateur non authentifié',
                ], 401);
            }

            // Vérifier que l'utilisateur est bien le militaire affecté à cette garde
            if ($garde->militaireId !== $user->id) {
                return response()->json([
                    'message' => 'Vous n\'êtes pas autorisé à signaler la fin de cette garde',
                ], 403);
            }

            // Mettre à jour l'heure de fin effective si fournie
            $heureFinEffective = $request->input('heureFinEffective');
            if ($heureFinEffective) {
                // Normaliser l'heure au format HH:MM:SS
                $heureFinEffective = strlen($heureFinEffective) === 5 ? $heureFinEffective . ':00' : $heureFinEffective;
                $garde->heureFinEffective = $heureFinEffective;
            } else {
                // Utiliser l'heure actuelle si non fournie
                $garde->heureFinEffective = now()->format('H:i:s');
            }

            // Traiter le rapport si fourni
            $rapport = $request->input('rapport');
            if ($rapport) {
                $garde->etatGarde = $rapport['etatGarde'] ?? 'normale';
                $garde->observations = $rapport['observations'] ?? null;
                $garde->signalementIncident = $rapport['signalementIncident'] ?? false;
                $garde->heureSoumissionRapport = now();
            }

            // Ajouter un commentaire si fourni
            if ($request->input('commentaire')) {
                CommentaireGarde::create([
                    'gardeId' => $garde->id,
                    'userId' => $user->id,
                    'commentaire' => 'Fin de garde signalée : ' . $request->input('commentaire'),
                ]);
            }

            // Créer une notification pour le chef de poste et l'admin
            $garde->load(['poste', 'militaire']);
            $posteNom = $garde->poste ? $garde->poste->nom : 'Poste non défini';
            $militaireNom = $garde->militaire ? trim($garde->militaire->nom . ' ' . $garde->militaire->prenom) : 'Militaire';
            
            $message = "Le militaire {$militaireNom} a signalé la fin de sa garde au poste {$posteNom}";
            
            // Ajouter les informations du rapport si disponible
            if ($rapport) {
                $etatLabels = [
                    'normale' => 'Normale',
                    'incident_mineur' => 'Incident mineur',
                    'incident_grave' => 'Incident grave',
                ];
                $etatLabel = $etatLabels[$rapport['etatGarde'] ?? 'normale'] ?? 'Normale';
                $message .= ". État de la garde : {$etatLabel}";
                
                if ($rapport['signalementIncident'] ?? false) {
                    $message .= ". Un incident a été signalé.";
                    if (!empty($rapport['observations'])) {
                        $message .= " Observations : " . substr($rapport['observations'], 0, 200);
                        if (strlen($rapport['observations']) > 200) {
                            $message .= "...";
                        }
                    }
                }
            }
            
            if ($request->input('commentaire')) {
                $message .= ". Commentaire : " . $request->input('commentaire');
            }

            // Notifier le chef de poste si disponible
            if ($garde->poste && $garde->poste->chefPosteId) {
                $notification = Notification::create([
                    'militaireId' => $garde->militaireId,
                    'gardeId' => $garde->id,
                    'recipientId' => $garde->poste->chefPosteId,
                    'recipientType' => 'chef_poste',
                    'type' => 'Info',
                    'title' => 'Fin de garde signalée',
                    'message' => $message,
                    'seen' => false,
                ]);
                $this->sendNotificationEmail($notification);
            }

            // Notifier l'admin
            $admin = User::where('role', 'admin')->first();
            if ($admin) {
                $notification = Notification::create([
                    'militaireId' => $garde->militaireId,
                    'gardeId' => $garde->id,
                    'recipientId' => $admin->id,
                    'recipientType' => 'admin',
                    'type' => 'Info',
                    'title' => 'Fin de garde signalée',
                    'message' => $message,
                    'seen' => false,
                ]);
                $this->sendNotificationEmail($notification);
            }

            $garde->save();

            return response()->json([
                'data' => [
                    'id' => $garde->id,
                    'heureFinEffective' => $this->formatTime($garde->heureFinEffective),
                    'statut' => $garde->statut,
                ],
                'message' => 'Fin de garde signalée avec succès',
            ], 200);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Erreur de validation',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Erreur lors du signalement de fin de garde', [
                'garde_id' => $id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'message' => 'Erreur lors du signalement de fin de garde',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Signale un imprévu (quitter la garde, urgence, etc.)
     */
    public function signalerImprevu(Request $request, int $id): JsonResponse
    {
        try {
            $request->validate([
                'type' => ['required', 'string', 'in:quitter,urgence,probleme,autre'],
                'commentaire' => ['required', 'string', 'min:10', 'max:1000'],
            ], [
                'type.required' => 'Le type d\'imprévu est obligatoire.',
                'type.in' => 'Le type d\'imprévu doit être : quitter, urgence, probleme ou autre.',
                'commentaire.required' => 'Le commentaire est obligatoire.',
                'commentaire.min' => 'Le commentaire doit contenir au moins 10 caractères.',
                'commentaire.max' => 'Le commentaire ne peut pas dépasser 1000 caractères.',
            ]);

            $garde = Garde::find($id);
            if (!$garde) {
                return response()->json([
                    'message' => 'Garde non trouvée',
                ], 404);
            }

            $user = Auth::user();
            if (!$user) {
                return response()->json([
                    'message' => 'Utilisateur non authentifié',
                ], 401);
            }

            // Vérifier que l'utilisateur est bien le militaire affecté à cette garde
            if ($garde->militaireId !== $user->id) {
                return response()->json([
                    'message' => 'Vous n\'êtes pas autorisé à signaler un imprévu pour cette garde',
                ], 403);
            }

            $typeLabels = [
                'quitter' => 'Quitter la garde',
                'urgence' => 'Urgence personnelle',
                'probleme' => 'Problème technique',
                'autre' => 'Autre imprévu',
            ];

            $typeLabel = $typeLabels[$request->input('type')] ?? 'Imprévu';

            // Ajouter un commentaire
            CommentaireGarde::create([
                'gardeId' => $garde->id,
                'userId' => $user->id,
                'commentaire' => "[{$typeLabel}] " . $request->input('commentaire'),
            ]);

            // Créer une notification pour le chef de poste et l'admin
            $garde->load(['poste', 'militaire']);
            $posteNom = $garde->poste ? $garde->poste->nom : 'Poste non défini';
            $militaireNom = $garde->militaire ? trim($garde->militaire->nom . ' ' . $garde->militaire->prenom) : 'Militaire';
            
            $message = "⚠️ IMPRÉVU : Le militaire {$militaireNom} signale un imprévu ({$typeLabel}) pour sa garde au poste {$posteNom}. Détails : " . $request->input('commentaire');

            // Notifier le chef de poste si disponible
            if ($garde->poste && $garde->poste->chefPosteId) {
                $notification = Notification::create([
                    'militaireId' => $garde->militaireId,
                    'gardeId' => $garde->id,
                    'recipientId' => $garde->poste->chefPosteId,
                    'recipientType' => 'chef_poste',
                    'type' => 'Alerte',
                    'title' => "Imprévu signalé - {$typeLabel}",
                    'message' => $message,
                    'seen' => false,
                ]);
                $this->sendNotificationEmail($notification);
            }

            // Notifier l'admin
            $admin = User::where('role', 'admin')->first();
            if ($admin) {
                $notification = Notification::create([
                    'militaireId' => $garde->militaireId,
                    'gardeId' => $garde->id,
                    'recipientId' => $admin->id,
                    'recipientType' => 'admin',
                    'type' => 'Alerte',
                    'title' => "Imprévu signalé - {$typeLabel}",
                    'message' => $message,
                    'seen' => false,
                ]);
                $this->sendNotificationEmail($notification);
            }

            return response()->json([
                'data' => [
                    'id' => $garde->id,
                    'type' => $request->input('type'),
                    'typeLabel' => $typeLabel,
                ],
                'message' => 'Imprévu signalé avec succès. Le chef de poste et l\'admin ont été notifiés.',
            ], 200);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Erreur de validation',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Erreur lors du signalement d\'imprévu', [
                'garde_id' => $id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'message' => 'Erreur lors du signalement d\'imprévu',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}

