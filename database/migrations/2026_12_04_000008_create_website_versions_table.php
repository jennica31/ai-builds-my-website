<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->string('change_type', 50);
            $table->string('change_summary', 255)->nullable();
            $table->json('sections_snapshot');
            $table->json('theme_snapshot');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['website_id', 'version_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_versions');
    }
};

