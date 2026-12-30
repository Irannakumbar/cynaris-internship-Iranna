<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\AdminController;
use App\Http\Controllers\Controller;
use App\Models\JobListing;
use App\Models\JobMatch;
use App\Services\CareerRecommendationService;
use App\Services\SkillGapService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CiaController extends Controller
{
    /**
     * Return authenticated CIA Career Intelligence summary (zero sensitive user fields).
     */
    public function insights(Request $request, AdminController $admin): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'success' => true,
            'user_role' => $user->role,
            'metrics' => [
                'active_jobs' => JobListing::where('status', 'active')->count(),
                'my_matches' => JobMatch::where('user_id', $user->id)->count(),
            ],
            'top_skills' => $admin->calculateTopDemandedSkills(5),
        ]);
    }

    /**
     * W9D2 Module 1: Skill Gap Analysis returning {gaps[], score, priority_learning[], radar}.
     */
    public function skillGap(Request $request, SkillGapService $service): JsonResponse
    {
        $validated = $request->validate([
            'target_role' => 'required|string|min:2|max:120',
            'skills' => 'nullable|array',
            'skills.*' => 'string|max:80',
        ]);

        $analysis = $service->analyze(
            $request->user(),
            $validated['target_role'],
            $validated['skills'] ?? []
        );

        return response()->json([
            'success' => true,
            'target_role' => $analysis['target_role'],
            'gaps' => $analysis['gaps'],
            'score' => $analysis['score'],
            'priority_learning' => $analysis['priority_learning'],
            'radar' => $analysis['radar'],
            'provider' => $analysis['provider'],
            'profile' => $analysis['profile'],
        ]);
    }

    /**
     * Render the CIA Career tab with a Chart.js skill-gap radar chart.
     */
    public function careerTab(Request $request, SkillGapService $service): View
    {
        $targetRole = (string) $request->query('target_role', 'Full Stack Developer');
        $analysis = $service->analyze($request->user(), $targetRole);

        return view('cia.career', [
            'analysis' => $analysis,
            'target_role' => $targetRole,
        ]);
    }

    /**
     * W9D3 Module 2: Generate exactly 3 CrewAI career recommendations and log to cia_search_logs.
     */
    public function recommendations(Request $request, CareerRecommendationService $service): JsonResponse
    {
        $validated = $request->validate([
            'education' => 'nullable|string|max:200',
            'experience_years' => 'nullable|numeric|min:0|max:50',
            'skills' => 'nullable|array|max:40',
            'projects' => 'nullable|array|max:15',
            'interests' => 'nullable|array|max:15',
            'career_goals' => 'nullable|string|max:500',
            'skill_gaps' => 'nullable|array|max:25',
        ]);

        $result = $service->recommend($request->user(), $validated);

        if (!$result['success']) {
            return response()->json([
                'success' => false,
                'error' => $result['error'],
                'log_id' => $result['log_id'],
            ], $result['status_code']);
        }

        return response()->json([
            'success' => true,
            'provider' => $result['provider'],
            'model' => $result['model'],
            'recommendations' => $result['recommendations'],
            'log_id' => $result['log_id'],
        ]);
    }
}
