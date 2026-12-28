<?php

namespace Tests\Feature;

use App\Models\JobListing;
use App\Models\JobMatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Verifies W9D1 CIA Career Intelligence sub-route stubs and W10 index/security/performance requirements.
 */
class W9d1W10ReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_cia_career_sub_routes_require_auth_and_return_501_stubs(): void
    {
        $routes = [
            ['GET', '/cia/career/profile', 'cia.career.profile'],
            ['POST', '/cia/career/skills-gap', 'cia.career.skills-gap'],
            ['GET', '/cia/career/roadmap', 'cia.career.roadmap'],
            ['POST', '/cia/career/resume-review', 'cia.career.resume-review'],
            ['POST', '/cia/career/interview-prep', 'cia.career.interview-prep'],
            ['GET', '/cia/career/job-recommendations', 'cia.career.job-recommendations'],
            ['GET', '/cia/career/progress', 'cia.career.progress'],
        ];

        // Unauthenticated requests must be rejected.
        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)->assertStatus(401);
        }

        // Authenticated requests reach architecture stubs returning HTTP 501.
        $user = User::factory()->create(['role' => 'seeker']);
        $this->actingAs($user);

        foreach ($routes as [$method, $uri, $routeName]) {
            $this->json($method, $uri)
                ->assertStatus(501)
                ->assertJsonPath('status', 'planned')
                ->assertJsonPath('route', $routeName);
        }
    }

    public function test_performance_indexes_exist(): void
    {
        $this->assertTrue(Schema::hasIndex('job_matches', 'idx_job_matches_user_score'));
        $this->assertTrue(Schema::hasIndex('job_listings', 'idx_job_listings_status_created'));
    }

    public function test_my_matches_returns_ordered_results_under_100ms(): void
    {
        $seeker = User::factory()->create(['role' => 'seeker']);
        $employer = User::factory()->create(['role' => 'employer']);

        $job1 = JobListing::create([
            'employer_id' => $employer->id,
            'title' => 'Junior PHP Dev',
            'company' => 'Acme',
            'required_skills' => ['PHP'],
            'status' => 'active',
        ]);
        $job2 = JobListing::create([
            'employer_id' => $employer->id,
            'title' => 'Senior Laravel Dev',
            'company' => 'Cynaris',
            'required_skills' => ['PHP', 'Laravel'],
            'status' => 'active',
        ]);

        JobMatch::create(['user_id' => $seeker->id, 'job_listing_id' => $job1->id, 'match_score' => 60.0]);
        JobMatch::create(['user_id' => $seeker->id, 'job_listing_id' => $job2->id, 'match_score' => 92.5]);

        $this->getJson('/api/my-matches')->assertStatus(401);

        Sanctum::actingAs($seeker);
        $start = hrtime(true);
        $response = $this->getJson('/api/my-matches');
        $elapsedMs = (hrtime(true) - $start) / 1e6;

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'matches')
            ->assertJsonPath('matches.0.match_score', 92.5)
            ->assertJsonPath('matches.1.match_score', 60);

        $this->assertLessThan(100.0, $elapsedMs, "Expected /api/my-matches under 100ms, got {$elapsedMs}ms");
    }
}
