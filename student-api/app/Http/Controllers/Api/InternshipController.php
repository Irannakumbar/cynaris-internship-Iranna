<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\InternshipMatchingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InternshipController extends Controller
{
    public function health(InternshipMatchingService $service): JsonResponse
    {
        $result = $service->health();
        return response()->json($result, !empty($result['ok']) ? 200 : 503);
    }

    public function roles(InternshipMatchingService $service): JsonResponse
    {
        $result = $service->listRoles();
        return response()->json($result, $result['status'] ?? 200);
    }

    public function show(string $roleId, InternshipMatchingService $service): JsonResponse
    {
        $result = $service->getRole($roleId);
        return response()->json($result, $result['status'] ?? 200);
    }

    public function seed(Request $request, InternshipMatchingService $service): JsonResponse
    {
        if ($request->user()?->role !== 'admin') {
            return response()->json(['success' => false, 'message' => 'Admin access required.'], 403);
        }
        $result = $service->seedRoles();
        return response()->json($result, $result['status'] ?? 200);
    }

    public function match(Request $request, InternshipMatchingService $service): JsonResponse
    {
        $validated = $request->validate([
            'skills' => 'required|array|min:1|max:50',
            'skills.*' => 'string|max:80',
            'education' => 'nullable|string|max:200',
            'projects' => 'nullable|array|max:20',
            'interests' => 'nullable|array|max:20',
            'experience' => 'nullable|string|max:200',
            'preferred_roles' => 'nullable|array|max:10',
            'preferred_location' => 'nullable|string|max:100',
            'work_mode' => 'nullable|string|max:40',
        ]);

        $result = $service->match($request->user(), $validated);
        return response()->json($result, $result['status'] ?? 200);
    }
}
