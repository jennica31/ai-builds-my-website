<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->constrained()->cascadeOnDelete();
            $table->string('slug', 191);
            $table->string('action', 30);
            $table->unsignedInteger('version_number');
            $table->json('validation_warnings')->nullable();
            $table->foreignId('acted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('acted_at');
            $table->timestamps();

            $table->index(['website_id', 'acted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publications');
    }
};

