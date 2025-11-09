<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddPerformanceIndexes extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        // Users table indexes
        Schema::table('users', function (Blueprint $table) {
            $table->index('points_total', 'idx_users_points_total');
            $table->index('role', 'idx_users_role');
            $table->index(['role', 'vip_until'], 'idx_users_role_vip_until');
            $table->index('created_at', 'idx_users_created_at');
        });

        // Reviews table indexes
        Schema::table('reviews', function (Blueprint $table) {
            $table->index(['provider_id', 'status'], 'idx_reviews_provider_status');
            $table->index(['user_id', 'created_at'], 'idx_reviews_user_date');
            $table->index('status', 'idx_reviews_status');
            $table->index('is_verified_evidence', 'idx_reviews_verified');
            $table->index('created_at', 'idx_reviews_created_at');
            $table->index(['status', 'created_at'], 'idx_reviews_status_date');
        });

        // Providers table indexes
        Schema::table('providers', function (Blueprint $table) {
            $table->index('rating_positive_pct', 'idx_providers_rating');
            $table->index('has_glamjury_approval', 'idx_providers_approved');
            $table->index('reviews_count', 'idx_providers_review_count');
            $table->index(['has_glamjury_approval', 'rating_positive_pct'], 'idx_providers_approval_rating');
        });

        // Point events table indexes
        Schema::table('point_events', function (Blueprint $table) {
            $table->index(['user_id', 'created_at'], 'idx_point_events_user_date');
            $table->index('action', 'idx_point_events_action');
        });

        // Review votes table indexes
        Schema::table('review_votes', function (Blueprint $table) {
            $table->index(['review_id', 'vote'], 'idx_review_votes_review_vote');
            $table->index('user_id', 'idx_review_votes_user');
        });

        // Review comments table indexes
        Schema::table('review_comments', function (Blueprint $table) {
            $table->index(['review_id', 'created_at'], 'idx_review_comments_review_date');
            $table->index('user_id', 'idx_review_comments_user');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('idx_users_points_total');
            $table->dropIndex('idx_users_role');
            $table->dropIndex('idx_users_role_vip_until');
            $table->dropIndex('idx_users_created_at');
        });

        Schema::table('reviews', function (Blueprint $table) {
            $table->dropIndex('idx_reviews_provider_status');
            $table->dropIndex('idx_reviews_user_date');
            $table->dropIndex('idx_reviews_status');
            $table->dropIndex('idx_reviews_verified');
            $table->dropIndex('idx_reviews_created_at');
            $table->dropIndex('idx_reviews_status_date');
        });

        Schema::table('providers', function (Blueprint $table) {
            $table->dropIndex('idx_providers_rating');
            $table->dropIndex('idx_providers_approved');
            $table->dropIndex('idx_providers_review_count');
            $table->dropIndex('idx_providers_approval_rating');
        });

        Schema::table('point_events', function (Blueprint $table) {
            $table->dropIndex('idx_point_events_user_date');
            $table->dropIndex('idx_point_events_action');
        });

        Schema::table('review_votes', function (Blueprint $table) {
            $table->dropIndex('idx_review_votes_review_vote');
            $table->dropIndex('idx_review_votes_user');
        });

        Schema::table('review_comments', function (Blueprint $table) {
            $table->dropIndex('idx_review_comments_review_date');
            $table->dropIndex('idx_review_comments_user');
        });
    }
}