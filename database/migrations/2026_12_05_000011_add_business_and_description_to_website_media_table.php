<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('website_media', function (Blueprint $table) {
            $table->foreignId('business_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            $table->text('description')->nullable()->after('alt_text');
            $table->index(['business_id', 'source_type']);
        });

        // Backfill business_id for any existing rows
        DB::statement('UPDATE website_media wm JOIN websites w ON wm.website_id = w.id SET wm.business_id = w.business_id WHERE wm.business_id IS NULL');
    }

    public function down(): void
    {
        Schema::table('website_media', function (Blueprint $table) {
            $table->dropIndex(['business_id', 'source_type']);
            $table->dropConstrainedForeignId('business_id');
            $table->dropColumn('description');
        });
    }
};
