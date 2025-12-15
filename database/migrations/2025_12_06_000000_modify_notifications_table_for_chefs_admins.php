<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Étape 1: Supprimer les index qui utilisent militaireId (doit être fait avant de supprimer la contrainte FK)
        // Note: Dans MySQL, les index ne sont pas automatiquement supprimés avec la contrainte FK
        try {
            Schema::table('notifications', function (Blueprint $table) {
                $table->dropIndex('notifications_militaireid_seen_index');
            });
        } catch (\Exception $e) {
            // L'index n'existe peut-être pas, continuer
        }
        
        try {
            Schema::table('notifications', function (Blueprint $table) {
                $table->dropIndex('notifications_militaireid_created_index');
            });
        } catch (\Exception $e) {
            // L'index n'existe peut-être pas, continuer
        }

        // Étape 2: Supprimer l'ancienne contrainte de clé étrangère
        Schema::table('notifications', function (Blueprint $table) {
            $table->dropForeign(['militaireId']);
        });

        // Étape 3: Modifier la colonne militaireId pour la rendre nullable
        Schema::table('notifications', function (Blueprint $table) {
            $table->unsignedBigInteger('militaireId')->nullable()->change();
        });

        // Étape 4: Ajouter les nouvelles colonnes (si elles n'existent pas déjà)
        $columns = DB::select("SHOW COLUMNS FROM notifications");
        $columnNames = array_column($columns, 'Field');
        
        if (!in_array('recipientId', $columnNames)) {
            Schema::table('notifications', function (Blueprint $table) {
                // Ajouter un champ pour le destinataire (peut être un militaire, chef de poste ou admin)
                $table->unsignedBigInteger('recipientId')->nullable()->after('militaireId');
            });
        }
        
        if (!in_array('recipientType', $columnNames)) {
            Schema::table('notifications', function (Blueprint $table) {
                $table->enum('recipientType', ['militaire', 'chef_poste', 'admin'])->nullable()->after('recipientId');
            });
        }
        
        if (!in_array('senderId', $columnNames)) {
            Schema::table('notifications', function (Blueprint $table) {
                // Ajouter un champ pour l'expéditeur (le militaire qui envoie le message)
                $table->unsignedBigInteger('senderId')->nullable()->after('recipientType');
            });
        }

        // Étape 5: Recréer la contrainte de clé étrangère pour militaireId (nullable) si elle n'existe pas
        $foreignKeys = DB::select("
            SELECT CONSTRAINT_NAME 
            FROM information_schema.KEY_COLUMN_USAGE 
            WHERE TABLE_SCHEMA = DATABASE() 
            AND TABLE_NAME = 'notifications' 
            AND CONSTRAINT_NAME = 'notifications_militaireid_foreign'
        ");
        
        if (count($foreignKeys) === 0) {
            Schema::table('notifications', function (Blueprint $table) {
                $table->foreign('militaireId')->references('user_id')->on('militaires')->onDelete('cascade');
            });
        }

        // Étape 6: Ajouter les contraintes de clé étrangère pour les nouvelles colonnes (si elles n'existent pas)
        $recipientFk = DB::select("
            SELECT CONSTRAINT_NAME 
            FROM information_schema.KEY_COLUMN_USAGE 
            WHERE TABLE_SCHEMA = DATABASE() 
            AND TABLE_NAME = 'notifications' 
            AND CONSTRAINT_NAME = 'notifications_recipientid_foreign'
        ");
        
        if (count($recipientFk) === 0 && in_array('recipientId', $columnNames)) {
            Schema::table('notifications', function (Blueprint $table) {
                // Contrainte pour recipientId
                $table->foreign('recipientId')->references('id')->on('users')->onDelete('cascade');
            });
        }
        
        $senderFk = DB::select("
            SELECT CONSTRAINT_NAME 
            FROM information_schema.KEY_COLUMN_USAGE 
            WHERE TABLE_SCHEMA = DATABASE() 
            AND TABLE_NAME = 'notifications' 
            AND CONSTRAINT_NAME = 'notifications_senderid_foreign'
        ");
        
        if (count($senderFk) === 0 && in_array('senderId', $columnNames)) {
            Schema::table('notifications', function (Blueprint $table) {
                // Contrainte pour senderId
                $table->foreign('senderId')->references('id')->on('users')->onDelete('cascade');
            });
        }

        // Étape 7: Recréer les index pour militaireId (s'ils n'existent pas)
        $existingIndexes = DB::select("SHOW INDEX FROM notifications");
        $indexNames = array_column($existingIndexes, 'Key_name');
        
        if (!in_array('notifications_militaireid_seen_index', $indexNames)) {
            Schema::table('notifications', function (Blueprint $table) {
                $table->index(['militaireId', 'seen'], 'notifications_militaireid_seen_index');
            });
        }
        
        if (!in_array('notifications_militaireid_created_index', $indexNames)) {
            Schema::table('notifications', function (Blueprint $table) {
                $table->index(['militaireId', 'created_at'], 'notifications_militaireid_created_index');
            });
        }

        // Étape 8: Ajouter les index pour optimiser les requêtes par destinataire (s'ils n'existent pas)
        if (!in_array('notifications_recipientid_seen_index', $indexNames) && in_array('recipientId', $columnNames)) {
            Schema::table('notifications', function (Blueprint $table) {
                $table->index(['recipientId', 'seen'], 'notifications_recipientid_seen_index');
            });
        }
        
        if (!in_array('notifications_recipientid_created_index', $indexNames) && in_array('recipientId', $columnNames)) {
            Schema::table('notifications', function (Blueprint $table) {
                $table->index(['recipientId', 'created_at'], 'notifications_recipientid_created_index');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->dropIndex('notifications_recipientid_seen_index');
            $table->dropIndex('notifications_recipientid_created_index');
            $table->dropForeign(['recipientId']);
            $table->dropForeign(['senderId']);
            $table->dropForeign(['militaireId']);
        });

        Schema::table('notifications', function (Blueprint $table) {
            $table->dropColumn(['recipientId', 'recipientType', 'senderId']);
            // Remettre militaireId comme non nullable
            $table->foreignId('militaireId')->nullable(false)->change();
            // Recréer la contrainte
            $table->foreign('militaireId')->references('user_id')->on('militaires')->onDelete('cascade');
        });
    }
};

