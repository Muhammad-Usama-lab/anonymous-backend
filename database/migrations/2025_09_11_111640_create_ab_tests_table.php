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
        Schema::create('ab_tests', function (Blueprint $table) {
            $table->id();
            $table->string('feature_flag_key');
            $table->foreign('feature_flag_key')->references('key')->on('feature_flags')->onDelete('cascade');
            $table->string('name');
            $table->integer('rollout_percentage')->default(0); // 0-100
            $table->json('target_audience')->nullable(); // user criteria for targeting
            $table->json('success_metrics')->nullable(); // metrics to track
            $table->timestamp('start_date')->nullable();
            $table->timestamp('end_date')->nullable();
            $table->enum('status', ['active', 'paused', 'completed'])->default('paused');
            $table->timestamps();
            
            // Indexes for performance
            $table->index(['feature_flag_key', 'status']);
            $table->index(['status', 'start_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ab_tests');
    }
};
