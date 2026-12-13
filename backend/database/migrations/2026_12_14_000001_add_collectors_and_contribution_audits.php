<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Financiers et traçabilité des paiements :
 * - members.is_collector : membre autorisé à encaisser depuis son espace ;
 * - contributions : auteur de la saisie (compte du tableau de bord ou membre financier)
 *   et annulation (la ligne reste, exclue des totaux) ;
 * - contribution_audits : journal des créations, corrections et annulations.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->boolean('is_collector')->default(false);
        });

        Schema::table('contributions', function (Blueprint $table) {
            $table->foreignId('recorded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('recorded_by_member_id')->nullable()->constrained('members')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->index(['dahira_id', 'cancelled_at']);
        });

        Schema::create('contribution_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dahira_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contribution_id')->constrained('contributions')->cascadeOnDelete();
            $table->string('action', 20);                        // created | updated | cancelled
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('actor_member_id')->nullable()->constrained('members')->nullOnDelete();
            $table->json('changes')->nullable();                 // { champ: [avant, après] }
            $table->timestamp('created_at')->useCurrent();
            $table->index(['dahira_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contribution_audits');

        Schema::table('contributions', function (Blueprint $table) {
            $table->dropIndex(['dahira_id', 'cancelled_at']);
            $table->dropConstrainedForeignId('recorded_by_user_id');
            $table->dropConstrainedForeignId('recorded_by_member_id');
            $table->dropColumn(['cancelled_at', 'cancel_reason']);
        });

        Schema::table('members', function (Blueprint $table) {
            $table->dropColumn('is_collector');
        });
    }
};
