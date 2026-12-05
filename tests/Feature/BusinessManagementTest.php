<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BusinessManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_create_and_update_business_across_steps(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/businesses/create')
            ->assertOk()
            ->assertSee('Create New Business Project')
            ->assertSee('Step 1: Basic Business Details');

        $response = $this->actingAs($user)->post('/businesses', [
            'step' => 1,
            'action' => 'next',
            'name' => 'Spice Garden Bistro',
            'city' => 'Pune',
            'category' => 'Restaurant',
            'phone' => '+91 9876543210',
            'email' => 'hello@spicegarden.example',
            'address' => '12 MG Road, Camp, Pune',
            'website_url' => 'https://spicegarden.example',
        ]);

        $business = Business::firstOrFail();
        $response->assertRedirect(route('businesses.edit', ['business' => $business, 'step' => 2]));

        $this->assertDatabaseHas('businesses', [
            'id' => $business->id,
            'name' => 'Spice Garden Bistro',
            'city' => 'Pune',
        ]);

        $this->assertDatabaseHas('extracted_facts', [
            'business_id' => $business->id,
            'fact_key' => 'phone',
            'fact_value' => '+91 9876543210',
            'verification_status' => 'verified_by_owner',
        ]);

        $this->actingAs($user)->put("/businesses/{$business->id}", [
            'step' => 2,
            'action' => 'next',
            'instagram_url' => 'https://instagram.com/spicegardenpune',
            'google_business_url' => 'https://maps.google.com/?q=Spice+Garden+Bistro+Pune',
            'other_social_links_text' => "https://x.com/spicegardenpune\nhttps://youtube.com/@spicegarden",
        ])->assertRedirect(route('businesses.edit', ['business' => $business, 'step' => 3]));

        $business->refresh();
        $this->assertSame('https://instagram.com/spicegardenpune', $business->instagram_url);
        $this->assertCount(2, $business->other_social_links);

        $this->actingAs($user)->get('/businesses')->assertOk()->assertSee('Spice Garden Bistro');
        $this->actingAs($user)->get("/businesses/{$business->id}")->assertOk()->assertSee('Spice Garden Bistro');
        $this->actingAs($user)->get("/businesses/{$business->id}/edit?step=1")->assertOk()->assertSee('Step 1: Basic Business Details');
        $this->actingAs($user)->get("/businesses/{$business->id}/edit?step=2")->assertOk()->assertSee('Step 2: Online Presence');
        $this->actingAs($user)->get("/businesses/{$business->id}/edit?step=3")->assertOk()->assertSee('Step 3: Upload Documents');
        $this->actingAs($user)->get("/businesses/{$business->id}/verification")->assertOk()->assertSee('Fact Verification');
        $this->actingAs($user)->get("/businesses/{$business->id}/generate")->assertOk()->assertSee('AI Website Generation');
    }

    public function test_ssrf_internal_urls_are_rejected_by_business_validation(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/businesses', [
            'step' => 1,
            'name' => 'Test Co',
            'city' => 'Mumbai',
            'website_url' => 'http://127.0.0.1/internal',
        ])->assertSessionHasErrors('website_url');

        $this->actingAs($user)->post('/businesses', [
            'step' => 1,
            'name' => 'Test Co',
            'city' => 'Mumbai',
            'website_url' => 'http://169.254.169.254/latest/meta-data',
        ])->assertSessionHasErrors('website_url');
    }
}

