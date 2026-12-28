<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\StudentController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CourseController;
use App\Http\Controllers\Api\EnrollmentController;
use App\Http\Controllers\Api\JobPostingController;
use App\Http\Controllers\Api\CiaController;

// Public authentication routes
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

// Public job portal (no authentication required)
Route::get('/jobs', [JobPostingController::class, 'index']);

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

});