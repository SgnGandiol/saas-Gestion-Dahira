<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Transport des événements (et du Ziar annuel) :
 *  - event_category_amounts.kind : grille « cotisation » (existante) ou « transport » ;
 *  - event_non_travelers : membres qui NE voyagent PAS (par défaut tout le monde voyage) ;
 *  - events.travelers_reviewed_at : la liste des voyageurs a été vérifiée par un responsable ;
 *  - contributions.type : nouvelle valeur « transport » ;
 *  - dahiras.ziar_transport_event_id : événement porteur du transport du Ziar annuel.
 */
return new class extends Migration
{
    private const TYPES_OLD = ['cotisation', 'adiya', 'don', 'autre'];
    private const TYPES_NEW = ['cotisation', 'adiya', 'don', 'autre', 'transport'];

    public function up(): void
    {
        Schema::table('event_category_amounts', function (Blueprint $table) {
            $table->string('kind', 20)->default('cotisation')->after('member_category_id');
        });
        Schema::table('event_category_amounts', function (Blueprint $table) {
            $table->dropUnique(['event_id', 'member_category_id']);
            $table->unique(['event_id', 'member_category_id', 'kind']);
        });

        Schema::create('event_non_travelers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['event_id', 'member_id']);
        });

        Schema::table('events', function (Blueprint $table) {
            $table->timestamp('travelers_reviewed_at')->nullable()->after('status');
        });

        Schema::table('dahiras', function (Blueprint $table) {
            $table->foreignId('ziar_transport_event_id')->nullable()->after('ziar_date')
                ->constrained('events')->nullOnDelete();
        });

        $this->setContributionTypes(self::TYPES_NEW);
    }

    public function down(): void
    {
        DB::table('contributions')->where('type', 'transport')->update(['type' => 'autre']);
        $this->setContributionTypes(self::TYPES_OLD);

        Schema::table('dahiras', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ziar_transport_event_id');
        });
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('travelers_reviewed_at');
        });
        Schema::dropIfExists('event_non_travelers');

        DB::table('event_category_amounts')->where('kind', 'transport')->delete();
        Schema::table('event_category_amounts', function (Blueprint $table) {
            $table->dropUnique(['event_id', 'member_category_id', 'kind']);
            $table->unique(['event_id', 'member_category_id']);
        });
        Schema::table('event_category_amounts', function (Blueprint $table) {
            $table->dropColumn('kind');
        });
    }

    /** La colonne `type` est un enum : contrainte CHECK sous PostgreSQL, colonne reconstruite sous SQLite. */
    private function setContributionTypes(array $types): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $list = implode(', ', array_map(fn ($t) => "'$t'::character varying", $types));
            DB::statement('ALTER TABLE contributions DROP CONSTRAINT IF EXISTS contributions_type_check');
            DB::statement("ALTER TABLE contributions ADD CONSTRAINT contributions_type_check CHECK (((type)::text = ANY ((ARRAY[$list])::text[])))");

            return;
        }

        Schema::table('contributions', function (Blueprint $table) use ($types) {
            $table->enum('type', $types)->default('cotisation')->change();
        });
    }
};
