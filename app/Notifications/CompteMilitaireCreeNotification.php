<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CompteMilitaireCreeNotification extends Notification
{
    use Queueable;

    /**
     * Le matricule du militaire
     */
    public string $matricule;

    /**
     * Le mot de passe temporaire
     */
    public string $password;

    /**
     * Créer une nouvelle instance de notification.
     */
    public function __construct(string $matricule, string $password)
    {
        $this->matricule = $matricule;
        $this->password = $password;
    }

    /**
     * Obtenir les canaux de diffusion de la notification.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Obtenir la représentation mail de la notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $frontendUrl = config('app.frontend_url', 'http://localhost:4200');
        $loginUrl = rtrim($frontendUrl, '/') . '/connexion';
        
        return (new MailMessage)
            ->subject('Création de votre compte militaire')
            ->greeting('Bonjour,')
            ->line('Votre compte militaire a été créé avec succès.')
            ->line('Voici vos identifiants de connexion :')
            ->line('**Matricule :** ' . $this->matricule)
            ->line('**Mot de passe temporaire :** ' . $this->password)
            ->action('Se connecter', $loginUrl)
            ->line('Vous serez invité à changer votre mot de passe lors de votre première connexion.')
            ->salutation('Cordialement,')
            ->line('Système de gestion militaire');
    }

    /**
     * Obtenir la représentation array de la notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'matricule' => $this->matricule,
        ];
    }
}
