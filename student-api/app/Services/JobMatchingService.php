<?php

namespace App\Services;

/**
 * Computes deterministic skill-based match scores between seeker skills and job requirements.
 */
class JobMatchingService
{
    /**
     * Calculate match percentage (0-100) and matched/missing skill breakdowns.
     *
     * @param array<int, string> $candidateSkills
     * @param array<int, string> $requiredSkills
     * @return array{score: float, matched_skills: array<int, string>, missing_skills: array<int, string>}
     */
    public function calculate(array $candidateSkills, array $requiredSkills): array
    {
        $normalizedCandidate = $this->normalize($candidateSkills);
        $normalizedRequired = $this->normalize($requiredSkills);

        if (empty($normalizedRequired)) {
            return [
                'score' => 0.0,
                'matched_skills' => [],
                'missing_skills' => [],
            ];
        }

        $matched = array_values(array_intersect($normalizedRequired, $normalizedCandidate));
        $missing = array_values(array_diff($normalizedRequired, $normalizedCandidate));
        $score = round((count($matched) / count($normalizedRequired)) * 100, 2);

        return [
            'score' => $score,
            'matched_skills' => $matched,
            'missing_skills' => $missing,
        ];
    }

    /**
     * @param array<int, string> $skills
     * @return array<int, string>
     */
    protected function normalize(array $skills): array
    {
        $cleaned = [];
        foreach ($skills as $skill) {
            $value = strtolower(trim((string) $skill));
            if ($value !== '') {
                $cleaned[$value] = $value;
            }
        }
        return array_values($cleaned);
    }
}
