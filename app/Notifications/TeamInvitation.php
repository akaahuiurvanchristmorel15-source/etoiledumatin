<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TeamInvitation extends Notification
{
    /**
     * Durée de validité du lien d'invitation, en jours.
     */
    public const VALID_DAYS = 7;

    /**
     * Invitation à rejoindre l'équipe, envoyée immédiatement : l'administrateur voit tout de suite si l'envoi a échoué.
     *
     * @param  string|null  $setPasswordUrl  lien « choisir mon mot de passe » pour un nouveau compte ; null pour un compte existant
     */
    public function __construct(
        public string $inviterName,
        public string $roleLabel,
        public ?string $setPasswordUrl,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $siteName = config('app.name');

        $message = (new MailMessage)
            ->subject("Invitation à rejoindre l'équipe {$siteName}")
            ->greeting('Bonjour '.strtok((string) $notifiable->name, ' '))
            ->line("{$this->inviterName} vous invite à rejoindre l'équipe {$siteName} en tant que « {$this->roleLabel} ».");

        if ($this->setPasswordUrl) {
            return $message
                ->line('Pour activer votre accès, choisissez votre mot de passe :')
                ->action('Choisir mon mot de passe', $this->setPasswordUrl)
                ->line('Ce lien est valable '.self::VALID_DAYS.' jours. Vous vous connecterez ensuite sur la page d\'administration avec votre adresse e-mail.')
                ->line('Si vous ne vous attendiez pas à cette invitation, ignorez ce message.');
        }

        return $message
            ->line('Votre compte existant a maintenant accès à l\'administration : connectez-vous avec votre mot de passe habituel.')
            ->action('Ouvrir l\'administration', route('admin.login'));
    }
}
