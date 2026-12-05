<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessFile;
use App\Models\BusinessSource;
use App\Models\ExtractedFact;
use App\Models\SourceConflict;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteSection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublishingTest extends TestCase
{
    use RefreshDatabase;

    private function createWebsiteForPublish(User $user, string $slug = 'aurora-salon'): Website
    {
        $business = Business::create([
            'user_id' => $user->id,
            'name' => 'Aurora Salon',
            'city' => 'Mumbai',
            'category' => 'Salon',
        ]);

        $source = BusinessSource::create([
            'business_id' => $business->id,
            'source_type' => BusinessSource::TYPE_MANUAL_FORM,
            'source_label' => 'Owner Form',
            'retrieval_status' => BusinessSource::STATUS_SUCCESS,
        ]);

        foreach (['business_name' => 'Aurora Salon', 'city' => 'Mumbai'] as $k => $v) {
            ExtractedFact::create([
                'business_id' => $business->id,
                'source_id' => $source->id,
                'fact_key' => $k,
                'fact_label' => ucfirst($k),
                'fact_value' => $v,
                'verification_status' => ExtractedFact::STATUS_VERIFIED,
            ]);
        }

        $website = Website::create([
            'business_id' => $business->id,
            'user_id' => $user->id,
            'title' => 'Aurora Salon — Mumbai',
            'slug' => $slug,
            'category_template' => 'salon',
            'theme_config' => ['primary_color' => '#4F46E5', 'accent_color' => '#0EA5E9'],
            'status' => Website::STATUS_DRAFT,
            'current_version_number' => 1,
        ]);

        WebsiteSection::create([
            'website_id' => $website->id,
            'section_key' => 'hero',
            'section_type' => 'hero',
            'heading' => 'Aurora Salon',
            'sort_order' => 1,
            'is_visible' => true,
            'content_json' => ['body' => 'Welcome to Aurora Salon in Mumbai.'],
        ]);

        WebsiteSection::create([
            'website_id' => $website->id,
            'section_key' => 'contact',
            'section_type' => 'contact',
            'heading' => 'Contact',
            'sort_order' => 2,
            'is_visible' => true,
            'content_json' => ['contact' => ['phone' => '9876543210']],
        ]);

        return $website;
    }

    public function test_draft_site_is_not_publicly_accessible_until_published_and_unpublish_hides_it(): void
    {
        $user = User::factory()->create();
        $website = $this->createWebsiteForPublish($user, 'aurora-salon');

        // Draft must return 404 publicly
        $this->get('/sites/aurora-salon')->assertNotFound();

        // Publish
        $this->actingAs($user)->post("/websites/{$website->id}/publish", [
            'slug' => 'aurora-salon',
        ])->assertRedirect();

        $this->assertSame(Website::STATUS_PUBLISHED, $website->fresh()->status);

        // Public visitor (guest) can view published website
        auth()->logout();
        $this->get('/sites/aurora-salon')
            ->assertOk()
            ->assertSee('Aurora Salon');

        // Unpublish
        $this->actingAs($user)->post("/websites/{$website->id}/unpublish")
            ->assertRedirect();

        $this->assertSame(Website::STATUS_UNPUBLISHED, $website->fresh()->status);
        auth()->logout();
        $this->get('/sites/aurora-salon')->assertNotFound();
    }

    public function test_unresolved_conflict_and_duplicate_slug_block_publishing(): void
    {
        $user = User::factory()->create();
        $site1 = $this->createWebsiteForPublish($user, 'taken-slug');
        $site1->update(['status' => Website::STATUS_PUBLISHED]);

        $site2 = $this->createWebsiteForPublish($user, 'second-site');

        // Duplicate slug blocked
        $this->actingAs($user)->post("/websites/{$site2->id}/publish", [
            'slug' => 'taken-slug',
        ])->assertSessionHasErrors('publish');

        // Unresolved conflict blocked
        SourceConflict::create([
            'business_id' => $site2->business_id,
            'fact_key' => 'phone',
            'fact_label' => 'Phone Number',
            'candidate_facts' => [],
            'resolution_status' => SourceConflict::STATUS_UNRESOLVED,
        ]);

        $this->actingAs($user)->post("/websites/{$site2->id}/publish", [
            'slug' => 'second-site',
        ])->assertSessionHasErrors('publish');
    }

    public function test_private_pdf_is_never_accessible_via_public_media_route(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $website = $this->createWebsiteForPublish($user, 'secure-site');
        $website->update(['status' => Website::STATUS_PUBLISHED]);

        Storage::disk('local')->put('private/test.pdf', '%PDF-1.4 test');
        $pdfFile = BusinessFile::create([
            'business_id' => $website->business_id,
            'file_category' => 'pdf_document',
            'original_filename' => 'secret-pricing.pdf',
            'stored_path' => 'private/test.pdf',
            'storage_disk' => 'local',
            'mime_type' => 'application/pdf',
            'file_size' => 12,
            'approved_for_website' => false,
        ]);

        $this->get("/sites/secure-site/media/{$pdfFile->id}")->assertNotFound();
    }

    public function test_manual_section_edit_updates_published_site_and_version_restore_reverts_content(): void
    {
        $user = User::factory()->create();
        $website = $this->createWebsiteForPublish($user, 'editable-salon');

        $this->actingAs($user)->post("/websites/{$website->id}/publish", [
            'slug' => 'editable-salon',
        ])->assertRedirect();

        $hero = $website->sections()->where('section_key', 'hero')->firstOrFail();

        $this->actingAs($user)->patch("/websites/{$website->id}/sections/{$hero->id}", [
            'heading' => 'Updated Aurora Salon Heading',
            'is_visible' => '1',
            'body' => 'Updated verified copy for Mumbai clients.',
        ])->assertRedirect();

        // Published public URL immediately reflects latest approved saved content
        auth()->logout();
        $this->get('/sites/editable-salon')
            ->assertOk()
            ->assertSee('Updated Aurora Salon Heading')
            ->assertSee('Updated verified copy for Mumbai clients.');

        // Restore version #1 (initial publish snapshot)
        $version1 = $website->versions()->where('version_number', 1)->firstOrFail();
        $this->actingAs($user)->post("/websites/{$website->id}/versions/{$version1->id}/restore")
            ->assertRedirect();

        $this->assertSame('Aurora Salon', $hero->fresh()->heading);
    }
}
