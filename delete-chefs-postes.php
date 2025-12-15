<?php

require __DIR__ . '/vendor/autoload.php';

$app = require_once __DIR__ . '/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\ChefPoste;
use App\Models\User;
use Illuminate\Support\Facades\DB;

echo "Suppression de tous les chefs de poste...\n";

// Désactiver temporairement les contraintes de clé étrangère
DB::statement('SET FOREIGN_KEY_CHECKS=0;');

// Compter avant suppression
$chefsPostesCount = ChefPoste::count();
$usersChefsCount = User::where('role', 'chef_poste')->count();

// Supprimer tous les chefs de poste
if ($chefsPostesCount > 0) {
    DB::table('chefs_postes')->truncate();
    echo "✓ {$chefsPostesCount} chef(s) de poste supprimé(s) de la table chefs_postes.\n";
} else {
    echo "✓ Aucun chef de poste à supprimer dans chefs_postes.\n";
}

// Supprimer tous les users avec role chef_poste
if ($usersChefsCount > 0) {
    User::where('role', 'chef_poste')->delete();
    echo "✓ {$usersChefsCount} utilisateur(s) chef(s) de poste supprimé(s) de la table users.\n";
} else {
    echo "✓ Aucun utilisateur chef de poste à supprimer.\n";
}

// Réactiver les contraintes
DB::statement('SET FOREIGN_KEY_CHECKS=1;');

echo "\n✓ Suppression terminée avec succès !\n";

