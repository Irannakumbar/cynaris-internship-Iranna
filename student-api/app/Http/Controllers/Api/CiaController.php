<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\AdminController;
use App\Http\Controllers\Controller;
use App\Models\JobListing;
use App\Models\JobMatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
}
