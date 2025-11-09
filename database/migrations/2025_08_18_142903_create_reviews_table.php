<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('provider_id')->constrained()->onDelete('cascade');
            $table->text('body');
            $table->string('media_local_uri')->nullable();
            $table->boolean('is_verified_evidence')->default(false);
            $table->date('service_date')->nullable();
            $table->integer('professionalism_rating')->nullable();
            $table->integer('quality_rating')->nullable();
            $table->integer('value_rating')->nullable();
            $table->integer('communication_rating')->nullable();
            $table->enum('status', ['published', 'hidden', 'reported'])->default('published');
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reviews');
    }
};
