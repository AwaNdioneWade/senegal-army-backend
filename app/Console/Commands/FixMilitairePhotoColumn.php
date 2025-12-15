<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FixMilitairePhotoColumn extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'militaire:fix-photo-column';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Vérifie et corrige la colonne photo de la table militaires pour accepter les données base64';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Vérification de la colonne photo dans la table militaires...');

        // Vérifier si la table existe
        if (!Schema::hasTable('militaires')) {
            $this->error('La table militaires n\'existe pas. Exécutez d\'abord les migrations.');
            return 1;
        }

        // Vérifier le type de la colonne photo
        $columnType = DB::select("SHOW COLUMNS FROM militaires WHERE Field = 'photo'");
        
        if (empty($columnType)) {
            $this->error('La colonne photo n\'existe pas dans la table militaires.');
            return 1;
        }

        $columnInfo = $columnType[0];
        $currentType = strtolower($columnInfo->Type);

        $this->info("Type actuel de la colonne photo: {$currentType}");

        // Vérifier si c'est déjà un type text
        if (strpos($currentType, 'text') !== false || strpos($currentType, 'longtext') !== false || strpos($currentType, 'mediumtext') !== false) {
            $this->info('✓ La colonne photo est déjà de type TEXT. Aucune modification nécessaire.');
            return 0;
        }

        // Si c'est un varchar ou string, on doit le changer en text
        $this->warn('La colonne photo est de type ' . $currentType . '. Modification en cours...');

        try {
            DB::statement('ALTER TABLE militaires MODIFY COLUMN photo TEXT NULL');
            $this->info('✓ La colonne photo a été modifiée avec succès en TEXT.');
            
            // Vérifier le nouveau type
            $newColumnType = DB::select("SHOW COLUMNS FROM militaires WHERE Field = 'photo'");
            if (!empty($newColumnType)) {
                $newType = $newColumnType[0]->Type;
                $this->info("Nouveau type: {$newType}");
            }
            
            return 0;
        } catch (\Exception $e) {
            $this->error('Erreur lors de la modification de la colonne photo: ' . $e->getMessage());
            $this->warn('Essayez d\'exécuter la migration: php artisan migrate');
            return 1;
        }
    }
}






