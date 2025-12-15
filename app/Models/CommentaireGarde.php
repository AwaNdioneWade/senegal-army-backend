<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommentaireGarde extends Model
{
    use HasFactory;

    protected $table = 'commentaires_garde';

    protected $fillable = [
        'gardeId',
        'userId',
        'commentaire',
    ];

    /**
     * Relation avec la garde
     */
    public function garde(): BelongsTo
    {
        return $this->belongsTo(Garde::class, 'gardeId');
    }

    /**
     * Relation avec l'utilisateur qui a créé le commentaire
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'userId');
    }
}

