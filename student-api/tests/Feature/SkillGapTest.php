<?php

namespace Tests\Feature;

use App\Models\JobListing;
use App\Models\JobMatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SkillGapTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_skill_gap_routes(): void
    {
        $this->get('/candidate/cia/career')->assertStatus(401);
        $this->postJson('/candidate/cia/career/skill-gap', ['target_role' => 'Backend Developer'])->assertStatus(401);
    }

    public function test_skill_gap_validation_rejects_missing_target_role(): void
    {
        $user = User::factory()->create(['role' => 'seeker']);
        $this->actingAs($user)
            ->postJson('/candidate/cia/career/skill-gap', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['target_role']);
    }

    public function test_skill_gap_uses_groq_json_when_configured(): void
    {
        config()->set('services.groq.api_key', 'test-groq-key');
        config()->set('services.groq.url', 'https://api.groq.com/openai/v1/chat/completions');

        Http::fake([
            'https://api.groq.com/*' => Http::response([
                'choices' => [
                    [
                        'message' => [
                            'content' => json_encode([
                                'gaps' => ['Docker', 'Redis'],
                                'score' => 71.5,
                                'priority_learning' => ['Learn Docker basics', 'Practice Redis caching'],
                            ]),
                        ],
                    ],
                ],
            ], 200),
        ]);

        $user = User::factory()->create(['role' => 'seeker']);

        $response = $this->actingAs($user)->postJson('/candidate/cia/career/skill-gap', [
            'target_role' => 'Backend Developer',
            'skills' => ['PHP', 'Laravel'],
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('provider', 'groq')
            ->assertJsonPath('score', 71.5)
            ->assertJsonPath('gaps', ['Docker', 'Redis'])
            ->assertJsonStructure(['radar' => ['labels', 'current', 'target'], 'profile']);
    }

    public function test_skill_gap_falls_back_to_rules_using_real_db_matches(): void
    {
        config()->set('services.groq.api_key', '');

        $seeker = User::factory()->create(['role' => 'seeker']);
        $employer = User::factory()->create(['role' => 'employer']);
        $job = JobListing::create([
            'employer_id' => $employer->id,
            'title' => 'Backend Developer',
            'company' => 'Cynaris',
            'required_skills' => ['PHP', 'Laravel', 'SQL', 'Docker'],
            'status' => 'active',
        ]);
        JobMatch::create([
            'user_id' => $seeker->id,
            'job_listing_id' => $job->id,
            'match_score' => 75.0,
        ]);

        $response = $this->actingAs($seeker)->postJson('/candidate/cia/career/skill-gap', [
            'target_role' => 'Backend Developer',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('provider', 'rule_based')
            ->assertJsonPath('profile.match_count', 1)
            ->assertJsonPath('profile.average_score', 75);
    }

    public function test_career_tab_renders_chartjs_radar_view(): void
    {
        config()->set('services.groq.api_key', '');
        $seeker = User::factory()->create(['role' => 'seeker']);

        $response = $this->actingAs($seeker)->get('/candidate/cia/career?target_role=Full%20Stack%20Developer');

        $response->assertOk()
            ->assertSee('skillRadarChart')
            ->assertSee('Skill Gap Analysis');
    }
}
