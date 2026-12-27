<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_matches', function (Blueprint $table) {
            $table->index(['user_id', 'match_score'], 'idx_job_matches_user_score');
        });

        Schema::table('job_listings', function (Blueprint $table) {
            $table->index(['status', 'created_at'], 'idx_job_listings_status_created');
        });
    }

    public function down(): void
    {
        Schema::table('job_matches', function (Blueprint $table) {
            $table->dropIndex('idx_job_matches_user_score');
        });

        Schema::table('job_listings', function (Blueprint $table) {
            $table->dropIndex('idx_job_listings_status_created');
        });
    }
};
