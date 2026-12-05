<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('source_conflicts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('fact_key', 100);
            $table->string('fact_label', 150);
            $table->json('candidate_facts');
            $table->string('resolution_status', 30)->default('unresolved');
            $table->foreignId('resolved_fact_id')->nullable()->constrained('extracted_facts')->nullOnDelete();
            $table->text('resolved_value')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'resolution_status']);
            $table->index(['business_id', 'fact_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('source_conflicts');
    }
};

