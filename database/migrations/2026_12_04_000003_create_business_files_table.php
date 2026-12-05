<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_id')->nullable()->constrained('business_sources')->nullOnDelete();
            $table->string('file_category', 50);
            $table->string('original_filename', 255);
            $table->string('stored_path', 500);
            $table->string('storage_disk', 40)->default('local');
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('file_size');
            $table->string('extraction_status', 40)->default('pending');
            $table->longText('extracted_text')->nullable();
            $table->json('ai_observations')->nullable();
            $table->text('error_message')->nullable();
            $table->boolean('approved_for_website')->default(false);
            $table->timestamps();

            $table->index(['business_id', 'file_category']);
            $table->index(['business_id', 'approved_for_website']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_files');
    }
};

