<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->string('decision')->nullable()->after('readAt')->comment('confirmed, rejected, ou null');
            $table->timestamp('decisionAt')->nullable()->after('decision');
            $table->unsignedBigInteger('decisionBy')->nullable()->after('decisionAt');
            $table->text('decisionComment')->nullable()->after('decisionBy');
            
            // Clé étrangère pour decisionBy
            $table->foreign('decisionBy')->references('id')->on('users')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->dropForeign(['decisionBy']);
            $table->dropColumn(['decision', 'decisionAt', 'decisionBy', 'decisionComment']);
        });
    }
};

