<?php

namespace App\Console\Commands;

use App\Models\Poste;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DeleteAllPostes extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'postes:delete-all {--force : Supprimer sans confirmation}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Supprime tous les postes de la base de données';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $count = Poste::count();

        if ($count === 0) {
            $this->info('Aucun poste à supprimer.');
            return 0;
        }

        if (!$this->option('force')) {
            if (!$this->confirm("Êtes-vous sûr de vouloir supprimer tous les {$count} postes ? Cette action est irréversible.")) {
                $this->info('Opération annulée.');
                return 0;
            }
        }

        try {
            $this->info("Suppression de {$count} poste(s)...");
            
            // Utiliser DB::table pour une suppression plus rapide
            $deleted = DB::table('postes')->delete();
            
            $this->info("✓ {$deleted} poste(s) supprimé(s) avec succès.");
            return 0;
        } catch (\Exception $e) {
            $this->error("Erreur lors de la suppression : " . $e->getMessage());
            return 1;
        }
    }
}


