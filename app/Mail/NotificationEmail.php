<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class NotificationEmail extends Mailable
{
    use Queueable, SerializesModels;

    public string $title;
    public string $notificationMessage;
    public string $type;
    public ?string $senderName;

    /**
     * Create a new message instance.
     */
    public function __construct(string $title, string $message, string $type, ?string $senderName = null)
    {
        $this->title = $title;
        $this->notificationMessage = $message;
        $this->type = $type;
        $this->senderName = $senderName;
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        $typeLabels = [
            'Rappel' => 'Rappel',
            'Changement' => 'Changement',
            'Alerte' => 'Alerte',
            'Info' => 'Information',
        ];

        $typeLabel = $typeLabels[$this->type] ?? $this->type;

        return new Envelope(
            subject: "[{$typeLabel}] {$this->title}",
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        $typeColors = [
            'Rappel' => '#4B5320',
            'Changement' => '#FFA500',
            'Alerte' => '#D9534F',
            'Info' => '#3BB143',
        ];

        $typeColor = $typeColors[$this->type] ?? '#4B5320';

        return new Content(
            view: 'emails.notification',
            with: [
                'title' => $this->title,
                'notificationMessage' => $this->notificationMessage,
                'type' => $this->type,
                'senderName' => $this->senderName,
                'typeColor' => $typeColor,
            ],
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}

