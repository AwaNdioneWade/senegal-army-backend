<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChefPoste extends Model
{
    use HasFactory;

    /**
     * Nom de la table dans la base de données
     */
    protected $table = 'chefs_postes';

    protected $fillable = [
        'user_id',
        'matricule',
        'nom',
        'prenom',
        'genre',
        'dateNaissance',
        'telephone',
        'poste',
        'typePoste',
        'dateAffectation',
        'quartTravail',
        'email',
        'statutCompte',
    ];

    protected $casts = [
        'dateNaissance' => 'date',
        'dateAffectation' => 'date',
    ];

    /**
     * Relation avec l'utilisateur
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

