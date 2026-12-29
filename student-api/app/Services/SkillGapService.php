<?php

namespace App\Services;

use App\Models\JobListing;
use App\Models\JobMatch;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\Http;

/**
 * W9D2 Module 1: Skill Gap Analysis pipeline.
 *
 * Queries the candidate's real DB progress (completed courses & match scores),
 * builds an anonymized skill profile, prompts Groq for structured gap JSON,
 * and falls back transparently to deterministic role-skill rules when AI is unavailable.
 */
class SkillGapService
{
    /** @var array<string, array<int, string>> Baseline target role skill maps for deterministic fallback. */
    private const ROLE_BENCHMARKS = [
        'full stack developer' => ['PHP', 'Laravel', 'JavaScript', 'React', 'SQL', 'Git', 'Docker'],
        'backend developer' => ['PHP', 'Laravel', 'SQL', 'PostgreSQL', 'REST API', 'Redis', 'Docker'],
        'frontend developer' => ['HTML', 'CSS', 'JavaScript', 'React', 'TypeScript', 'Git'],
        'data analyst' => ['Python', 'SQL', 'Excel', 'Statistics', 'Data Visualization'],
    ];

    /**
     * Build a PII-free skill profile array from the candidate's DB records.
     *
     * @return array{skills: array<int, string>, completed_courses: array<int, string>, average_score: float, match_count: int}
     */
    public function buildSkillProfile(User $user, array $extraSkills = []): array
    {
        $skillsMap = [];
        $addSkill = static function (string $raw) use (&$skillsMap): void {
            $clean = trim($raw);
            if ($clean === '') {
                return;
            }
            $skillsMap[strtolower($clean)] = $clean;
        };

        foreach ($extraSkills as $skill) {
            $addSkill((string) $skill);
        }

        // Gather completed courses linked to student record by email (when present).
        $completedCourses = [];
        $student = Student::query()
            ->with('courses:id,title')
            ->where('email', $user->email)
            ->first();

        if ($student && $student->relationLoaded('courses')) {
            foreach ($student->courses as $course) {
                $completedCourses[] = $course->title;
                $addSkill($course->title);
            }
        }

        // Gather match scores & required skills from candidate's recorded job matches.
        $matches = JobMatch::query()
            ->with('jobListing:id,title,required_skills')
            ->where('user_id', $user->id)
            ->get();

        $scores = [];
        foreach ($matches as $match) {
            $scores[] = (float) $match->match_score;
            if ((float) $match->match_score >= 60.0 && $match->jobListing && is_array($match->jobListing->required_skills)) {
                foreach ($match->jobListing->required_skills as $reqSkill) {
                    $addSkill((string) $reqSkill);
                }
            }
        }

        return [
            'skills' => array_values($skillsMap),
            'completed_courses' => $completedCourses,
            'average_score' => !empty($scores) ? round(array_sum($scores) / count($scores), 1) : 0.0,
            'match_count' => count($scores),
        ];
    }

    /**
     * Run skill gap analysis against target role via Groq, with rule-based fallback.
     *
     * @return array{target_role: string, gaps: array<int, string>, score: float, priority_learning: array<int, string>, radar: array{labels: array<int, string>, current: array<int, int>, target: array<int, int>}, provider: string, profile: array}
     */
    public function analyze(User $user, string $targetRole, array $extraSkills = []): array
    {
        $cleanRole = trim($targetRole);
        $profile = $this->buildSkillProfile($user, $extraSkills);
        $roleSkills = $this->resolveTargetSkills($cleanRole);

        $groqResult = $this->callGroq($cleanRole, $profile, $roleSkills);
        if ($groqResult !== null) {
            return [
                'target_role' => $cleanRole,
                'gaps' => $groqResult['gaps'],
                'score' => $groqResult['score'],
                'priority_learning' => $groqResult['priority_learning'],
                'radar' => $this->buildRadarData($roleSkills, $profile['skills']),
                'provider' => 'groq',
                'profile' => $profile,
            ];
        }

        return $this->buildRuleBasedAnalysis($cleanRole, $profile, $roleSkills);
    }

