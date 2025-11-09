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
        Schema::create('providers', function (Blueprint $table) {
            $table->id();
            $table->string('handle')->unique();
            $table->string('display_name');
            $table->string('location_text')->nullable();
            $table->boolean('is_claimed')->default(false);
            $table->integer('community_member_count')->default(0);
            $table->decimal('rating_positive_pct', 5, 2)->default(0);
            $table->integer('reviews_count')->default(0);
            $table->string('gallery_preview')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('providers');
    }
};
