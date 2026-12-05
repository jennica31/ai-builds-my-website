<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthAndOwnershipTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_and_access_dashboard(): void
    {
        $this->get('/')->assertOk()->assertSee('AI Builds My Website');
        $this->get('/register')->assertOk()->assertSee('Create your account');
        $this->get('/login')->assertOk()->assertSee('Sign in');

        $response = $this->post('/register', [
            'name' => 'Asha Sharma',
            'email' => 'asha@example.com',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
        ]);

        $response->assertRedirect('/dashboard');
        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['email' => 'asha@example.com']);

        $this->get('/dashboard')->assertOk()->assertSee('Asha Sharma');
    }

    public function test_user_can_login_and_invalid_password_fails(): void
    {
        User::factory()->create([
            'email' => 'owner@example.com',
            'password' => 'Secret1234!',
        ]);

        $this->post('/login', [
            'email' => 'owner@example.com',
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();

        $this->post('/login', [
            'email' => 'owner@example.com',
            'password' => 'Secret1234!',
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticated();
    }

    public function test_guests_cannot_access_protected_routes(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/businesses/create')->assertRedirect('/login');
    }

    public function test_users_cannot_access_other_users_businesses(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();

        $business = Business::create([
            'user_id' => $owner->id,
            'name' => 'Owner Cafe',
            'city' => 'Pune',
        ]);

        $this->actingAs($intruder)
            ->get("/businesses/{$business->id}")
            ->assertForbidden();

        $this->actingAs($intruder)
            ->get("/businesses/{$business->id}/verification")
            ->assertForbidden();

        $this->actingAs($intruder)
            ->delete("/businesses/{$business->id}")
            ->assertForbidden();
    }
}

