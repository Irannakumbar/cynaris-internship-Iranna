<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ResumeAnalysis;
use App\Services\ResumeIntelligenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class ResumeController extends Controller
{
    public function __construct(private readonly ResumeIntelligenceService $service)
    {
    }

    public function upload(Request $request): JsonResponse
    {
        $maxKb = (int) ceil(((int) config('services.resume.max_file_size', 5 * 1024 * 1024)) / 1024);

        $request->validate([
            'resume' => ['required', 'file', 'mimes:pdf', 'max:' . $maxKb],
        ]);

        try {
            $record = $this->service->uploadAndExtract($request->user(), $request->file('resume'));
        } catch (RuntimeException $e) {
            $status = in_array($e->getCode(), [422, 503], true) ? $e->getCode() : 503;

            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], $status);
        }

        return response()->json([
            'success' => true,
            'resume' => $record,
        ], 201);
    }

    public function analyze(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'resume_id' => ['required', 'integer', 'exists:resume_analyses,id'],
            'job_description' => ['required', 'string', 'min:30', 'max:20000'],
            'job_title' => ['nullable', 'string', 'max:150'],
        ]);

        $record = ResumeAnalysis::findOrFail($validated['resume_id']);
        abort_unless((int) $record->user_id === (int) $request->user()->id, 403, 'Forbidden.');

        try {
            $updated = $this->service->analyzeAgainstJob(
                $record,
                $validated['job_description'],
                $validated['job_title'] ?? null
            );
        } catch (RuntimeException $e) {
            $status = in_array($e->getCode(), [422, 503], true) ? $e->getCode() : 503;

            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], $status);
        }

        return response()->json([
            'success' => true,
            'resume' => $updated,
            'analysis' => $updated->analysis_result,
        ]);
    }

    public function history(Request $request): JsonResponse
    {
        $records = ResumeAnalysis::where('user_id', $request->user()->id)
            ->latest()
            ->limit(20)
            ->get();

        return response()->json([
            'success' => true,
            'count' => $records->count(),
            'history' => $records,
        ]);
    }
}
