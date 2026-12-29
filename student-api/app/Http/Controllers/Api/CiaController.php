<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\AdminController;
use App\Http\Controllers\Controller;
use App\Models\JobListing;
use App\Models\JobMatch;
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
}
