<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessFile;
use App\Models\BusinessSource;
use App\Models\ExtractedFact;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteMedia;
use App\Models\WebsiteSection;
use App\Services\WebsiteMediaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WebsiteMediaFallbackTest extends TestCase
{
    use RefreshDatabase;

    private function seedSiteWithoutImages(User $user, string $category = 'Salon'): Website
    {
        $business = Business::create([
            'user_id' => $user->id,
            'name' => 'Luxe Hair Studio',
            'city' => 'Pune',
            'category' => $category,
        ]);

        $source = BusinessSource::create([
            'business_id' => $business->id,
            'source_type' => BusinessSource::TYPE_MANUAL_FORM,
            'source_label' => 'Owner Form',
            'retrieval_status' => BusinessSource::STATUS_SUCCESS,
        ]);

        foreach (['business_name' => 'Luxe Hair Studio', 'city' => 'Pune'] as $k => $v) {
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
            'title' => 'Luxe Hair Studio — Pune',
            'slug' => 'luxe-hair-studio-' . uniqid(),
            'category_template' => 'salon',
            'theme_config' => ['primary_color' => '#4F46E5', 'accent_color' => '#0EA5E9'],
            'status' => Website::STATUS_PUBLISHED,
            'current_version_number' => 1,
        ]);

        WebsiteSection::create([
            'website_id' => $website->id,
            'section_key' => 'hero',
            'section_type' => 'hero',
            'heading' => 'Luxe Hair Studio',
            'sort_order' => 1,
            'is_visible' => true,
            'content_json' => ['body' => 'Modern styling in Pune.'],
        ]);

        WebsiteSection::create([
            'website_id' => $website->id,
            'section_key' => 'about',
            'section_type' => 'about',
            'heading' => 'About Us',
            'sort_order' => 2,
            'is_visible' => true,
            'content_json' => ['body' => 'Verified salon studio.'],
        ]);

        WebsiteSection::create([
            'website_id' => $website->id,
            'section_key' => 'services',
            'section_type' => 'services',
            'heading' => 'Services',
            'sort_order' => 3,
            'is_visible' => true,
            'content_json' => [
                'items' => [
                    ['title' => 'Haircut & Styling', 'price' => '₹500', 'description' => 'Precision cut', 'tag' => 'Hair'],
                ],
            ],
        ]);

        WebsiteSection::create([
            'website_id' => $website->id,
            'section_key' => 'gallery',
            'section_type' => 'gallery',
            'heading' => 'Gallery',
            'sort_order' => 4,
            'is_visible' => true,
            'content_json' => ['body' => 'Gallery'],
        ]);

        WebsiteSection::create([
            'website_id' => $website->id,
            'section_key' => 'footer',
            'section_type' => 'footer',
            'heading' => 'Footer',
            'sort_order' => 5,
            'is_visible' => true,
            'content_json' => ['body' => 'Luxe Hair Studio'],
        ]);

        return $website;
    }

    public function test_owner_uploaded_images_take_priority_over_stock_images(): void
    {
        Storage::fake('local');
        Http::fake(); // Should not make any outbound stock API calls when owner image exists

        $user = User::factory()->create();
        $website = $this->seedSiteWithoutImages($user);

        Storage::disk('local')->put('private/owner-salon.jpg', 'imgbytes');
        $uploaded = BusinessFile::create([
            'business_id' => $website->business_id,
            'file_category' => 'image',
            'original_filename' => 'owner-salon.jpg',
            'stored_path' => 'private/owner-salon.jpg',
            'storage_disk' => 'local',
            'mime_type' => 'image/jpeg',
            'file_size' => 1024,
            'approved_for_website' => true,
        ]);

        app(WebsiteMediaService::class)->populateForWebsite($website);

        $this->assertDatabaseHas('website_media', [
            'website_id' => $website->id,
            'source_type' => WebsiteMedia::SOURCE_UPLOADED,
            'business_file_id' => $uploaded->id,
            'is_illustrative_stock' => false,
        ]);

        $this->assertDatabaseMissing('website_media', [
            'website_id' => $website->id,
            'source_type' => WebsiteMedia::SOURCE_STOCK,
        ]);

        Http::assertNothingSent();

        $publicHtml = $this->get("/sites/{$website->slug}")->assertOk()->getContent();
        $this->assertStringContainsString("/sites/{$website->slug}/media/{$uploaded->id}", $publicHtml);
        $this->assertStringNotContainsString('Illustrative stock image', $publicHtml);
    }

    public function test_licensed_stock_images_are_stored_with_attribution_and_shown_on_public_site_when_no_uploads_exist(): void
    {
        config()->set('services.stock_images.enabled', true);
        config()->set('services.stock_images.pexels_api_key', '');
        config()->set('services.stock_images.unsplash_access_key', '');

        $counter = 0;
        Http::fake([
            'https://commons.wikimedia.org/w/api.php*' => function () use (&$counter) {
                $counter++;
                return Http::response([
                    'query' => [
                        'pages' => [
                            [
                                'title' => "File:Salon_{$counter}.jpg",
                                'imageinfo' => [[
                                    'mime' => 'image/jpeg',
                                    'width' => 1200,
                                    'height' => 800,
                                    'thumburl' => "https://upload.wikimedia.org/sample_{$counter}_a.jpg",
                                    'descriptionurl' => "https://commons.wikimedia.org/wiki/File:Salon_{$counter}.jpg",
                                    'extmetadata' => [
                                        'LicenseShortName' => ['value' => 'CC BY-SA 4.0'],
                                        'Artist' => ['value' => 'Studio Photographer'],
                                    ],
                                ]],
                            ],
                            [
                                'title' => "File:NonCommercial_{$counter}.jpg",
                                'imageinfo' => [[
                                    'mime' => 'image/jpeg',
                                    'width' => 1200,
                                    'height' => 800,
                                    'thumburl' => "https://upload.wikimedia.org/blocked_nc_{$counter}.jpg",
                                    'descriptionurl' => "https://commons.wikimedia.org/wiki/File:NC.jpg",
                                    'extmetadata' => [
                                        'LicenseShortName' => ['value' => 'CC BY-NC 4.0'],
                                        'Artist' => ['value' => 'NC Author'],
                                    ],
                                ]],
                            ],
                        ],
                    ],
                ], 200);
            },
        ]);

        $user = User::factory()->create();
        $website = $this->seedSiteWithoutImages($user, 'Salon');

        app(WebsiteMediaService::class)->populateForWebsite($website);

        $this->assertDatabaseHas('website_media', [
            'website_id' => $website->id,
            'target_key' => 'hero',
            'source_type' => WebsiteMedia::SOURCE_STOCK,
            'provider' => 'wikimedia_commons',
            'license' => 'CC BY-SA 4.0',
            'is_illustrative_stock' => true,
            'retrieval_status' => WebsiteMedia::STATUS_SUCCESS,
        ]);

        // Non-commercial CC BY-NC image must NEVER be saved
        $this->assertDatabaseMissing('website_media', [
            'website_id' => $website->id,
            'license' => 'CC BY-NC 4.0',
        ]);

        // Both preview and published public page show the retrieved illustrative stock image + credits
        $publicHtml = $this->get("/sites/{$website->slug}")->assertOk()->getContent();
        $this->assertStringContainsString('https://upload.wikimedia.org/sample_1_a.jpg', $publicHtml);
        $this->assertStringContainsString('Illustrative image (CC BY-SA 4.0)', $publicHtml);
        $this->assertStringContainsString('Illustrative Stock Image Credits', $publicHtml);

        $previewHtml = $this->actingAs($user)->get("/websites/{$website->id}/preview-frame")->assertOk()->getContent();
        $this->assertStringContainsString('https://upload.wikimedia.org/sample_1_a.jpg', $previewHtml);
    }

    public function test_stock_retrieval_failure_retains_clean_placeholder(): void
    {
        config()->set('services.stock_images.enabled', true);
        config()->set('services.stock_images.pexels_api_key', '');
        config()->set('services.stock_images.unsplash_access_key', '');

        Http::fake([
            'https://commons.wikimedia.org/w/api.php*' => Http::response(['error' => 'Service unavailable'], 503),
        ]);

        $user = User::factory()->create();
        $website = $this->seedSiteWithoutImages($user, 'Salon');

        app(WebsiteMediaService::class)->populateForWebsite($website);

        $this->assertDatabaseHas('website_media', [
            'website_id' => $website->id,
            'target_key' => 'hero',
            'source_type' => WebsiteMedia::SOURCE_STOCK,
            'retrieval_status' => WebsiteMedia::STATUS_FAILED,
        ]);

        $publicHtml = $this->get("/sites/{$website->slug}")->assertOk()->getContent();
        $this->assertStringContainsString('Business photos can be uploaded and approved from the owner dashboard.', $publicHtml);
        $this->assertStringNotContainsString('Illustrative Stock Image Credits', $publicHtml);
    }
}
