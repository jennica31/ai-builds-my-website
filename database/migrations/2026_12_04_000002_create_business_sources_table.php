<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('source_type', 50);
            $table->string('source_url', 1000)->nullable();
            $table->string('source_label', 255);
            $table->string('retrieval_status', 40)->default('pending');
            $table->longText('retrieved_content')->nullable();
            $table->json('retrieval_metadata')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('retrieved_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'source_type']);
            $table->index(['business_id', 'retrieval_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_sources');
    }
};

