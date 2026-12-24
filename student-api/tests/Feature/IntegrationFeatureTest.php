<?php

namespace Tests\Feature;

use App\Models\JobListing;
use App\Models\User;
use App\Services\JobMatchingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * W9 Integration Test Suite — 10 required Laravel feature tests covering:
 * Authentication, Job Posting, Job Matching, CIA Endpoint, and Public Portal.
 */
class IntegrationFeatureTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test 1: User can register successfully.
     */
    public function test_01_user_can_register_successfully(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Iranna Intern',
            'email' => 'iranna.test@example.com',
            'password' => 'StrongPass123!',
        ]);

        $response->assertStatus(201)
            ->assertJsonStructure(['message', 'user' => ['id', 'name', 'email'], 'token']);

        $this->assertDatabaseHas('users', ['email' => 'iranna.test@example.com']);
    }

    /**
     * Test 2: User can log in with valid credentials.
     */
    public function test_02_user_can_login_with_valid_credentials(): void
    {
        $user = User::factory()->create([
            'email' => 'login.ok@example.com',
            'password' => bcrypt('SecretPass123!'),
        ]);

        $response = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'SecretPass123!',
        ]);

        $response->assertOk()
            ->assertJsonPath('message', 'Login successful')
            ->assertJsonStructure(['token', 'user']);
    }

    /**
     * Test 3: Invalid credentials are rejected.
     */
    public function test_03_invalid_credentials_are_rejected(): void
    {
        $user = User::factory()->create([
            'email' => 'login.bad@example.com',
            'password' => bcrypt('CorrectPass123!'),
        ]);

        $response = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'WrongPassword!',
        ]);

        $response->assertStatus(401)
            ->assertJsonPath('message', 'Invalid email or password');
    }

    /**
     * Test 4: Unauthenticated users cannot access protected endpoints.
     */
    public function test_04_unauthenticated_users_cannot_access_protected_endpoints(): void
    {
        $this->getJson('/api/cia/insights')->assertStatus(401);
        $this->postJson('/api/jobs', [
            'title' => 'Blocked Job',
            'company' => 'Acme',
            'required_skills' => ['PHP'],
        ])->assertStatus(401);
    }

    /**
     * Test 5: Authorized employer can create a job posting.
     */
    public function test_05_authorized_employer_can_create_job_posting(): void
    {
        $employer = User::factory()->create(['role' => 'employer']);
        Sanctum::actingAs($employer);

        $response = $this->postJson('/api/jobs', [
            'title' => 'Laravel Backend Developer',
            'company' => 'Cynaris Solutions',
            'location' => 'Bengaluru',
            'required_skills' => ['PHP', 'Laravel', 'MySQL'],
            'status' => 'active',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('job.title', 'Laravel Backend Developer');

        $this->assertDatabaseHas('job_listings', [
            'title' => 'Laravel Backend Developer',
            'employer_id' => $employer->id,
        ]);
    }

    /**
     * Test 6: Invalid job posting data is rejected.
     */
    public function test_06_invalid_job_posting_data_is_rejected(): void
    {
        $employer = User::factory()->create(['role' => 'employer']);
        Sanctum::actingAs($employer);

        $response = $this->postJson('/api/jobs', [
            'title' => 'Hi',
            'company' => '',
            'required_skills' => [],
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['title', 'company', 'required_skills']);
    }

    /**
     * Test 7: Matching score is calculated correctly.
     */
    public function test_07_matching_score_is_calculated_correctly(): void
    {
        $seeker = User::factory()->create(['role' => 'seeker']);
        $employer = User::factory()->create(['role' => 'employer']);
        $job = JobListing::create([
            'employer_id' => $employer->id,
            'title' => 'Full Stack Engineer',
            'company' => 'Cynaris',
            'required_skills' => ['PHP', 'Laravel', 'JavaScript', 'SQL'],
            'status' => 'active',
        ]);

        Sanctum::actingAs($seeker);
        $response = $this->postJson("/api/jobs/{$job->id}/match", [
            'skills' => ['php', 'laravel', 'docker'],
        ]);

        $response->assertOk()
            ->assertJsonPath('score', 50)
            ->assertJsonPath('matched_skills', ['php', 'laravel'])
            ->assertJsonPath('missing_skills', ['javascript', 'sql']);

        $this->assertDatabaseHas('job_matches', [
            'user_id' => $seeker->id,
            'job_listing_id' => $job->id,
            'match_score' => 50,
        ]);
    }

    /**
     * Test 8: Matching score increases when the user has more required skills.
     */
    public function test_08_matching_score_increases_with_more_required_skills(): void
    {
        $matcher = new JobMatchingService();
        $required = ['PHP', 'Laravel', 'React', 'PostgreSQL'];

        $low = $matcher->calculate(['PHP'], $required);
        $high = $matcher->calculate(['PHP', 'Laravel', 'React'], $required);

        $this->assertGreaterThan($low['score'], $high['score']);
        $this->assertSame(25.0, $low['score']);
        $this->assertSame(75.0, $high['score']);
    }

    /**
     * Test 9: CIA endpoint returns the expected response for a valid authenticated request.
     */
    public function test_09_cia_endpoint_returns_expected_response_when_authenticated(): void
    {
        $seeker = User::factory()->create(['role' => 'seeker']);
        $employer = User::factory()->create(['role' => 'employer']);
        JobListing::create([
            'employer_id' => $employer->id,
            'title' => 'Junior PHP Developer',
            'company' => 'TechLabs',
            'required_skills' => ['PHP', 'Laravel'],
            'status' => 'active',
        ]);

        Sanctum::actingAs($seeker);
        $response = $this->getJson('/api/cia/insights');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('user_role', 'seeker')
            ->assertJsonPath('metrics.active_jobs', 1)
            ->assertJsonStructure(['success', 'user_role', 'metrics' => ['active_jobs', 'my_matches'], 'top_skills']);
    }

    /**
     * Test 10: Public users can access published job listings without authentication.
     */
    public function test_10_public_users_can_access_published_job_listings(): void
    {
        $employer = User::factory()->create(['role' => 'employer']);
        JobListing::create([
            'employer_id' => $employer->id,
            'title' => 'Public Active Job',
            'company' => 'OpenCorp',
            'required_skills' => ['JavaScript'],
            'status' => 'active',
        ]);
        JobListing::create([
            'employer_id' => $employer->id,
            'title' => 'Hidden Inactive Job',
            'company' => 'OpenCorp',
            'required_skills' => ['JavaScript'],
            'status' => 'inactive',
        ]);

        $response = $this->getJson('/api/jobs');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'jobs')
            ->assertJsonPath('jobs.0.title', 'Public Active Job');
    }
}
