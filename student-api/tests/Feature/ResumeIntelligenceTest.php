<?php

namespace Tests\Feature;

use App\Models\ResumeAnalysis;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ResumeIntelligenceTest extends TestCase
{
    use RefreshDatabase;

    private function fakePdf(string $name = 'resume.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $name,
            "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF"
        );
    }

    public function test_unauthenticated_user_cannot_upload_or_analyze(): void
    {
        $this->postJson('/api/career/resume/upload')->assertStatus(401);
        $this->postJson('/api/career/resume/analyze', [])->assertStatus(401);
        $this->getJson('/api/career/resume/history')->assertStatus(401);
    }

    public function test_upload_rejects_non_pdf_file(): void
    {
        $user = User::factory()->create();
        $txt = UploadedFile::fake()->createWithContent('notes.txt', 'hello world');

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/career/resume/upload', ['resume' => $txt])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['resume']);
    }

    public function test_upload_extracts_resume_via_docling_and_hides_storage_path(): void
    {
        Storage::fake('local');
        Http::fake([
            '*/resume/extract' => Http::response([
                'success' => true,
                'resume' => [
                    'candidate_name' => 'Iranna Kumbar',
                    'email' => 'iranna@example.com',
                    'skills' => ['PHP', 'Laravel', 'Python'],
                    'extractor' => 'docling',
                    'page_count' => 1,
                    'raw_text' => 'Iranna Kumbar PHP Laravel Python developer',
                ],
            ], 200),
        ]);

        $user = User::factory()->create();

        $res = $this->actingAs($user, 'sanctum')
            ->postJson('/api/career/resume/upload', ['resume' => $this->fakePdf('../../evil.pdf')])
            ->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('resume.status', 'extracted')
            ->assertJsonPath('resume.original_filename', 'evil.pdf')
            ->assertJsonMissingPath('resume.storage_path');

        $this->assertDatabaseHas('resume_analyses', [
            'id' => $res->json('resume.id'),
            'user_id' => $user->id,
            'extractor' => 'docling',
        ]);
    }

    public function test_analyze_recalculates_overall_score_and_saves_history(): void
    {
        Http::fake([
            '*/resume/analyze' => Http::response([
                'success' => true,
                'provider' => 'groq',
                'scores' => [
                    'keyword_match' => 80,
                    'formatting' => 84,
                    'experience' => 76,
                    'skills_match' => 80,
                    'overall' => 99, // intentionally spoofed; backend must compute 80
                ],
                'matched_keywords' => ['PHP', 'Laravel'],
                'missing_keywords' => ['Docker'],
                'matched_skills' => ['PHP', 'Laravel'],
                'missing_skills' => ['Docker'],
                'strengths' => ['Strong Laravel fundamentals'],
                'weaknesses' => ['Missing Docker exposure'],
                'section_suggestions' => ['summary' => ['Mention REST APIs']],
                'priority_improvements' => ['Build a Dockerized Laravel project'],
                'final_recommendation' => 'Strong match with minor DevOps gaps.',
            ], 200),
        ]);

        $user = User::factory()->create();
        $record = ResumeAnalysis::create([
            'user_id' => $user->id,
            'original_filename' => 'iranna.pdf',
            'storage_path' => 'resumes/1/test.pdf',
            'file_size_bytes' => 500,
            'extractor' => 'docling',
            'extracted_data' => ['raw_text' => 'PHP Laravel Python developer', 'skills' => ['PHP', 'Laravel']],
            'status' => 'extracted',
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/career/resume/analyze', [
                'resume_id' => $record->id,
                'job_title' => 'Full Stack Developer',
                'job_description' => 'Seeking a Full Stack Developer skilled in PHP, Laravel, SQL, and Docker APIs.',
            ])
            ->assertOk()
            ->assertJsonPath('analysis.scores.overall', 80)
            ->assertJsonPath('resume.overall_score', 80)
            ->assertJsonPath('resume.status', 'completed');

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/career/resume/history')
            ->assertOk()
            ->assertJsonPath('count', 1);
    }

    public function test_ownership_isolation_blocks_other_user(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $record = ResumeAnalysis::create([
            'user_id' => $owner->id,
            'original_filename' => 'private.pdf',
            'storage_path' => 'resumes/1/private.pdf',
            'file_size_bytes' => 500,
            'extractor' => 'docling',
            'extracted_data' => ['raw_text' => 'Confidential resume'],
            'status' => 'extracted',
        ]);

        $this->actingAs($other, 'sanctum')
            ->postJson('/api/career/resume/analyze', [
                'resume_id' => $record->id,
                'job_description' => 'Seeking a Full Stack Developer skilled in PHP, Laravel, SQL, and Docker APIs.',
            ])
            ->assertStatus(403);
    }

    public function test_upstream_failure_returns_503_gracefully(): void
    {
        Http::fake([
            '*/resume/analyze' => Http::response(['detail' => 'Groq timeout'], 503),
        ]);

        $user = User::factory()->create();
        $record = ResumeAnalysis::create([
            'user_id' => $user->id,
            'original_filename' => 'iranna.pdf',
            'storage_path' => 'resumes/1/test.pdf',
            'file_size_bytes' => 500,
            'extractor' => 'docling',
            'extracted_data' => ['raw_text' => 'PHP Laravel Python developer'],
            'status' => 'extracted',
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/career/resume/analyze', [
                'resume_id' => $record->id,
                'job_description' => 'Seeking a Full Stack Developer skilled in PHP, Laravel, SQL, and Docker APIs.',
            ])
            ->assertStatus(503)
            ->assertJsonPath('success', false);
    }
}
