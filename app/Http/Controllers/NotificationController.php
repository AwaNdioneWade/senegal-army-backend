<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use App\Models\Militaire;
use App\Models\User;
use App\Mail\NotificationEmail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class NotificationController extends Controller
{
    /**
     * Récupère toutes les notifications
     * Supporte : militaireId (pour les militaires) ou recipientId + recipientType (pour admin/chef de poste)
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $militaireId = $request->get('militaireId');
            $recipientId = $request->get('recipientId');
            $recipientType = $request->get('recipientType');
            
            // Validation : soit militaireId, soit recipientId + recipientType
            if (!$militaireId && (!$recipientId || !$recipientType)) {
                return response()->json([
                    'message' => 'L\'ID du militaire est requis, ou recipientId et recipientType pour les admins/chefs de poste',
                ], 400);
            }

            $query = Notification::query();

            // Filtrer par militaireId (ancien système) ou par recipientId + recipientType (nouveau système)
            if ($militaireId) {
                $query->where('militaireId', $militaireId);
            } elseif ($recipientId && $recipientType) {
                $query->where('recipientId', $recipientId)
                      ->where('recipientType', $recipientType);
            }

            $query->with(['garde.poste', 'sender', 'recipient'])
                  ->orderBy('created_at', 'desc');

            // Filtrer par statut "vu" si fourni
            if ($request->has('seen')) {
                $seen = filter_var($request->get('seen'), FILTER_VALIDATE_BOOLEAN);
                $query->where('seen', $seen);
            }

            $notifications = $query->get();

            $notificationsData = $notifications->map(function ($notification) {
                $senderName = null;
                if ($notification->sender) {
                    $senderName = ($notification->sender->prenom ?? '') . ' ' . ($notification->sender->nom ?? '');
                    if ($notification->sender->matricule) {
                        $senderName .= ' (' . $notification->sender->matricule . ')';
                    }
                }

                return [
                    'id' => $notification->id,
                    'militaireId' => $notification->militaireId,
                    'gardeId' => $notification->gardeId,
                    'type' => $notification->type,
                    'title' => $notification->title,
                    'message' => $notification->message,
                    'seen' => $notification->seen,
                    'readAt' => $notification->readAt ? $notification->readAt->format('Y-m-d H:i:s') : null,
                    'createdAt' => $notification->created_at->format('Y-m-d H:i:s'),
                    'garde' => $notification->garde ? [
                        'id' => $notification->garde->id,
                        'posteNom' => $notification->garde->poste ? $notification->garde->poste->nom : null,
                        'dateGarde' => $notification->garde->dateGarde ? (is_string($notification->garde->dateGarde) ? $notification->garde->dateGarde : $notification->garde->dateGarde->format('Y-m-d')) : null,
                    ] : null,
                    'recipientId' => $notification->recipientId,
                    'recipientType' => $notification->recipientType,
                    'senderId' => $notification->senderId,
                    'senderName' => $senderName,
                    'decision' => $notification->decision,
                    'decisionAt' => $notification->decisionAt ? $notification->decisionAt->format('Y-m-d H:i:s') : null,
                    'decisionBy' => $notification->decisionBy,
                    'decisionComment' => $notification->decisionComment,
                ];
            });

            return response()->json([
                'data' => $notificationsData,
                'message' => 'Notifications récupérées avec succès',
            ], 200);
        } catch (\Exception $e) {
            Log::error('Erreur lors de la récupération des notifications', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'message' => 'Erreur lors de la récupération des notifications',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Crée une nouvelle notification
     */
    public function store(Request $request): JsonResponse
    {
        try {
            // Validation conditionnelle : soit militaireId, soit recipientId + recipientType
            $request->validate([
                'militaireId' => ['nullable', 'integer', 'exists:militaires,user_id'],
                'recipientId' => ['nullable', 'integer', 'exists:users,id'],
                'recipientType' => ['nullable', 'string', 'in:militaire,chef_poste,admin'],
                'senderId' => ['nullable', 'integer', 'exists:users,id'],
                'gardeId' => ['nullable', 'integer', 'exists:gardes,id'],
                'type' => ['required', 'string', 'in:Rappel,Changement,Alerte,Info'],
                'title' => ['required', 'string', 'max:255'],
                'message' => ['required', 'string'],
            ], [
                'militaireId.exists' => 'Le militaire sélectionné n\'existe pas.',
                'recipientId.exists' => 'Le destinataire sélectionné n\'existe pas.',
                'recipientType.in' => 'Le type de destinataire doit être l\'un des suivants : militaire, chef_poste, admin.',
                'senderId.exists' => 'L\'expéditeur sélectionné n\'existe pas.',
                'gardeId.exists' => 'La garde sélectionnée n\'existe pas.',
                'type.required' => 'Le type de notification est obligatoire.',
                'type.in' => 'Le type doit être l\'un des suivants : Rappel, Changement, Alerte, Info.',
                'title.required' => 'Le titre est obligatoire.',
                'message.required' => 'Le message est obligatoire.',
            ]);

            // Vérifier qu'au moins un destinataire est fourni
            if (!$request->has('militaireId') && (!$request->has('recipientId') || !$request->has('recipientType'))) {
                return response()->json([
                    'message' => 'Erreur de validation',
                    'errors' => [
                        'destinataire' => ['Vous devez fournir soit un militaireId, soit un recipientId avec recipientType.'],
                    ],
                ], 422);
            }

            $notification = Notification::create([
                'militaireId' => $request->input('militaireId'),
                'recipientId' => $request->input('recipientId'),
                'recipientType' => $request->input('recipientType'),
                'senderId' => $request->input('senderId'),
                'gardeId' => $request->input('gardeId'),
                'type' => $request->input('type'),
                'title' => $request->input('title'),
                'message' => $request->input('message'),
                'seen' => false,
            ]);

            $notification->load(['garde.poste', 'recipient', 'sender']);

            // Envoyer l'email au destinataire
            $this->sendNotificationEmail($notification);

            return response()->json([
                'data' => [
                    'id' => $notification->id,
                    'militaireId' => $notification->militaireId,
                    'recipientId' => $notification->recipientId,
                    'recipientType' => $notification->recipientType,
                    'senderId' => $notification->senderId,
                    'gardeId' => $notification->gardeId,
                    'type' => $notification->type,
                    'title' => $notification->title,
                    'message' => $notification->message,
                    'seen' => $notification->seen,
                    'createdAt' => $notification->created_at->format('Y-m-d H:i:s'),
                ],
                'message' => 'Notification créée avec succès',
            ], 201);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Erreur de validation',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Erreur lors de la création de la notification', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request_data' => $request->all(),
            ]);

            return response()->json([
                'message' => 'Erreur lors de la création de la notification',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Marque une notification comme vue
     */
    public function markAsSeen(int $id): JsonResponse
    {
        try {
            $notification = Notification::find($id);

            if (!$notification) {
                return response()->json([
                    'message' => 'Notification non trouvée',
                ], 404);
            }

            $notification->update([
                'seen' => true,
                'readAt' => now(),
            ]);

            return response()->json([
                'data' => [
                    'id' => $notification->id,
                    'seen' => $notification->seen,
                    'readAt' => $notification->readAt->format('Y-m-d H:i:s'),
                ],
                'message' => 'Notification marquée comme vue',
            ], 200);
        } catch (\Exception $e) {
            Log::error('Erreur lors de la mise à jour de la notification', [
                'id' => $id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'Erreur lors de la mise à jour de la notification',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Marque toutes les notifications d'un militaire comme vues
     */
    public function markAllAsSeen(Request $request): JsonResponse
    {
        try {
            $militaireId = $request->get('militaireId');
            
            if (!$militaireId) {
                return response()->json([
                    'message' => 'L\'ID du militaire est requis',
                ], 400);
            }

            $updated = Notification::where('militaireId', $militaireId)
                ->where('seen', false)
                ->update([
                    'seen' => true,
                    'readAt' => now(),
                ]);

            return response()->json([
                'message' => "$updated notification(s) marquée(s) comme vue(s)",
                'count' => $updated,
            ], 200);
        } catch (\Exception $e) {
            Log::error('Erreur lors de la mise à jour des notifications', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'Erreur lors de la mise à jour des notifications',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Supprime une notification
     */
    public function destroy(int $id): JsonResponse
    {
        try {
            $notification = Notification::find($id);

            if (!$notification) {
                return response()->json([
                    'message' => 'Notification non trouvée',
                ], 404);
            }

            $notification->delete();

            return response()->json([
                'message' => 'Notification supprimée avec succès',
            ], 200);
        } catch (\Exception $e) {
            Log::error('Erreur lors de la suppression de la notification', [
                'id' => $id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'Erreur lors de la suppression de la notification',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Crée des notifications pour le chef de poste et l'admin lorsqu'un militaire envoie un message
     */
    public function notifyChefAndAdmin(Request $request): JsonResponse
    {
        try {
            $request->validate([
                'militaireId' => ['required', 'integer', 'exists:militaires,user_id'],
                'type' => ['required', 'string', 'in:presence,retard,demande,autre'],
                'message' => ['required', 'string'],
                'destination' => ['nullable', 'string'],
            ], [
                'militaireId.required' => 'L\'ID du militaire est obligatoire.',
                'militaireId.exists' => 'Le militaire sélectionné n\'existe pas.',
                'type.required' => 'Le type de message est obligatoire.',
                'type.in' => 'Le type doit être l\'un des suivants : presence, retard, demande, autre.',
                'message.required' => 'Le message est obligatoire.',
            ]);

            $militaireId = $request->input('militaireId');
            $messageType = $request->input('type');
            $message = $request->input('message');
            $destination = $request->input('destination', 'Chef de poste');

            // Récupérer les informations du militaire
            $militaire = Militaire::where('user_id', $militaireId)->first();
            if (!$militaire) {
                return response()->json([
                    'message' => 'Militaire non trouvé',
                ], 404);
            }

            $militaireNom = trim(($militaire->nom ?? '') . ' ' . ($militaire->prenom ?? ''));
            $militaireMatricule = $militaire->matricule ?? '';

            // Déterminer le titre et le type de notification selon le type de message
            $titles = [
                'presence' => 'Présence confirmée',
                'retard' => 'Retard annoncé',
                'demande' => 'Demande spécifique',
                'autre' => 'Message du militaire',
            ];

            $notificationTypes = [
                'presence' => 'Info',
                'retard' => 'Alerte',
                'demande' => 'Info',
                'autre' => 'Info',
            ];

            $title = $titles[$messageType] ?? 'Message du militaire';
            $notificationType = $notificationTypes[$messageType] ?? 'Info';

            // Construire le message complet
            $fullMessage = "Message de {$militaireNom} ({$militaireMatricule}) : {$message}";
            if ($destination) {
                $fullMessage .= " | Destinataire : {$destination}";
            }

            $notificationsCreated = [];

            // Créer une notification pour le chef de poste si le militaire en a un
            if ($militaire->chefPosteId) {
                try {
                    $chefPoste = User::where('id', $militaire->chefPosteId)
                        ->where('role', 'chef_poste')
                        ->first();

                    if ($chefPoste) {
                        $notification = Notification::create([
                            'militaireId' => null, // Null car c'est pour un chef de poste, pas un militaire
                            'recipientId' => $chefPoste->id,
                            'recipientType' => 'chef_poste',
                            'senderId' => $militaireId,
                            'gardeId' => null,
                            'type' => $notificationType,
                            'title' => $title . ' - ' . $militaireNom,
                            'message' => $fullMessage,
                            'seen' => false,
                        ]);

                        // Envoyer l'email au chef de poste
                        $this->sendNotificationEmail($notification);

                        $notificationsCreated[] = [
                            'type' => 'chef_poste',
                            'id' => $chefPoste->id,
                            'name' => $chefPoste->name,
                        ];

                        Log::info('Notification créée pour le chef de poste', [
                            'chef_post_id' => $chefPoste->id,
                            'militaire_id' => $militaireId,
                        ]);
                    }
                } catch (\Exception $e) {
                    Log::error('Erreur lors de la création de la notification pour le chef de poste', [
                        'chef_post_id' => $militaire->chefPosteId,
                        'militaire_id' => $militaireId,
                        'error' => $e->getMessage(),
                        'trace' => $e->getTraceAsString(),
                    ]);
                }
            }

            // Créer des notifications pour tous les admins
            try {
                $admins = User::where('role', 'admin')->get();

                foreach ($admins as $admin) {
                    try {
                        $notification = Notification::create([
                            'militaireId' => null, // Null car c'est pour un admin, pas un militaire
                            'recipientId' => $admin->id,
                            'recipientType' => 'admin',
                            'senderId' => $militaireId,
                            'gardeId' => null,
                            'type' => $notificationType,
                            'title' => $title . ' - ' . $militaireNom,
                            'message' => $fullMessage,
                            'seen' => false,
                        ]);

                        // Envoyer l'email à l'admin
                        $this->sendNotificationEmail($notification);

                        $notificationsCreated[] = [
                            'type' => 'admin',
                            'id' => $admin->id,
                            'name' => $admin->name,
                        ];

                        Log::info('Notification créée pour l\'admin', [
                            'admin_id' => $admin->id,
                            'militaire_id' => $militaireId,
                        ]);
                    } catch (\Exception $e) {
                        Log::error('Erreur lors de la création de la notification pour un admin', [
                            'admin_id' => $admin->id,
                            'militaire_id' => $militaireId,
                            'error' => $e->getMessage(),
                            'trace' => $e->getTraceAsString(),
                        ]);
                    }
                }
            } catch (\Exception $e) {
                Log::error('Erreur lors de la récupération des admins', [
                    'error' => $e->getMessage(),
                ]);
            }

            return response()->json([
                'message' => count($notificationsCreated) . ' notification(s) créée(s) avec succès',
                'notifications' => $notificationsCreated,
            ], 201);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Erreur de validation',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Erreur lors de la création des notifications pour chef et admin', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request_data' => $request->all(),
            ]);

            return response()->json([
                'message' => 'Erreur lors de la création des notifications',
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

            // Charger les relations nécessaires
            $notification->load(['sender', 'militaire.user']);

            // Déterminer le destinataire selon le type de notification
            if ($notification->militaireId) {
                // Notification pour un militaire
                // militaireId correspond à un user_id, donc on peut chercher directement dans users
                $recipient = User::find($notification->militaireId);
                if ($recipient && $recipient->email) {
                    $recipientEmail = $recipient->email;
                } else {
                    // Fallback : chercher via la relation militaire
                    if ($notification->militaire && $notification->militaire->user) {
                        $recipient = $notification->militaire->user;
                        $recipientEmail = $notification->militaire->user->email;
                    }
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
                    'user_exists' => $recipient ? 'yes' : 'no',
                    'user_email' => $recipient ? ($recipient->email ?? 'null') : 'null',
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
                'recipient_id' => $recipient ? $recipient->id : null,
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
     * Confirme une notification (surtout pour les imprévus)
     * L'admin ou le chef de poste confirme la demande du militaire
     */
    public function confirmer(Request $request, int $id): JsonResponse
    {
        try {
            $request->validate([
                'commentaire' => ['nullable', 'string', 'max:1000'],
            ], [
                'commentaire.string' => 'Le commentaire doit être une chaîne de caractères.',
                'commentaire.max' => 'Le commentaire ne peut pas dépasser 1000 caractères.',
            ]);

            $notification = Notification::find($id);
            if (!$notification) {
                return response()->json([
                    'message' => 'Notification non trouvée',
                ], 404);
            }

            $user = auth()->user();
            if (!$user) {
                return response()->json([
                    'message' => 'Utilisateur non authentifié',
                ], 401);
            }

            // Vérifier que l'utilisateur est admin ou chef de poste et destinataire de la notification
            $isRecipient = ($notification->recipientId === $user->id && 
                           ($notification->recipientType === 'admin' || $notification->recipientType === 'chef_poste'));
            
            if (!$isRecipient && $user->role !== 'admin') {
                return response()->json([
                    'message' => 'Vous n\'êtes pas autorisé à confirmer cette notification',
                ], 403);
            }

            // Mettre à jour la notification avec la décision
            $notification->update([
                'decision' => 'confirmed',
                'decisionAt' => now(),
                'decisionBy' => $user->id,
                'decisionComment' => $request->input('commentaire'),
            ]);

            // Charger les relations nécessaires
            $notification->load(['sender', 'garde']);

            // Créer une notification pour le militaire
            if ($notification->militaireId) {
                $militaire = User::find($notification->militaireId);
                if ($militaire) {
                    $decisionMessage = "Votre demande a été confirmée";
                    if ($request->input('commentaire')) {
                        $decisionMessage .= ". Commentaire : " . $request->input('commentaire');
                    }
                    
                    $decisionNotification = Notification::create([
                        'militaireId' => $notification->militaireId,
                        'gardeId' => $notification->gardeId,
                        'senderId' => $user->id,
                        'type' => 'Info',
                        'title' => 'Demande confirmée',
                        'message' => $decisionMessage,
                        'seen' => false,
                    ]);

                    // Envoyer l'email au militaire
                    $this->sendNotificationEmail($decisionNotification);
                }
            }

            return response()->json([
                'data' => [
                    'id' => $notification->id,
                    'decision' => 'confirmed',
                    'decisionAt' => $notification->decisionAt ? $notification->decisionAt->format('Y-m-d H:i:s') : null,
                ],
                'message' => 'Notification confirmée avec succès. Le militaire a été notifié par email.',
            ], 200);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Erreur de validation',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Erreur lors de la confirmation de la notification', [
                'notification_id' => $id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'message' => 'Erreur lors de la confirmation de la notification',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Rejette une notification (surtout pour les imprévus)
     * L'admin ou le chef de poste rejette la demande du militaire
     */
    public function rejeter(Request $request, int $id): JsonResponse
    {
        try {
            $request->validate([
                'commentaire' => ['required', 'string', 'min:10', 'max:1000'],
            ], [
                'commentaire.required' => 'Un commentaire est obligatoire pour rejeter une demande.',
                'commentaire.string' => 'Le commentaire doit être une chaîne de caractères.',
                'commentaire.min' => 'Le commentaire doit contenir au moins 10 caractères.',
                'commentaire.max' => 'Le commentaire ne peut pas dépasser 1000 caractères.',
            ]);

            $notification = Notification::find($id);
            if (!$notification) {
                return response()->json([
                    'message' => 'Notification non trouvée',
                ], 404);
            }

            $user = auth()->user();
            if (!$user) {
                return response()->json([
                    'message' => 'Utilisateur non authentifié',
                ], 401);
            }

            // Vérifier que l'utilisateur est admin ou chef de poste et destinataire de la notification
            $isRecipient = ($notification->recipientId === $user->id && 
                           ($notification->recipientType === 'admin' || $notification->recipientType === 'chef_poste'));
            
            if (!$isRecipient && $user->role !== 'admin') {
                return response()->json([
                    'message' => 'Vous n\'êtes pas autorisé à rejeter cette notification',
                ], 403);
            }

            // Mettre à jour la notification avec la décision
            $notification->update([
                'decision' => 'rejected',
                'decisionAt' => now(),
                'decisionBy' => $user->id,
                'decisionComment' => $request->input('commentaire'),
            ]);

            // Charger les relations nécessaires
            $notification->load(['sender', 'garde']);

            // Créer une notification pour le militaire
            if ($notification->militaireId) {
                $militaire = User::find($notification->militaireId);
                if ($militaire) {
                    $decisionMessage = "Votre demande a été rejetée. Raison : " . $request->input('commentaire');
                    
                    $decisionNotification = Notification::create([
                        'militaireId' => $notification->militaireId,
                        'gardeId' => $notification->gardeId,
                        'senderId' => $user->id,
                        'type' => 'Alerte',
                        'title' => 'Demande rejetée',
                        'message' => $decisionMessage,
                        'seen' => false,
                    ]);

                    // Envoyer l'email au militaire
                    $this->sendNotificationEmail($decisionNotification);
                }
            }

            return response()->json([
                'data' => [
                    'id' => $notification->id,
                    'decision' => 'rejected',
                    'decisionAt' => $notification->decisionAt ? $notification->decisionAt->format('Y-m-d H:i:s') : null,
                ],
                'message' => 'Notification rejetée. Le militaire a été notifié par email.',
            ], 200);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Erreur de validation',
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            Log::error('Erreur lors du rejet de la notification', [
                'notification_id' => $id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'message' => 'Erreur lors du rejet de la notification',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}

