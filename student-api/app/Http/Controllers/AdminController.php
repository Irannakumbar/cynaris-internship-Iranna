<?php

namespace App\Http\Controllers;

use App\Models\JobListing;
use App\Models\JobMatch;
use App\Models\User;
use Illuminate\View\View;

/**
 * Admin dashboard controller providing real-time CIA Career Intelligence metrics.
 */
class AdminController extends Controller
{
    /**
     * Render the admin-only overview dashboard.
     */
    public function dashboard(): View
    {
        $totalUsers = User::where('role', 'seeker')->count();

        $jobStatusCounts = JobListing::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $totalJobs = (int) $jobStatusCounts->sum();
        $activeJobs = (int) ($jobStatusCounts['active'] ?? 0);
        $inactiveJobs = (int) ($jobStatusCounts['inactive'] ?? 0);
        $expiredJobs = (int) ($jobStatusCounts['expired'] ?? 0);

        $totalMatches = JobMatch::count();
        $topSkills = $this->calculateTopDemandedSkills(10);

        $recentJobs = JobListing::query()
            ->with('employer:id,name')
            ->latest()
            ->take(5)
            ->get();

        $recentMatches = JobMatch::query()
            ->with(['user:id,name', 'jobListing:id,title,company'])
            ->latest()
            ->take(5)
            ->get();

        return view('admin.dashboard', [
            'total_users' => $totalUsers,
            'total_jobs' => $totalJobs,
            'active_jobs' => $activeJobs,
            'inactive_jobs' => $inactiveJobs,
            'expired_jobs' => $expiredJobs,
            'total_matches' => $totalMatches,
            'top_skills' => $topSkills,
            'recent_jobs' => $recentJobs,
            'recent_matches' => $recentMatches,
        ]);
    }

    /**
     * Extract, normalize, deduplicate per listing, and rank the most demanded skills.
     *
     * @return array<int, array{name: string, key: string, count: int, percentage: float}>
     */
    public function calculateTopDemandedSkills(int $limit = 10): array
    {
        $counts = [];
        $displayNames = [];
        $totalListings = 0;

        JobListing::query()
            ->select(['id', 'required_skills'])
            ->chunkById(500, function ($listings) use (&$counts, &$displayNames, &$totalListings) {
                foreach ($listings as $listing) {
                    $totalListings++;
                    $rawSkills = $this->extractSkillList($listing->required_skills);
                    $seenInListing = [];

                    foreach ($rawSkills as $skill) {
                        $trimmed = trim((string) $skill);
                        if ($trimmed === '') {
                            continue;
                        }

                        $normalized = strtolower(preg_replace('/\s+/', ' ', $trimmed) ?? $trimmed);
                        // Avoid counting duplicate skills within a single job listing.
                        if (isset($seenInListing[$normalized])) {
                            continue;
                        }
                        $seenInListing[$normalized] = true;

                        $counts[$normalized] = ($counts[$normalized] ?? 0) + 1;
                        if (!isset($displayNames[$normalized])) {
                            $displayNames[$normalized] = $this->formatSkillLabel($normalized);
                        }
                    }
                }
            });

        arsort($counts);
        $top = array_slice($counts, 0, max(1, $limit), true);

        $results = [];
        foreach ($top as $key => $count) {
            $results[] = [
                'key' => $key,
                'name' => $displayNames[$key],
                'count' => $count,
                'percentage' => $totalListings > 0 ? round(($count / $totalListings) * 100, 1) : 0.0,
            ];
        }

        return $results;
    }

    /**
     * Support JSON arrays, comma-separated strings, or null values gracefully.
     *
     * @return array<int, string>
     */
    protected function extractSkillList(mixed $raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
            return explode(',', $raw);
        }
        return [];
    }

    protected function formatSkillLabel(string $normalized): string
    {
        $acronyms = [
            'php' => 'PHP',
            'sql' => 'SQL',
            'mysql' => 'MySQL',
            'postgresql' => 'PostgreSQL',
            'aws' => 'AWS',
            'api' => 'API',
            'rest' => 'REST',
            'html' => 'HTML',
            'css' => 'CSS',
            'ci/cd' => 'CI/CD',
            'nodejs' => 'Node.js',
            'node.js' => 'Node.js',
            'javascript' => 'JavaScript',
            'typescript' => 'TypeScript',
        ];

        return $acronyms[$normalized] ?? ucwords($normalized);
    }
}
