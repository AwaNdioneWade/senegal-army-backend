<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Poste extends Model
{
    use HasFactory;

    protected $fillable = [
        'nom',
        'codePoste',
        'description',
        'unite',
        'type',
        'gradeMinimalRequis',
        'statut',
        'chefPosteId',
    ];

    protected $casts = [
        'type' => 'string',
        'statut' => 'string',
    ];

    /**
     * Relation avec le chef de poste
     */
    public function chefPoste(): BelongsTo
    {
        return $this->belongsTo(User::class, 'chefPosteId');
    }

    /**
     * Relation avec les affectations
     */
    public function affectations(): HasMany
    {
        return $this->hasMany(AffectationPoste::class, 'posteId');
    }
}

