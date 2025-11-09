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
        Schema::create('feature_flag_history', function (Blueprint $table) {
            $table->id();
            $table->string('feature_flag_key');
            $table->foreign('feature_flag_key')->references('key')->on('feature_flags')->onDelete('cascade');
            $table->unsignedBigInteger('changed_by');
            $table->foreign('changed_by')->references('id')->on('users')->onDelete('cascade');
            $table->json('old_value')->nullable();
            $table->json('new_value');
            $table->string('action'); // created, updated, deleted
            $table->text('notes')->nullable();
            $table->timestamps();
            
            // Indexes for performance
            $table->index(['feature_flag_key', 'created_at']);
            $table->index(['changed_by', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('feature_flag_history');
    }
};
