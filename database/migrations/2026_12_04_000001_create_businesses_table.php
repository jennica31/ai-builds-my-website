<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('businesses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 191);
            $table->string('city', 120);
            $table->string('category', 120)->nullable();
            $table->text('description')->nullable();
            $table->text('address')->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('email', 191)->nullable();
            $table->string('website_url', 500)->nullable();
            $table->string('instagram_url', 500)->nullable();
            $table->string('facebook_url', 500)->nullable();
            $table->string('linkedin_url', 500)->nullable();
            $table->json('other_social_links')->nullable();
            $table->string('google_business_url', 500)->nullable();
            $table->unsignedTinyInteger('onboarding_step')->default(1);
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['name', 'city']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('businesses');
    }
};

