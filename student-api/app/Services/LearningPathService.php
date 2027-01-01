<?php

namespace App\Services;

use App\Models\LearningPath;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class LearningPathService
{
    /**
     * Call the Python LangGraph service to generate a validated 8-week roadmap and store it.
     */
    public function generateForUser(User $user, array $payload): LearningPath
    {
        $baseUrl = (string) config('services.crewai.url', 'http://127.0.0.1:8010');
        $apiKey = (string) config('services.crewai.api_key', '');
        $timeout = (int) config('services.crewai.timeout', 45);

        $headers = ['Accept' => 'application/json'];
        if ($apiKey !== '') {
            $headers['X-Service-Key'] = $apiKey;
        }

        try {
            $response = Http::withHeaders($headers)
                ->timeout($timeout)
                ->post($baseUrl . '/learning-path/generate', [
                    'career_goal' => $payload['career_goal'],
                    'current_skills' => $payload['current_skills'],
                    'experience_level' => $payload['experience_level'] ?? 'Beginner',
                    'daily_hours' => (float) ($payload['daily_hours'] ?? 2.0),
                    'focus_areas' => $payload['focus_areas'] ?? [],
                ]);
        } catch (ConnectionException $e) {
            throw new RuntimeException('Learning path workflow service is currently unreachable.');
        }

        if (! $response->successful()) {
            $detail = (string) ($response->json('detail') ?? 'Failed to generate learning path.');
            throw new RuntimeException($detail, $response->status() ?: 502);
        }

        $data = $response->json();
        $weeks = $data['weeks'] ?? null;

        if (! is_array($weeks) || count($weeks) !== 8) {
            throw new RuntimeException('Learning path service did not return a valid 8-week roadmap.');
        }

        return LearningPath::create([
            'user_id' => $user->id,
            'career_goal' => (string) ($data['career_goal'] ?? $payload['career_goal']),
            'experience_level' => (string) ($payload['experience_level'] ?? 'Beginner'),
            'daily_hours' => (float) ($payload['daily_hours'] ?? 2.0),
            'duration_weeks' => count($weeks),
            'provider' => (string) ($data['provider'] ?? 'langgraph_groq'),
            'model' => isset($data['model']) ? (string) $data['model'] : null,
            'assessment' => is_array($data['assessment'] ?? null) ? $data['assessment'] : [],
            'skill_gaps' => is_array($data['skill_gaps'] ?? null) ? $data['skill_gaps'] : [],
            'weeks' => $weeks,
            'mermaid_timeline' => (string) ($data['mermaid_timeline'] ?? ''),
            'completed_days' => [],
            'final_outcome' => isset($data['final_outcome']) ? (string) $data['final_outcome'] : null,
        ]);
    }

    /**
     * Toggle or set completion state for a specific day key (e.g. "W1D1").
     */
    public function updateDayProgress(LearningPath $learningPath, string $dayKey, bool $completed): LearningPath
    {
        $days = array_values(array_unique($learningPath->completed_days ?? []));

        if ($completed && ! in_array($dayKey, $days, true)) {
            $days[] = $dayKey;
        } elseif (! $completed) {
            $days = array_values(array_filter($days, fn (string $k) => $k !== $dayKey));
        }

        sort($days);
        $learningPath->completed_days = $days;
        $learningPath->save();

        return $learningPath;
    }
}
