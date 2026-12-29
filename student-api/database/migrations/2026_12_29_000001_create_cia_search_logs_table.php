<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cia_search_logs')) {
            return;
        }

        Schema::create('cia_search_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('search_type', 50)->index(); // e.g., career_recommendation, skill_gap
            $table->json('input_snapshot')->nullable();
            $table->json('response_payload')->nullable();
            $table->string('provider', 40)->default('crewai');
            $table->string('model', 120)->nullable();
            $table->string('status', 20)->default('success')->index(); // success, failed
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'search_type', 'created_at'], 'idx_cia_logs_user_type_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cia_search_logs');
    }
};
