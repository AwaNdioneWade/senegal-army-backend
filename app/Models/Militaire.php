<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Militaire extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'matricule',
        'nom',
        'prenom',
        'grade',
        'photo',
        'unite',
        'dateNaissance',
        'telephone',
        'posteAffectation',
        'chefPosteId',
        'statutCompte',
        'statut',
        'notes',
    ];

    protected $casts = [
        'dateNaissance' => 'date',
    ];

    /**
     * Relation avec l'utilisateur
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Relation avec le chef de poste
     */
    public function chefPoste(): BelongsTo
    {
        return $this->belongsTo(User::class, 'chefPosteId');
    }
}

