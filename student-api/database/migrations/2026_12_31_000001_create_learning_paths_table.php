<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_paths', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('career_goal', 150);
            $table->string('experience_level', 50)->default('Beginner');
            $table->decimal('daily_hours', 4, 1)->default(2.0);
            $table->unsignedTinyInteger('duration_weeks')->default(8);
            $table->string('provider', 60)->default('langgraph_groq');
            $table->string('model', 100)->nullable();
            $table->json('assessment')->nullable();
            $table->json('skill_gaps')->nullable();
            $table->json('weeks');
            $table->text('mermaid_timeline')->nullable();
            $table->json('completed_days')->nullable();
            $table->text('final_outcome')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('learning_paths');
    }
};
