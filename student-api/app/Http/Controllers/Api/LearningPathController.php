<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LearningPath;
use App\Services\LearningPathService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class LearningPathController extends Controller
{
    public function __construct(private readonly LearningPathService $service)
    {
    }

    public function generate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'career_goal' => ['required', 'string', 'min:3', 'max:150'],
            'current_skills' => ['required', 'array', 'min:1', 'max:25'],
            'current_skills.*.name' => ['required', 'string', 'min:1', 'max:60'],
            'current_skills.*.level' => ['required', 'string', 'in:Beginner,Intermediate,Advanced'],
            'experience_level' => ['nullable', 'string', 'in:Beginner,Intermediate,Advanced'],
            'daily_hours' => ['nullable', 'numeric', 'min:0.5', 'max:12'],
            'focus_areas' => ['nullable', 'array', 'max:10'],
            'focus_areas.*' => ['string', 'max:80'],
        ]);

        try {
            $path = $this->service->generateForUser($request->user(), $validated);
        } catch (RuntimeException $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 503);
        }

        return response()->json([
            'success' => true,
            'learning_path' => $path,
            'progress' => $path->progressSummary(),
        ], 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $path = $this->findOwnedOrFail($request, $id);

        return response()->json([
            'success' => true,
            'learning_path' => $path,
            'progress' => $path->progressSummary(),
        ]);
    }

    public function gaps(Request $request, int $id): JsonResponse
    {
        $path = $this->findOwnedOrFail($request, $id);

        return response()->json([
            'success' => true,
            'learning_path_id' => $path->id,
            'career_goal' => $path->career_goal,
            'assessment' => $path->assessment ?? [],
            'skill_gaps' => $path->skill_gaps ?? [],
        ]);
    }

    public function progress(Request $request, int $id): JsonResponse
    {
        $path = $this->findOwnedOrFail($request, $id);

        return response()->json([
            'success' => true,
            'progress' => $path->progressSummary(),
        ]);
    }

    public function updateProgress(Request $request, int $id): JsonResponse
    {
        $path = $this->findOwnedOrFail($request, $id);

        $validated = $request->validate([
            'day_key' => ['required', 'string', 'regex:/^W[1-8]D[1-7]$/'],
            'completed' => ['required', 'boolean'],
        ]);

        $updated = $this->service->updateDayProgress(
            $path,
            $validated['day_key'],
            (bool) $validated['completed']
        );

        return response()->json([
            'success' => true,
            'progress' => $updated->progressSummary(),
        ]);
    }

    private function findOwnedOrFail(Request $request, int $id): LearningPath
    {
        $path = LearningPath::findOrFail($id);
        abort_unless((int) $path->user_id === (int) $request->user()->id, 403, 'Forbidden.');

        return $path;
    }
}
