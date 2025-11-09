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
        Schema::create('provider_votes_snapshot', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained()->onDelete('cascade');
            $table->integer('slayed_count')->default(0);
            $table->integer('played_count')->default(0);
            $table->decimal('positive_pct', 5, 2)->default(0);
            $table->date('week_start');
            $table->timestamps();
            
            $table->unique(['provider_id', 'week_start']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('provider_votes_snapshot');
    }
};