    /**
     * Call Groq Chat Completions API and strictly validate JSON structure.
     */
    protected function callGroq(string $targetRole, array $profile, array $roleSkills): ?array
    {
        $apiKey = trim((string) config('services.groq.api_key', env('GROQ_API_KEY', '')));
        if ($apiKey === '') {
            return null;
        }

        $model = (string) config('services.groq.model', env('GROQ_MODEL', 'llama-3.3-70b-versatile'));
        $endpoint = (string) config('services.groq.url', 'https://api.groq.com/openai/v1/chat/completions');

        $payload = json_encode([
            'target_role' => $targetRole,
            'expected_skills' => $roleSkills,
            'candidate_skills' => $profile['skills'],
            'average_match_score' => $profile['average_score'],
            'completed_courses' => $profile['completed_courses'],
        ], JSON_UNESCAPED_SLASHES);

        try {
            $response = Http::withToken($apiKey)
                ->timeout(20)
                ->post($endpoint, [
                    'model' => $model,
                    'temperature' => 0.2,
                    'response_format' => ['type' => 'json_object'],
                    'messages' => [
                        [
                            'role' => 'system',
                            'content' => 'Return ONLY valid JSON with exact keys: {"gaps":["..."],"score":0-100,"priority_learning":["..."]}. No extra text.',
                        ],
                        [
                            'role' => 'user',
                            'content' => "Identify skill gaps for this anonymized candidate profile:\n{$payload}",
                        ],
                    ],
                ]);

            if (!$response->successful()) {
                return null;
            }

            $content = (string) data_get($response->json(), 'choices.0.message.content', '');
            $decoded = json_decode(trim($content), true);
            if (!is_array($decoded) || !isset($decoded['gaps'], $decoded['score'], $decoded['priority_learning'])) {
                return null;
            }
            if (!is_array($decoded['gaps']) || !is_array($decoded['priority_learning']) || !is_numeric($decoded['score'])) {
                return null;
            }

            return [
                'gaps' => array_values(array_map('strval', $decoded['gaps'])),
                'score' => max(0.0, min(100.0, round((float) $decoded['score'], 1))),
                'priority_learning' => array_values(array_map('strval', $decoded['priority_learning'])),
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Resolve expected skills from DB job listings matching the role, or built-in defaults.
     *
     * @return array<int, string>
     */
    protected function resolveTargetSkills(string $targetRole): array
    {
        $roleKey = strtolower(trim($targetRole));

        $listings = JobListing::query()
            ->where('status', 'active')
            ->get(['title', 'required_skills']);

        $matchedSkills = [];
        foreach ($listings as $listing) {
            if (str_contains(strtolower($listing->title), $roleKey) && is_array($listing->required_skills)) {
                foreach ($listing->required_skills as $s) {
                    $clean = trim((string) $s);
                    if ($clean !== '') {
                        $matchedSkills[strtolower($clean)] = $clean;
                    }
                }
            }
        }

        if (!empty($matchedSkills)) {
            return array_slice(array_values($matchedSkills), 0, 8);
        }

        foreach (self::ROLE_BENCHMARKS as $key => $skills) {
            if (str_contains($roleKey, $key) || str_contains($key, $roleKey)) {
                return $skills;
            }
        }

        return self::ROLE_BENCHMARKS['full stack developer'];
    }

    protected function buildRuleBasedAnalysis(string $targetRole, array $profile, array $roleSkills): array
    {
        $currentNorm = array_map('strtolower', $profile['skills']);
        $gaps = [];
        $matched = 0;

        foreach ($roleSkills as $skill) {
            if (in_array(strtolower($skill), $currentNorm, true)) {
                $matched++;
            } else {
                $gaps[] = $skill;
            }
        }

        $score = count($roleSkills) > 0 ? round(($matched / count($roleSkills)) * 100, 1) : 0.0;
        $priority = array_map(
            static fn (string $skill) => "Study {$skill} fundamentals and build a small practice project",
            array_slice($gaps, 0, 5)
        );

        return [
            'target_role' => $targetRole,
            'gaps' => $gaps,
            'score' => $score,
            'priority_learning' => $priority,
            'radar' => $this->buildRadarData($roleSkills, $profile['skills']),
            'provider' => 'rule_based',
            'profile' => $profile,
        ];
    }

    protected function buildRadarData(array $roleSkills, array $candidateSkills): array
    {
        $currentNorm = array_map('strtolower', $candidateSkills);
        $current = [];
        $target = [];

        foreach ($roleSkills as $skill) {
            $current[] = in_array(strtolower($skill), $currentNorm, true) ? 85 : 20;
            $target[] = 90;
        }

        return [
            'labels' => array_values($roleSkills),
            'current' => $current,
            'target' => $target,
        ];
    }
}
