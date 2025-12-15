<?php

namespace App\Console\Commands;

use App\Models\Notification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DeleteAllNotifications extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'notifications:delete-all {--force : Supprimer sans confirmation}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Supprime toutes les notifications de la base de données';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $count = Notification::count();

        if ($count === 0) {
            $this->info('Aucune notification à supprimer.');
            return 0;
        }

        if (!$this->option('force')) {
            if (!$this->confirm("Êtes-vous sûr de vouloir supprimer toutes les {$count} notifications ? Cette action est irréversible.")) {
                $this->info('Opération annulée.');
                return 0;
            }
        }

        try {
            $this->info("Suppression de {$count} notification(s)...");
            
            // Utiliser DB::table pour une suppression plus rapide
            $deleted = DB::table('notifications')->delete();
            
            $this->info("✓ {$deleted} notification(s) supprimée(s) avec succès.");
            return 0;
        } catch (\Exception $e) {
            $this->error("Erreur lors de la suppression : " . $e->getMessage());
            return 1;
        }
    }
}


