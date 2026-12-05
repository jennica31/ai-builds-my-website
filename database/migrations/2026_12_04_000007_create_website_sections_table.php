<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->constrained()->cascadeOnDelete();
            $table->string('section_key', 80);
            $table->string('section_type', 60);
            $table->string('heading', 255);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_visible')->default(true);
            $table->json('content_json');
            $table->json('pending_regeneration_json')->nullable();
            $table->text('pending_instruction')->nullable();
            $table->timestamp('last_regenerated_at')->nullable();
            $table->timestamps();

            $table->unique(['website_id', 'section_key']);
            $table->index(['website_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_sections');
    }
};

