<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Notification extends Model
{
    protected $table = 'notifications';

    protected $fillable = [
        'militaireId',
        'recipientId',
        'recipientType',
        'senderId',
        'gardeId',
        'type',
        'title',
        'message',
        'seen',
        'readAt',
        'decision',
        'decisionAt',
        'decisionBy',
        'decisionComment',
    ];

    protected $casts = [
        'seen' => 'boolean',
        'readAt' => 'datetime',
        'decisionAt' => 'datetime',
    ];

    /**
     * Relation avec le militaire (pour les notifications destinées aux militaires)
     */
    public function militaire(): BelongsTo
    {
        return $this->belongsTo(Militaire::class, 'militaireId', 'user_id');
    }

    /**
     * Relation avec le destinataire (peut être un militaire, chef de poste ou admin)
     */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipientId');
    }

    /**
     * Relation avec l'expéditeur (le militaire qui envoie le message)
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'senderId');
    }

    /**
     * Relation avec la garde
     */
    public function garde(): BelongsTo
    {
        return $this->belongsTo(Garde::class, 'gardeId');
    }
}

