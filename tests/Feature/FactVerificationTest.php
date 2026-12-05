<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessSource;
use App\Models\ExtractedFact;
use App\Models\SourceConflict;
use App\Models\User;
use App\Services\FactVerificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FactVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_conflicting_phone_numbers_are_detected_and_resolved_by_owner(): void
    {
        $user = User::factory()->create();
        $business = Business::create([
            'user_id' => $user->id,
            'name' => 'Nova Tech Labs',
            'city' => 'Hyderabad',
        ]);

        $sourceA = BusinessSource::create([
            'business_id' => $business->id,
            'source_type' => BusinessSource::TYPE_MANUAL_FORM,
            'source_label' => 'Owner Form',
            'retrieval_status' => BusinessSource::STATUS_SUCCESS,
        ]);

        $sourceB = BusinessSource::create([
            'business_id' => $business->id,
            'source_type' => BusinessSource::TYPE_UPLOADED_PDF,
            'source_label' => 'Brochure PDF',
            'retrieval_status' => BusinessSource::STATUS_SUCCESS,
        ]);

        $factA = ExtractedFact::create([
            'business_id' => $business->id,
            'source_id' => $sourceA->id,
            'fact_key' => 'phone',
            'fact_label' => 'Phone Number',
            'fact_value' => '9876543210',
            'verification_status' => ExtractedFact::STATUS_VERIFIED,
        ]);

        $factB = ExtractedFact::create([
            'business_id' => $business->id,
            'source_id' => $sourceB->id,
            'fact_key' => 'phone',
            'fact_label' => 'Phone Number',
            'fact_value' => '9876500000',
            'verification_status' => ExtractedFact::STATUS_EXTRACTED,
        ]);

        $service = app(FactVerificationService::class);
        $service->reconcileConflicts($business);

        $conflict = SourceConflict::where('business_id', $business->id)
            ->where('fact_key', 'phone')
            ->firstOrFail();

        $this->assertSame(SourceConflict::STATUS_UNRESOLVED, $conflict->resolution_status);
        $this->assertCount(2, $conflict->candidate_facts);
        $this->assertSame(ExtractedFact::STATUS_CONFLICTING, $factA->fresh()->verification_status);
        $this->assertSame(ExtractedFact::STATUS_CONFLICTING, $factB->fresh()->verification_status);

        $report = $service->getMissingAndStatusReport($business);
        $this->assertSame('conflicting', $report['phone']['status']);
        $this->assertSame('missing', $report['opening_hours']['status']);

        // Owner resolves conflict in favor of Fact B
        $this->actingAs($user)->post("/businesses/{$business->id}/conflicts/{$conflict->id}/resolve", [
            'chosen_fact_id' => $factB->id,
        ])->assertRedirect();

        $this->assertSame(SourceConflict::STATUS_RESOLVED, $conflict->fresh()->resolution_status);
        $this->assertSame(ExtractedFact::STATUS_VERIFIED, $factB->fresh()->verification_status);
        $this->assertSame(ExtractedFact::STATUS_REJECTED, $factA->fresh()->verification_status);
        $this->assertSame('9876500000', $business->fresh()->phone);
    }

    public function test_manual_alternative_form_supports_all_dropdown_options_and_validation_while_keeping_blocked_source(): void
    {
        $user = User::factory()->create();
        $business = Business::create([
            'user_id' => $user->id,
            'name' => 'Spice Garden Bistro',
            'city' => 'Pune',
            'instagram_url' => 'https://www.instagram.com/spicegardenbistro/',
        ]);

        $blockedSource = BusinessSource::create([
            'business_id' => $business->id,
            'source_type' => BusinessSource::TYPE_SOCIAL_LINK,
            'source_url' => 'https://www.instagram.com/spicegardenbistro/',
            'source_label' => 'Instagram',
            'retrieval_status' => BusinessSource::STATUS_BLOCKED,
            'error_message' => 'Social page requires login.',
        ]);

        // Empty value triggers validation error
        $this->actingAs($user)
            ->post("/businesses/{$business->id}/facts", [
                'fact_key' => 'opening_hours',
                'fact_value' => '',
            ])
            ->assertSessionHasErrors('fact_value');

        // All 5 dropdown options save cleanly as verified owner clarification facts
        $samples = [
            'opening_hours' => 'Tue-Sun 11:30 AM - 11:00 PM',
            'description' => 'Casual North Indian & Maharashtrian dining',
            'phone' => '+91 98765 43210',
            'services' => 'Dine-in, Takeaway',
            'other' => 'Instagram handle @spicegardenbistro',
        ];

        foreach ($samples as $key => $value) {
            $this->actingAs($user)
                ->post("/businesses/{$business->id}/facts", [
                    'fact_key' => $key,
                    'fact_value' => $value,
                ])
                ->assertRedirect()
                ->assertSessionHas('status', 'Verified information saved.');

            $this->assertDatabaseHas('extracted_facts', [
                'business_id' => $business->id,
                'fact_key' => $key,
                'fact_value' => $value,
                'verification_status' => ExtractedFact::STATUS_VERIFIED,
            ]);
        }

        // Blocked social source remains blocked
        $this->assertSame(BusinessSource::STATUS_BLOCKED, $blockedSource->fresh()->retrieval_status);

        // Verification page renders accessible custom dropdown options cleanly
        $this->actingAs($user)
            ->get("/businesses/{$business->id}/verification")
            ->assertOk()
            ->assertSee('Information Type')
            ->assertSee('Opening Hours')
            ->assertSee('Business Bio / Description')
            ->assertSee('Phone Number')
            ->assertSee('Services / Offerings')
            ->assertSee('Other Social Detail');
    }
}

