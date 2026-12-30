<?php

namespace App\Services;

use App\Models\CiaSearchLog;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Integrates Laravel with the Python CrewAI Career Recommendation microservice.
 */
class CareerRecommendationService
{
    public function __construct(protected SkillGapService $skillGapService)
    {
    }

    /**
     * Request exactly 3 career recommendations from CrewAI and persist the log in cia_search_logs.
     *
     * @return array{success: bool, status_code: int, provider?: string, model?: string, recommendations?: array, error?: string, log_id: int|null}
     */
    public function recommend(User $user, array $input): array
    {
        $profile = $this->skillGapService->buildSkillProfile($user, []);
        $skillEntries = $this->normalizeSkillEntries($input['skills'] ?? [], $profile['skills']);

        if (empty($skillEntries)) {
            return [
                'success' => false,
                'status_code' => 422,
                'error' => 'Please provide at least one technical skill before requesting career recommendations.',
                'log_id' => null,
            ];
        }

        $payload = [
            'candidate_id' => (string) $user->id,
            'education' => trim((string) ($input['education'] ?? '')),
            'experience_years' => (float) ($input['experience_years'] ?? 0),
            'skills' => $skillEntries,
            'projects' => array_values(array_slice($input['projects'] ?? [], 0, 10)),
            'interests' => array_values(array_slice($input['interests'] ?? [], 0, 10)),
            'career_goals' => trim((string) ($input['career_goals'] ?? '')),
            'skill_gaps' => array_values(array_slice($input['skill_gaps'] ?? [], 0, 20)),
            'average_score' => (float) $profile['average_score'],
        ];

        $baseUrl = rtrim((string) config('services.crewai.url', 'http://127.0.0.1:8010'), '/');
        $serviceKey = (string) config('services.crewai.api_key', '');
        $timeout = max(5, min(90, (int) config('services.crewai.timeout', 45)));

        try {
            $request = Http::timeout($timeout)->connectTimeout(min(10, $timeout));
            if ($serviceKey !== '') {
                $request = $request->withHeaders(['X-Service-Key' => $serviceKey]);
            }

            $response = $request->post("{$baseUrl}/recommendations", $payload);
            if (!$response->successful()) {
                return $this->logFailure($user, $payload, 'crewai_http_' . $response->status(), 'Career recommendation service returned an error.');
            }

            $data = $response->json();
            $recs = $data['recommendations'] ?? null;
            if (!is_array($recs) || count($recs) !== 3) {
                return $this->logFailure($user, $payload, 'invalid_recommendation_count', 'AI service returned an invalid recommendation payload.');
            }

            foreach ($recs as $rec) {
                if (!isset($rec['title'], $rec['suitability_score']) || !is_numeric($rec['suitability_score'])) {
                    return $this->logFailure($user, $payload, 'invalid_recommendation_schema', 'AI recommendation entry failed validation.');
                }
                $score = (float) $rec['suitability_score'];
                if ($score < 0 || $score > 100) {
                    return $this->logFailure($user, $payload, 'invalid_score_range', 'AI suitability score out of valid 0-100 range.');
                }
            }

            $log = CiaSearchLog::create([
                'user_id' => $user->id,
                'search_type' => 'career_recommendation',
                'input_snapshot' => $payload,
                'response_payload' => $recs,
                'provider' => (string) ($data['provider'] ?? 'crewai'),
                'model' => (string) ($data['model'] ?? ''),
                'status' => 'success',
                'error_message' => null,
            ]);

            return [
                'success' => true,
                'status_code' => 200,
                'provider' => $log->provider,
                'model' => $log->model,
                'recommendations' => array_values($recs),
                'log_id' => $log->id,
            ];
        } catch (\Throwable $e) {
            Log::warning('CrewAI recommendation request failed', [
                'user_id' => $user->id,
                'exception' => class_basename($e),
            ]);

            return $this->logFailure($user, $payload, class_basename($e), 'Career recommendation service is temporarily unavailable. Please try again.');
        }
    }

    protected function normalizeSkillEntries(array $submittedSkills, array $dbSkills): array
    {
        $entries = [];
        foreach ($submittedSkills as $skill) {
            if (is_array($skill) && !empty($skill['name'])) {
                $prof = isset($skill['proficiency']) ? max(0, min(10, (int) $skill['proficiency'])) : null;
                $entries[strtolower(trim((string) $skill['name']))] = [
                    'name' => trim((string) $skill['name']),
                    'proficiency' => $prof,
                ];
            } elseif (is_string($skill) && trim($skill) !== '') {
                $entries[strtolower(trim($skill))] = [
                    'name' => trim($skill),
                    'proficiency' => null,
                ];
            }
        }

        foreach ($dbSkills as $dbSkill) {
            $key = strtolower(trim((string) $dbSkill));
            if ($key !== '' && !isset($entries[$key])) {
                $entries[$key] = ['name' => trim((string) $dbSkill), 'proficiency' => null];
            }
        }

        return array_slice(array_values($entries), 0, 40);
    }

    protected function logFailure(User $user, array $payload, string $code, string $userMessage): array
    {
        $log = CiaSearchLog::create([
            'user_id' => $user->id,
            'search_type' => 'career_recommendation',
            'input_snapshot' => $payload,
            'response_payload' => null,
            'provider' => 'crewai',
            'model' => null,
            'status' => 'failed',
            'error_message' => $code,
        ]);

        return [
            'success' => false,
            'status_code' => 502,
            'error' => $userMessage,
            'log_id' => $log->id,
        ];
    }
}
