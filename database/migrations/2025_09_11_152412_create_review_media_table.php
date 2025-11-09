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
        Schema::create('review_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('review_id')->constrained()->cascadeOnDelete();
            $table->string('type'); // image, video, document
            $table->string('original_name');
            $table->string('file_path');
            $table->string('url');
            $table->string('thumbnail_url')->nullable();
            $table->integer('file_size'); // in bytes
            $table->string('mime_type');
            $table->integer('order')->default(0);
            $table->boolean('is_verified')->default(false);
            $table->timestamps();
            
            $table->index(['review_id', 'order']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('review_media');
    }
};
