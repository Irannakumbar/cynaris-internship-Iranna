<?php

namespace App\Services;

use App\Models\CiaSearchLog;
use App\Models\User;
use Illuminate\Support\Facades\Http;

/**
 * Integrates Laravel with the ChromaDB semantic internship matching microservice.
 */
class InternshipMatchingService
{
    protected function client()
    {
        $baseUrl = rtrim((string) config('services.crewai.url', 'http://127.0.0.1:8010'), '/');
        $serviceKey = (string) config('services.crewai.api_key', '');
        $timeout = max(5, min(60, (int) config('services.crewai.timeout', 30)));

        $req = Http::baseUrl($baseUrl)->timeout($timeout)->connectTimeout(min(10, $timeout));
        if ($serviceKey !== '') {
            $req = $req->withHeaders(['X-Service-Key' => $serviceKey]);
        }

        return $req;
    }

    public function health(): array
    {
        try {
            $res = $this->client()->get('/internships/health');
            return $res->successful()
                ? array_merge(['success' => true], $res->json() ?? [])
                : ['success' => false, 'ok' => false, 'error' => 'ChromaDB service unavailable.'];
        } catch (\Throwable) {
            return ['success' => false, 'ok' => false, 'error' => 'ChromaDB service unreachable.'];
        }
    }

    public function listRoles(): array
    {
        $res = $this->client()->get('/internships/roles');
        if (!$res->successful()) {
            return ['success' => false, 'status' => 502, 'error' => 'Failed to load internship roles.'];
        }
        return array_merge(['status' => 200], $res->json() ?? []);
    }

    public function getRole(string $roleId): array
    {
        $res = $this->client()->get('/internships/roles/' . urlencode($roleId));
        if ($res->status() === 404) {
            return ['success' => false, 'status' => 404, 'error' => "Role '{$roleId}' not found."];
        }
        if (!$res->successful()) {
            return ['success' => false, 'status' => 502, 'error' => 'Failed to fetch role details.'];
        }
        return array_merge(['status' => 200], $res->json() ?? []);
    }

    public function seedRoles(): array
    {
        $res = $this->client()->post('/internships/seed');
        if (!$res->successful()) {
            return ['success' => false, 'status' => 502, 'error' => 'Failed to seed ChromaDB roles.'];
        }
        return array_merge(['status' => 200], $res->json() ?? []);
    }

    public function match(User $user, array $payload): array
    {
        $skills = array_values(array_filter(array_map('trim', (array) ($payload['skills'] ?? []))));
        if (empty($skills)) {
            return [
                'success' => false,
                'status' => 422,
                'error' => 'Please provide at least one technical skill to match internships.',
            ];
        }

        $body = [
            'candidate_name' => '', // Omit PII from external vector query.
            'skills' => $skills,
            'languages' => array_values((array) ($payload['languages'] ?? [])),
            'frameworks' => array_values((array) ($payload['frameworks'] ?? [])),
            'databases' => array_values((array) ($payload['databases'] ?? [])),
            'ai_ml_knowledge' => array_values((array) ($payload['ai_ml_knowledge'] ?? [])),
            'education' => trim((string) ($payload['education'] ?? '')),
            'projects' => array_values((array) ($payload['projects'] ?? [])),
            'experience' => trim((string) ($payload['experience'] ?? 'Fresher')),
            'interests' => array_values((array) ($payload['interests'] ?? [])),
            'preferred_roles' => array_values((array) ($payload['preferred_roles'] ?? [])),
            'preferred_location' => trim((string) ($payload['preferred_location'] ?? '')),
            'work_mode' => trim((string) ($payload['work_mode'] ?? '')),
        ];

        try {
            $res = $this->client()->post('/internships/match', $body);
            if (!$res->successful()) {
                CiaSearchLog::create([
                    'user_id' => $user->id,
                    'search_type' => 'internship_match',
                    'input_snapshot' => $body,
                    'provider' => 'chromadb',
                    'status' => 'failed',
                    'error_message' => 'http_' . $res->status(),
                ]);
                return ['success' => false, 'status' => 502, 'error' => 'Internship matching service is unavailable.'];
            }

            $data = $res->json() ?? [];
            $matches = $data['matches'] ?? [];

            CiaSearchLog::create([
                'user_id' => $user->id,
                'search_type' => 'internship_match',
                'input_snapshot' => $body,
                'response_payload' => $matches,
                'provider' => 'chromadb',
                'model' => (string) ($data['engine'] ?? 'chromadb_cosine_weighted_v1'),
                'status' => 'success',
            ]);

            return [
                'success' => true,
                'status' => 200,
                'engine' => (string) ($data['engine'] ?? 'chromadb_cosine_weighted_v1'),
                'total_roles_searched' => (int) ($data['total_roles_searched'] ?? count($matches)),
                'matches' => array_slice($matches, 0, 5),
            ];
        } catch (\Throwable $e) {
            CiaSearchLog::create([
                'user_id' => $user->id,
                'search_type' => 'internship_match',
                'input_snapshot' => $body,
                'provider' => 'chromadb',
                'status' => 'failed',
                'error_message' => class_basename($e),
            ]);
            return ['success' => false, 'status' => 502, 'error' => 'Internship matching service is temporarily unreachable.'];
        }
    }
}
