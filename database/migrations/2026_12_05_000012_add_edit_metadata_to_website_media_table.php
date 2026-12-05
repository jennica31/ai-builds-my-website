<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('website_media', function (Blueprint $table) {
            if (! Schema::hasColumn('website_media', 'edit_settings')) {
                $table->json('edit_settings')->nullable()->after('error_message');
            }
            if (! Schema::hasColumn('website_media', 'edited_file_path')) {
                $table->string('edited_file_path', 500)->nullable()->after('edit_settings');
            }
            if (! Schema::hasColumn('website_media', 'edited_mime_type')) {
                $table->string('edited_mime_type', 60)->nullable()->after('edited_file_path');
            }
        });
    }

    public function down(): void
    {
        Schema::table('website_media', function (Blueprint $table) {
            foreach (['edited_mime_type', 'edited_file_path', 'edit_settings'] as $col) {
                if (Schema::hasColumn('website_media', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
