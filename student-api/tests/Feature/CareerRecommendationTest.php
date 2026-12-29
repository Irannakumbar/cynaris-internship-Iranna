<?php

namespace Tests\Feature;

use App\Models\CiaSearchLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CareerRecommendationTest extends TestCase
{
    use RefreshDatabase;

    private function sampleRecommendation(string $title, float $score = 85.0): array
    {
        return [
            'title' => $title,
            'description' => "Realistic entry-level {$title} career path.",
            'suitability_score' => $score,
            'why_match' => 'Matches verified candidate skills.',
            'existing_skills' => ['HTML', 'CSS', 'Python'],
            'missing_skills' => ['Docker'],
            'priority_skills' => ['React'],
            'recommended_technologies' => ['React', 'Laravel'],
            'suggested_projects' => ['Skill Tracker App'],
            'estimated_timeline' => '3-4 months',
            'entry_level_roles' => ["Junior {$title}"],
            'next_steps' => ['Build one deployed project'],
        ];
    }

    public function test_guest_cannot_request_career_recommendations(): void
    {
        $this->postJson('/candidate/cia/career/recommendations', [
            'skills' => [['name' => 'PHP', 'proficiency' => 7]],
        ])->assertStatus(401);
    }

    public function test_missing_skills_returns_422(): void
    {
        $user = User::factory()->create(['role' => 'seeker']);

        $this->actingAs($user)
            ->postJson('/candidate/cia/career/recommendations', [
                'education' => 'MCA',
                'skills' => [],
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_successful_crewai_response_persists_three_recommendations(): void
    {
        config()->set('services.crewai.url', 'http://127.0.0.1:8010');
        config()->set('services.crewai.api_key', 'internal-secret');

        Http::fake([
            'http://127.0.0.1:8010/recommendations' => Http::response([
                'success' => true,
                'provider' => 'crewai',
                'model' => 'groq/llama-3.3-70b-versatile',
                'recommendations' => [
                    $this->sampleRecommendation('Frontend Developer', 88),
                    $this->sampleRecommendation('Full Stack Developer', 81),
                    $this->sampleRecommendation('Python Backend Developer', 77),
                ],
            ], 200),
        ]);

        $user = User::factory()->create(['role' => 'seeker']);

        $response = $this->actingAs($user)->postJson('/candidate/cia/career/recommendations', [
            'education' => 'MCA',
            'experience_years' => 0,
            'skills' => [
                ['name' => 'HTML', 'proficiency' => 8],
                ['name' => 'CSS', 'proficiency' => 7],
                ['name' => 'Python', 'proficiency' => 6],
            ],
            'career_goals' => 'Full Stack Developer',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('provider', 'crewai')
            ->assertJsonCount(3, 'recommendations');

        $this->assertDatabaseHas('cia_search_logs', [
            'user_id' => $user->id,
            'search_type' => 'career_recommendation',
            'status' => 'success',
        ]);

        Http::assertSent(fn ($req) => $req->hasHeader('X-Service-Key', 'internal-secret'));
    }

    public function test_crewai_failure_logs_failed_record_and_returns_502(): void
    {
        config()->set('services.crewai.url', 'http://127.0.0.1:8010');

        Http::fake([
            'http://127.0.0.1:8010/recommendations' => Http::response(['detail' => 'LLM down'], 503),
        ]);

        $user = User::factory()->create(['role' => 'seeker']);

        $response = $this->actingAs($user)->postJson('/candidate/cia/career/recommendations', [
            'skills' => [['name' => 'Python', 'proficiency' => 6]],
        ]);

        $response->assertStatus(502)->assertJsonPath('success', false);
        $this->assertSame(1, CiaSearchLog::where('user_id', $user->id)->where('status', 'failed')->count());
    }

    public function test_invalid_recommendation_count_is_rejected_and_logged(): void
    {
        config()->set('services.crewai.url', 'http://127.0.0.1:8010');

        Http::fake([
            'http://127.0.0.1:8010/recommendations' => Http::response([
                'success' => true,
                'provider' => 'crewai',
                'recommendations' => [
                    $this->sampleRecommendation('Frontend Developer', 88),
                ],
            ], 200),
        ]);

        $user = User::factory()->create(['role' => 'seeker']);

        $this->actingAs($user)->postJson('/candidate/cia/career/recommendations', [
            'skills' => [['name' => 'HTML', 'proficiency' => 8]],
        ])->assertStatus(502)->assertJsonPath('success', false);

        $this->assertDatabaseHas('cia_search_logs', [
            'user_id' => $user->id,
            'status' => 'failed',
            'error_message' => 'invalid_recommendation_count',
        ]);
    }
}
