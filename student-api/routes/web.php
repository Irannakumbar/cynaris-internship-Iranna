<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\Api\CiaController;
use App\Http\Controllers\Api\InternshipController;
use App\Http\Controllers\Api\LearningPathController;
use App\Http\Controllers\Api\ResumeController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware(['auth', 'admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/dashboard', [AdminController::class, 'dashboard'])->name('dashboard');
    });

// W9D1: CIA Career Intelligence Mode — 7 sub-route architecture stubs (no implementation yet).
Route::middleware('auth')
    ->prefix('cia/career')
    ->name('cia.career.')
    ->group(function () {
        $stub = fn (string $name) => response()->json([
            'status' => 'planned',
            'route' => $name,
            'message' => 'Architecture stub defined for W9D1; implementation pending.',
        ], 501);

        Route::get('/profile', fn () => $stub('cia.career.profile'))->name('profile');
        Route::post('/skills-gap', fn () => $stub('cia.career.skills-gap'))->name('skills-gap');
        Route::get('/roadmap', fn () => $stub('cia.career.roadmap'))->name('roadmap');
        Route::post('/resume-review', fn () => $stub('cia.career.resume-review'))->name('resume-review');
        Route::post('/interview-prep', fn () => $stub('cia.career.interview-prep'))->name('interview-prep');
        Route::get('/job-recommendations', fn () => $stub('cia.career.job-recommendations'))->name('job-recommendations');
        Route::get('/progress', fn () => $stub('cia.career.progress'))->name('progress');
    });

// W9D2 Module 1: Skill Gap Analysis endpoint + Chart.js radar UI tab.
Route::middleware('auth')
    ->prefix('candidate/cia/career')
    ->name('candidate.cia.career.')
    ->group(function () {
        Route::get('/', [CiaController::class, 'careerTab'])->name('index');
        Route::post('/skill-gap', [CiaController::class, 'skillGap'])->name('skill-gap');
        Route::post('/recommendations', [CiaController::class, 'recommendations'])->name('recommendations');
        Route::post('/internships/match', [InternshipController::class, 'match'])->name('internships.match');
        Route::post('/learning-path/generate', [LearningPathController::class, 'generate'])->name('learning-path.generate');
        Route::get('/learning-path/{id}', [LearningPathController::class, 'show'])->whereNumber('id')->name('learning-path.show');
        Route::get('/learning-path/{id}/gaps', [LearningPathController::class, 'gaps'])->whereNumber('id')->name('learning-path.gaps');
        Route::get('/learning-path/{id}/progress', [LearningPathController::class, 'progress'])->whereNumber('id')->name('learning-path.progress');
        Route::patch('/learning-path/{id}/progress', [LearningPathController::class, 'updateProgress'])->whereNumber('id')->name('learning-path.progress.update');
        Route::post('/resume/upload', [ResumeController::class, 'upload'])->name('resume.upload');
        Route::post('/resume/analyze', [ResumeController::class, 'analyze'])->name('resume.analyze');
        Route::get('/resume/history', [ResumeController::class, 'history'])->name('resume.history');
    });