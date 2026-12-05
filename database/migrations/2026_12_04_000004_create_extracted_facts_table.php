<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('extracted_facts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_id')->nullable()->constrained('business_sources')->nullOnDelete();
            $table->string('fact_key', 100);
            $table->string('fact_label', 150);
            $table->text('fact_value')->nullable();
            $table->json('structured_value')->nullable();
            $table->string('confidence_level', 20)->default('medium');
            $table->string('verification_status', 40)->default('extracted');
            $table->text('owner_note')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'fact_key']);
            $table->index(['business_id', 'verification_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('extracted_facts');
    }
};

