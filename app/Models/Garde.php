<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Garde extends Model
{
    use HasFactory;

    protected $table = 'gardes';

    protected $fillable = [
        'militaireId',
        'posteId',
        'dateGarde',
        'heureDebut',
        'heureFin',
        'fonctionJour',
        'heurePrevue',
        'heureArrivee',
        'heureFinEffective',
        'statut',
        'commentaire',
        'remplacePar',
        'etatGarde',
        'observations',
        'signalementIncident',
        'heureSoumissionRapport',
    ];

    protected $casts = [
        'dateGarde' => 'date',
        'heureSoumissionRapport' => 'datetime',
        // Les heures sont stockées comme time dans la base de données
        // On les traite comme des strings pour faciliter la manipulation
    ];

    /**
     * Relation avec le militaire
     */
    public function militaire(): BelongsTo
    {
        return $this->belongsTo(Militaire::class, 'militaireId', 'user_id');
    }

    /**
     * Relation avec le poste
     */
    public function poste(): BelongsTo
    {
        return $this->belongsTo(Poste::class, 'posteId');
    }

    /**
     * Relation avec le militaire remplaçant
     */
    public function remplaceParMilitaire(): BelongsTo
    {
        return $this->belongsTo(Militaire::class, 'remplacePar', 'user_id');
    }

    /**
     * Relation avec les commentaires
     */
    public function commentaires(): HasMany
    {
        return $this->hasMany(CommentaireGarde::class, 'gardeId');
    }

    /**
     * Vérifier si un militaire peut être affecté à une garde avec un intervalle d'heures
     * Un militaire ne peut pas avoir plusieurs gardes qui se chevauchent dans le temps
     */
    public static function canAssignGarde(int $militaireId, string $dateGarde, string $heureDebut, string $heureFin, ?int $excludeGardeId = null): array
    {
        // Normaliser les heures au format HH:MM:SS pour la comparaison
        $heureDebutNormalisee = strlen($heureDebut) === 5 ? $heureDebut . ':00' : $heureDebut;
        $heureFinNormalisee = strlen($heureFin) === 5 ? $heureFin . ':00' : $heureFin;
        
        // Vérifier que l'heure de fin est après l'heure de début
        if ($heureFinNormalisee <= $heureDebutNormalisee) {
            return [
                'canAssign' => false,
                'message' => 'L\'heure de fin doit être après l\'heure de début.',
                'existingCount' => 0,
            ];
        }
        
        // Récupérer toutes les gardes actives du militaire à cette date
        $query = self::where('militaireId', $militaireId)
            ->where('dateGarde', $dateGarde)
            ->whereIn('statut', ['Prévu', 'Présent', 'En retard']); // Exclure les gardes terminées ou remplacées
        
        // Exclure la garde actuelle si on est en mode modification
        if ($excludeGardeId) {
            $query->where('id', '!=', $excludeGardeId);
        }
        
        $existingGardes = $query->get();
        
        // Vérifier les chevauchements d'intervalles
        foreach ($existingGardes as $garde) {
            $existingDebut = is_string($garde->heureDebut) 
                ? (strlen($garde->heureDebut) >= 5 ? substr($garde->heureDebut, 0, 5) . ':00' : $garde->heureDebut)
                : \Carbon\Carbon::parse($garde->heureDebut)->format('H:i:s');
            
            $existingFin = is_string($garde->heureFin)
                ? (strlen($garde->heureFin) >= 5 ? substr($garde->heureFin, 0, 5) . ':00' : $garde->heureFin)
                : \Carbon\Carbon::parse($garde->heureFin)->format('H:i:s');
            
            // Vérifier si les intervalles se chevauchent
            // Deux intervalles se chevauchent si : (debut1 < fin2) ET (fin1 > debut2)
            if ($heureDebutNormalisee < $existingFin && $heureFinNormalisee > $existingDebut) {
                return [
                    'canAssign' => false,
                    'message' => "Ce militaire a déjà une garde qui se chevauche avec cet intervalle ({$existingDebut} - {$existingFin}).",
                    'existingCount' => $existingGardes->count(),
                    'conflictingGarde' => [
                        'id' => $garde->id,
                        'heureDebut' => substr($existingDebut, 0, 5),
                        'heureFin' => substr($existingFin, 0, 5),
                    ],
                ];
            }
        }

        return [
            'canAssign' => true,
            'message' => 'Affectation possible',
            'existingCount' => $existingGardes->count(),
        ];
    }
}

