<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resume_analyses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('original_filename', 255);
            $table->string('storage_path', 255);
            $table->unsignedInteger('file_size_bytes')->default(0);
            $table->string('extractor', 50)->default('docling');
            $table->json('extracted_data');
            $table->string('job_title', 150)->nullable();
            $table->longText('job_description')->nullable();
            $table->unsignedTinyInteger('keyword_match_score')->nullable();
            $table->unsignedTinyInteger('formatting_score')->nullable();
            $table->unsignedTinyInteger('experience_score')->nullable();
            $table->unsignedTinyInteger('skills_match_score')->nullable();
            $table->unsignedTinyInteger('overall_score')->nullable();
            $table->json('analysis_result')->nullable();
            $table->string('status', 30)->default('extracted');
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resume_analyses');
    }
};
