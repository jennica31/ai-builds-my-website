<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->constrained()->cascadeOnDelete();
            $table->foreignId('website_section_id')->nullable()->constrained('website_sections')->nullOnDelete();
            $table->string('target_type', 40);
            $table->string('target_key', 120);
            $table->string('source_type', 30);
            $table->foreignId('business_file_id')->nullable()->constrained('business_files')->nullOnDelete();
            $table->string('image_url', 1000)->nullable();
            $table->string('thumbnail_url', 1000)->nullable();
            $table->string('alt_text', 255)->nullable();
            $table->string('query_used', 255)->nullable();
            $table->string('provider', 60)->nullable();
            $table->string('license', 150)->nullable();
            $table->string('attribution_text', 500)->nullable();
            $table->string('source_page_url', 1000)->nullable();
            $table->boolean('is_illustrative_stock')->default(false);
            $table->string('retrieval_status', 30)->default('success');
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index(['website_id', 'target_type', 'target_key']);
            $table->index(['website_id', 'source_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_media');
    }
};
