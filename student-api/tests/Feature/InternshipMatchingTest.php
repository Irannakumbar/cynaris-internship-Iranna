<?php

namespace Tests\Feature;

use App\Models\CiaSearchLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InternshipMatchingTest extends TestCase
{
    use RefreshDatabase;

    private function sampleMatch(int $rank, string $id, string $role, float $pct): array
    {
        return [
            'rank' => $rank,
            'role_id' => $id,
            'role' => $role,
            'company' => 'SampleTech (Demo)',
            'description' => 'Sample role description',
            'category' => 'Backend Development',
            'duration' => '3-6 months',
            'work_mode' => 'Remote',
            'location' => 'India',
            'qualification' => 'MCA',
            'experience' => 'Fresher',
            'match_percentage' => $pct,
            'semantic_similarity' => $pct - 2,
            'matching_skills' => ['Python', 'REST API'],
            'missing_required_skills' => ['Flask'],
            'missing_preferred_skills' => ['Docker'],
            'learning_recommendations' => ['Learn Flask fundamentals'],
            'eligibility_status' => 'Eligible',
            'score_breakdown' => ['semantic' => $pct - 2],
        ];
    }

    public function test_health_and_roles_endpoints(): void
    {
        config()->set('services.crewai.url', 'http://127.0.0.1:8010');

        Http::fake([
            'http://127.0.0.1:8010/internships/health' => Http::response([
                'ok' => true,
                'collection' => 'cia_internship_roles',
                'role_count' => 20,
            ], 200),
            'http://127.0.0.1:8010/internships/roles' => Http::response([
                'success' => true,
                'count' => 20,
                'roles' => [['role_id' => 'ROLE001', 'role' => 'Python Developer Intern']],
            ], 200),
            'http://127.0.0.1:8010/internships/roles/MISSING' => Http::response(['detail' => 'Not found'], 404),
        ]);

        $this->getJson('/api/internships/health')->assertOk()->assertJsonPath('role_count', 20);
        $this->getJson('/api/internships/roles')->assertOk()->assertJsonPath('count', 20);
        $this->getJson('/api/internships/roles/MISSING')->assertStatus(404);
    }

    public function test_seed_requires_admin_role(): void
    {
        config()->set('services.crewai.url', 'http://127.0.0.1:8010');

        Http::fake([
            'http://127.0.0.1:8010/internships/seed' => Http::response(['success' => true, 'seeded' => 20, 'total' => 20], 200),
        ]);

        $seeker = User::factory()->create(['role' => 'seeker']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($seeker)->postJson('/api/internships/seed')->assertStatus(403);
        $this->actingAs($admin)->postJson('/api/internships/seed')->assertOk()->assertJsonPath('seeded', 20);
    }

    public function test_match_requires_auth_and_validates_skills(): void
    {
        $this->postJson('/api/internships/match', ['skills' => ['Python']])->assertStatus(401);

        $seeker = User::factory()->create(['role' => 'seeker']);
        $this->actingAs($seeker)
            ->postJson('/api/internships/match', ['skills' => []])
            ->assertStatus(422);
    }

    public function test_match_returns_top_five_and_logs_search(): void
    {
        config()->set('services.crewai.url', 'http://127.0.0.1:8010');

        Http::fake([
            'http://127.0.0.1:8010/internships/match' => Http::response([
                'success' => true,
                'engine' => 'chromadb_cosine_weighted_v1',
                'total_roles_searched' => 20,
                'matches' => [
                    $this->sampleMatch(1, 'ROLE001', 'Python Developer Intern', 90.0),
                    $this->sampleMatch(2, 'ROLE002', 'Full Stack Developer Intern', 84.5),
                    $this->sampleMatch(3, 'ROLE011', 'Generative AI Intern', 80.0),
                    $this->sampleMatch(4, 'ROLE012', 'RAG Developer Intern', 76.0),
                    $this->sampleMatch(5, 'ROLE006', 'Node.js Developer Intern', 70.0),
                ],
            ], 200),
        ]);

        $seeker = User::factory()->create(['role' => 'seeker']);

        $response = $this->actingAs($seeker)->postJson('/api/internships/match', [
            'skills' => ['Python', 'REST API', 'MongoDB'],
            'education' => 'MCA',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('total_roles_searched', 20)
            ->assertJsonCount(5, 'matches')
            ->assertJsonPath('matches.0.rank', 1);

        $this->assertDatabaseHas('cia_search_logs', [
            'user_id' => $seeker->id,
            'search_type' => 'internship_match',
            'provider' => 'chromadb',
            'status' => 'success',
        ]);
    }

    public function test_match_handles_chromadb_failure_gracefully(): void
    {
        config()->set('services.crewai.url', 'http://127.0.0.1:8010');

        Http::fake([
            'http://127.0.0.1:8010/internships/match' => Http::response(['detail' => 'Unavailable'], 503),
        ]);

        $seeker = User::factory()->create(['role' => 'seeker']);
        $this->actingAs($seeker)
            ->postJson('/api/internships/match', ['skills' => ['Python']])
            ->assertStatus(502)
            ->assertJsonPath('success', false);

        $this->assertSame(1, CiaSearchLog::where('user_id', $seeker->id)->where('status', 'failed')->count());
    }
}
