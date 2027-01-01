<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\StudentController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CourseController;
use App\Http\Controllers\Api\EnrollmentController;
use App\Http\Controllers\Api\JobPostingController;
use App\Http\Controllers\Api\CiaController;
use App\Http\Controllers\Api\InternshipController;
use App\Http\Controllers\Api\LearningPathController;
use App\Http\Controllers\Api\ResumeController;

// Public authentication routes
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

// Public job portal & ChromaDB internship catalog/health
Route::get('/jobs', [JobPostingController::class, 'index']);
Route::get('/internships/health', [InternshipController::class, 'health']);
Route::get('/internships/roles', [InternshipController::class, 'roles']);
Route::get('/internships/roles/{role_id}', [InternshipController::class, 'show']);

// Protected routes
Route::middleware('auth:sanctum')->group(function () {

    Route::post('/logout', [AuthController::class, 'logout']);

    Route::apiResource('students', StudentController::class);
    Route::apiResource('courses', CourseController::class);
    Route::post('/enrollments', [EnrollmentController::class, 'store']);
    Route::get('/students/{student}/enrollments', [EnrollmentController::class, 'show']);
    Route::delete('/students/{student}/enrollments/{course}', [EnrollmentController::class, 'destroy']);

    // Job posting & matching
    Route::post('/jobs', [JobPostingController::class, 'store']);
    Route::post('/jobs/{job}/match', [JobPostingController::class, 'match']);
    Route::get('/my-matches', [JobPostingController::class, 'myMatches']);

    // CIA Career Intelligence endpoint
    Route::get('/cia/insights', [CiaController::class, 'insights']);

    // W9D4 ChromaDB Internship Matching
    Route::post('/internships/match', [InternshipController::class, 'match']);
    Route::post('/internships/seed', [InternshipController::class, 'seed']);

    // W9D5 LangGraph 8-Week Learning Path Generator
    Route::post('/cia/career/learning-path/generate', [LearningPathController::class, 'generate']);
    Route::get('/cia/career/learning-path/{id}', [LearningPathController::class, 'show'])->whereNumber('id');
    Route::get('/cia/career/learning-path/{id}/gaps', [LearningPathController::class, 'gaps'])->whereNumber('id');
    Route::get('/cia/career/learning-path/{id}/progress', [LearningPathController::class, 'progress'])->whereNumber('id');
    Route::patch('/cia/career/learning-path/{id}/progress', [LearningPathController::class, 'updateProgress'])->whereNumber('id');

    // W10D1 Resume Intelligence (Docling + Groq ATS Scoring)
    Route::post('/career/resume/upload', [ResumeController::class, 'upload']);
    Route::post('/career/resume/analyze', [ResumeController::class, 'analyze']);
    Route::get('/career/resume/history', [ResumeController::class, 'history']);

});