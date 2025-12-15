<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

class PasswordResetLinkController extends Controller
{
    /**
     * Handle an incoming password reset link request.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required'],
        ]);

        $emailOrMatricule = $request->input('email');
        $email = null;

        // Vérifier si c'est un email valide
        if (filter_var($emailOrMatricule, FILTER_VALIDATE_EMAIL)) {
            $email = strtolower($emailOrMatricule);
        } else {
            // Sinon, c'est probablement un matricule
            // Convertir en email (format: matricule@armee.sn)
            $matricule = strtoupper(trim($emailOrMatricule));
            $email = strtolower($matricule) . '@armee.sn';
            
            // Vérifier que l'utilisateur existe avec ce matricule
            $user = \App\Models\User::where('matricule', $matricule)
                ->orWhere('email', $email)
                ->first();
            
            if (!$user) {
                // Si l'utilisateur n'existe pas, retourner une erreur générique pour la sécurité
                return response()->json([
                    'message' => 'Si un compte existe avec cet email/matricule, un lien de réinitialisation a été envoyé.',
                ], 200);
            }
            
            // Utiliser l'email de l'utilisateur trouvé
            $email = $user->email;
        }

        // We will send the password reset link to this user. Once we have attempted
        // to send the link, we will examine the response then see the message we
        // need to show to the user. Finally, we'll send out a proper response.
        $status = Password::sendResetLink(
            ['email' => $email]
        );

        if ($status != Password::RESET_LINK_SENT) {
            // Pour la sécurité, on retourne toujours un message de succès même si l'email n'existe pas
            return response()->json([
                'status' => 'Si un compte existe avec cet email/matricule, un lien de réinitialisation a été envoyé.',
                'message' => 'Si un compte existe avec cet email/matricule, un lien de réinitialisation a été envoyé.',
            ], 200);
        }

        return response()->json([
            'status' => __($status),
            'message' => 'Un lien de réinitialisation a été envoyé à votre adresse email.',
        ], 200);
    }
}
