<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\JobListing;
use App\Models\JobMatch;
use App\Services\JobMatchingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class JobPostingController extends Controller
{
    /**
     * Public portal endpoint listing active/published jobs without authentication.
     */
    public function index(): JsonResponse
    {
        $jobs = JobListing::query()
            ->where('status', 'active')
            ->latest()
            ->get(['id', 'title', 'company', 'location', 'required_skills', 'status', 'expires_at', 'created_at']);

        return response()->json([
            'success' => true,
            'jobs' => $jobs,
        ]);
    }

    /**
     * Create a new job posting (employer or admin only).
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!in_array($user->role, ['employer', 'admin'], true)) {
            return response()->json(['message' => 'Only employers or admins can post jobs.'], 403);
        }

        $validated = $request->validate([
            'title' => 'required|string|min:3|max:200',
            'company' => 'required|string|min:2|max:150',
            'location' => 'nullable|string|max:150',
            'required_skills' => 'required|array|min:1',
            'required_skills.*' => 'required|string|max:80',
            'status' => 'nullable|in:active,inactive,expired',
            'expires_at' => 'nullable|date',
        ]);

        $job = JobListing::create([
            'employer_id' => $user->id,
            'title' => $validated['title'],
            'company' => $validated['company'],
            'location' => $validated['location'] ?? null,
            'required_skills' => array_values($validated['required_skills']),
            'status' => $validated['status'] ?? 'active',
            'expires_at' => $validated['expires_at'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Job posting created successfully',
            'job' => $job,
        ], 201);
    }

    /**
     * Calculate and store a job match score for the authenticated user.
     */
    public function match(Request $request, JobListing $job, JobMatchingService $matcher): JsonResponse
    {
        $validated = $request->validate([
            'skills' => 'required|array',
            'skills.*' => 'required|string|max:80',
        ]);

        $result = $matcher->calculate($validated['skills'], $job->required_skills ?? []);

        $record = JobMatch::updateOrCreate(
            ['user_id' => $request->user()->id, 'job_listing_id' => $job->id],
            ['match_score' => $result['score'], 'status' => 'matched']
        );

        return response()->json([
            'success' => true,
            'match' => $record,
            'score' => $result['score'],
            'matched_skills' => $result['matched_skills'],
            'missing_skills' => $result['missing_skills'],
        ]);
    }

    /**
     * Return authenticated user's matches ordered by score (uses idx_job_matches_user_score).
     */
    public function myMatches(Request $request): JsonResponse
    {
        $matches = JobMatch::query()
            ->with('jobListing:id,title,company,location,status')
            ->where('user_id', $request->user()->id)
            ->orderByDesc('match_score')
            ->take(50)
            ->get(['id', 'user_id', 'job_listing_id', 'match_score', 'status', 'created_at']);

        return response()->json([
            'success' => true,
            'matches' => $matches,
        ]);
    }
}
