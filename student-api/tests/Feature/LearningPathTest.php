<?php

namespace Tests\Feature;

use App\Models\LearningPath;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LearningPathTest extends TestCase
{
    use RefreshDatabase;

    private function fakeWeeks(): array
    {
        $weeks = [];
        for ($w = 1; $w <= 8; $w++) {
            $weeks[] = [
                'week' => $w,
                'title' => "Week {$w} Focus",
                'objective' => "Master week {$w} concepts",
                'topics' => ["Topic {$w}A", "Topic {$w}B"],
                'project' => "Mini project {$w}",
                'expected_outcome' => "Outcome {$w}",
                'assessment_criteria' => 'All checks pass',
                'days' => [
                    [
                        'day' => 1,
                        'topic' => "W{$w}D1 Topic",
                        'objective' => 'Learn core concept',
                        'study_details' => 'Docs and walkthrough',
                        'coding_task' => "Implement task {$w}.1",
                        'expected_output' => 'Passing script',
                        'estimated_hours' => 2.0,
                    ],
                ],
            ];
        }

        return $weeks;
    }

    private function samplePayload(): array
    {
        return [
            'career_goal' => 'Full Stack Developer',
            'experience_level' => 'Beginner',
            'daily_hours' => 2,
            'current_skills' => [
                ['name' => 'HTML', 'level' => 'Intermediate'],
                ['name' => 'JavaScript', 'level' => 'Beginner'],
            ],
        ];
    }

    public function test_unauthenticated_user_cannot_generate_learning_path(): void
    {
        $this->postJson('/api/cia/career/learning-path/generate', $this->samplePayload())
            ->assertStatus(401);
    }

    public function test_validation_rejects_invalid_payload(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/cia/career/learning-path/generate', [
                'career_goal' => 'AI',
                'current_skills' => [],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['career_goal', 'current_skills']);
    }

    public function test_generate_stores_8_week_roadmap_and_returns_mermaid(): void
    {
        Http::fake([
            '*/learning-path/generate' => Http::response([
                'success' => true,
                'provider' => 'langgraph_groq',
                'model' => 'llama-3.3-70b-versatile',
                'career_goal' => 'Full Stack Developer',
                'duration_weeks' => 8,
                'assessment' => ['current_level' => 'Beginner'],
                'skill_gaps' => [['skill' => 'Node.js', 'priority' => 'High', 'reason' => 'Core backend']],
                'weeks' => $this->fakeWeeks(),
                'mermaid_timeline' => "timeline\n    title Full Stack Developer\n    Week 1\n      Week 1 Focus",
                'final_outcome' => 'Portfolio-ready developer',
            ], 200),
        ]);

        $user = User::factory()->create();

        $res = $this->actingAs($user, 'sanctum')
            ->postJson('/api/cia/career/learning-path/generate', $this->samplePayload())
            ->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('learning_path.duration_weeks', 8)
            ->assertJsonPath('progress.total_days', 8)
            ->assertJsonPath('progress.completed_count', 0);

        $id = $res->json('learning_path.id');
        $this->assertDatabaseHas('learning_paths', ['id' => $id, 'user_id' => $user->id]);

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/cia/career/learning-path/{$id}/gaps")
            ->assertOk()
            ->assertJsonPath('skill_gaps.0.skill', 'Node.js');

        $this->actingAs($user, 'sanctum')
            ->patchJson("/api/cia/career/learning-path/{$id}/progress", [
                'day_key' => 'W1D1',
                'completed' => true,
            ])
            ->assertOk()
            ->assertJsonPath('progress.completed_count', 1)
            ->assertJsonPath('progress.completion_percentage', 12.5);

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/cia/career/learning-path/{$id}/progress")
            ->assertOk()
            ->assertJsonPath('progress.completed_days.0', 'W1D1');
    }

    public function test_ownership_isolation_blocks_other_user(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $lp = LearningPath::create([
            'user_id' => $owner->id,
            'career_goal' => 'Backend Engineer',
            'experience_level' => 'Beginner',
            'daily_hours' => 2.0,
            'duration_weeks' => 8,
            'weeks' => $this->fakeWeeks(),
            'completed_days' => [],
        ]);

        $this->actingAs($other, 'sanctum')
            ->getJson("/api/cia/career/learning-path/{$lp->id}")
            ->assertStatus(403);

        $this->actingAs($other, 'sanctum')
            ->patchJson("/api/cia/career/learning-path/{$lp->id}/progress", [
                'day_key' => 'W1D1',
                'completed' => true,
            ])
            ->assertStatus(403);
    }

    public function test_upstream_failure_returns_503_gracefully(): void
    {
        Http::fake([
            '*/learning-path/generate' => Http::response(['detail' => 'Groq quota exceeded'], 502),
        ]);

        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/cia/career/learning-path/generate', $this->samplePayload())
            ->assertStatus(503)
            ->assertJsonPath('success', false);
    }
}
