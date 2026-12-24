<?php

namespace Tests\Feature;

use App\Models\JobListing;
use App\Models\JobMatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_admin_dashboard(): void
    {
        $response = $this->get('/admin/dashboard');
        $response->assertStatus(401);
    }

    public function test_job_seeker_cannot_access_admin_dashboard(): void
    {
        $seeker = User::factory()->create(['role' => 'seeker']);

        $response = $this->actingAs($seeker)->get('/admin/dashboard');
        $response->assertStatus(403);
    }

    public function test_employer_cannot_access_admin_dashboard(): void
    {
        $employer = User::factory()->create(['role' => 'employer']);

        $response = $this->actingAs($employer)->get('/admin/dashboard');
        $response->assertStatus(403);
    }

    public function test_admin_can_access_dashboard_with_empty_database(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->get('/admin/dashboard');

        $response->assertOk();
        $response->assertViewIs('admin.dashboard');
        $response->assertViewHas('total_users', 0);
        $response->assertViewHas('total_jobs', 0);
        $response->assertViewHas('total_matches', 0);
        $response->assertViewHas('top_skills', []);
        $response->assertSee('No job listings with required skills found yet.');
    }

    public function test_admin_dashboard_computes_real_metrics_and_normalized_skills(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $employer = User::factory()->create(['role' => 'employer']);
        $seeker1 = User::factory()->create(['role' => 'seeker']);
        $seeker2 = User::factory()->create(['role' => 'seeker']);
        $seeker3 = User::factory()->create(['role' => 'seeker']);

        // Duplicate 'php' / 'PHP' inside listing 1 must count only ONCE for listing 1.
        $job1 = JobListing::create([
            'employer_id' => $employer->id,
            'title' => 'Senior PHP Developer',
            'company' => 'Cynaris',
            'required_skills' => ['PHP', 'php', 'Laravel', 'MySQL'],
            'status' => 'active',
        ]);
        $job2 = JobListing::create([
            'employer_id' => $employer->id,
            'title' => 'Full Stack Engineer',
            'company' => 'TechCorp',
            'required_skills' => ['php', 'laravel', 'JavaScript'],
            'status' => 'inactive',
        ]);
        JobListing::create([
            'employer_id' => $employer->id,
            'title' => 'Backend Engineer',
            'company' => 'CloudWorks',
            'required_skills' => ['PHP', 'PostgreSQL'],
            'status' => 'expired',
        ]);

        JobMatch::create([
            'user_id' => $seeker1->id,
            'job_listing_id' => $job1->id,
            'match_score' => 91.5,
            'status' => 'matched',
        ]);
        JobMatch::create([
            'user_id' => $seeker2->id,
            'job_listing_id' => $job1->id,
            'match_score' => 84.0,
            'status' => 'shortlisted',
        ]);
        JobMatch::create([
            'user_id' => $seeker3->id,
            'job_listing_id' => $job2->id,
            'match_score' => 76.2,
            'status' => 'matched',
        ]);

        $response = $this->actingAs($admin)->get('/admin/dashboard');

        $response->assertOk();
        $response->assertViewHas('total_users', 3);
        $response->assertViewHas('total_jobs', 3);
        $response->assertViewHas('active_jobs', 1);
        $response->assertViewHas('inactive_jobs', 1);
        $response->assertViewHas('expired_jobs', 1);
        $response->assertViewHas('total_matches', 3);

        $topSkills = $response->viewData('top_skills');
        $this->assertSame('PHP', $topSkills[0]['name']);
        $this->assertSame(3, $topSkills[0]['count']);
        $this->assertSame(100.0, $topSkills[0]['percentage']);
        $this->assertSame('Laravel', $topSkills[1]['name']);
        $this->assertSame(2, $topSkills[1]['count']);

        $response->assertSee('Admin Dashboard');
        $response->assertSee('Top Demanded Skills');
        $response->assertSee('Senior PHP Developer');
    }
}
