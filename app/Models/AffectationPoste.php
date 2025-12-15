<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AffectationPoste extends Model
{
    use HasFactory;

    protected $table = 'affectations_poste';

    protected $fillable = [
        'posteId',
        'militaireId',
        'dateDebut',
        'dateFin',
        'statutAffectation',
    ];

    protected $casts = [
        'dateDebut' => 'date',
        'dateFin' => 'date',
        'statutAffectation' => 'string',
    ];

    /**
     * Relation avec le poste
     */
    public function poste(): BelongsTo
    {
        return $this->belongsTo(Poste::class, 'posteId');
    }

    /**
     * Relation avec le militaire
     */
    public function militaire(): BelongsTo
    {
        return $this->belongsTo(Militaire::class, 'militaireId', 'user_id');
    }
}

