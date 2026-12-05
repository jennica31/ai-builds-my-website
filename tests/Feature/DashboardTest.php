<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_empty_dashboard_renders_zero_stats_empty_states_and_workflow_steps(): void
    {
        $user = User::factory()->create(['name' => 'New Owner']);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Welcome back, New Owner')
            ->assertSee('No business projects yet')
            ->assertSee('No website activity recorded yet')
            ->assertSee('Add Business Details')
            ->assertSee('Upload Files and Add Links')
            ->assertSee('Verify Business Information')
            ->assertSee('Generate Website')
            ->assertSee('Edit and Publish')
            ->assertSee('Quick Actions');
    }

    public function test_dashboard_displays_real_database_stats_recent_projects_and_activity(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $business = Business::create([
            'user_id' => $user->id,
            'name' => 'Spice Garden Bistro',
            'city' => 'Pune',
            'category' => 'Restaurant',
        ]);

        $website = Website::create([
            'business_id' => $business->id,
            'user_id' => $user->id,
            'title' => 'Spice Garden Bistro — Pune',
            'slug' => 'spice-garden-dashboard-test',
            'category_template' => 'restaurant',
            'theme_config' => ['primary_color' => '#9A3412'],
            'status' => Website::STATUS_DRAFT,
            'current_version_number' => 2,
        ]);

        WebsiteVersion::create([
            'website_id' => $website->id,
            'version_number' => 1,
            'change_type' => 'initial_generation',
            'change_summary' => 'Initial AI-generated website from verified business facts',
            'sections_snapshot' => [],
            'theme_snapshot' => [],
            'created_by' => $user->id,
        ]);

        WebsiteVersion::create([
            'website_id' => $website->id,
            'version_number' => 2,
            'change_type' => 'section_regeneration',
            'change_summary' => 'Regenerated About Us section',
            'sections_snapshot' => [],
            'theme_snapshot' => [],
            'created_by' => $user->id,
        ]);

        // Unowned business/website must NEVER leak into user's dashboard
        $otherBiz = Business::create([
            'user_id' => $otherUser->id,
            'name' => 'Hidden Competitor',
            'city' => 'Delhi',
        ]);
        Website::create([
            'business_id' => $otherBiz->id,
            'user_id' => $otherUser->id,
            'title' => 'Hidden Competitor Site',
            'slug' => 'hidden-competitor-site',
            'theme_config' => [],
            'status' => Website::STATUS_PUBLISHED,
            'current_version_number' => 1,
        ]);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Spice Garden Bistro')
            ->assertSee('v2')
            ->assertSee('Open Builder')
            ->assertSee('Publish Management')
            ->assertSee('AI section regenerated')
            ->assertSee('Website generated')
            ->assertDontSee('Hidden Competitor');

        $this->actingAs($user)
            ->get('/websites')
            ->assertOk()
            ->assertSee('Spice Garden Bistro — Pune')
            ->assertDontSee('Hidden Competitor Site');
    }
}

