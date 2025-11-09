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
        Schema::table('reviews', function (Blueprint $table) {
            $table->boolean('is_verified')->default(false)->after('status');
            $table->unsignedInteger('flag_count')->default(0)->after('is_verified');
            $table->boolean('is_hidden')->default(false)->after('flag_count');
            $table->timestamp('last_edited_at')->nullable()->after('is_hidden');
            $table->text('edit_reason')->nullable()->after('last_edited_at');
            
            $table->index('is_verified');
            $table->index('is_hidden');
            $table->index('flag_count');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            $table->dropIndex(['is_verified']);
            $table->dropIndex(['is_hidden']);
            $table->dropIndex(['flag_count']);
            $table->dropColumn([
                'is_verified', 
                'flag_count', 
                'is_hidden', 
                'last_edited_at',
                'edit_reason'
            ]);
        });
    }
};