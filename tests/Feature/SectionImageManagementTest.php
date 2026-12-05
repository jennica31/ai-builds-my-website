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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SectionImageManagementTest extends TestCase
{
    use RefreshDatabase;

    private function createBusinessWithWebsite(User $user, string $name = 'Cafe Delhi Heights', string $category = 'Cafe', string $status = Website::STATUS_PUBLISHED): array
    {
        $business = Business::create([
            'user_id' => $user->id,
            'name' => $name,
            'city' => 'Navi Mumbai',
            'category' => $category,
        ]);

        $source = BusinessSource::create([
            'business_id' => $business->id,
            'source_type' => BusinessSource::TYPE_MANUAL_FORM,
            'source_label' => 'Owner Input',
            'retrieval_status' => BusinessSource::STATUS_SUCCESS,
        ]);

        ExtractedFact::create([
            'business_id' => $business->id,
            'source_id' => $source->id,
            'fact_key' => 'business_name',
            'fact_label' => 'Business Name',
            'fact_value' => $name,
            'verification_status' => ExtractedFact::STATUS_VERIFIED,
        ]);

        $website = Website::create([
            'business_id' => $business->id,
            'user_id' => $user->id,
            'title' => $name,
            'slug' => \Illuminate\Support\Str::slug($name) . '-' . uniqid(),
            'category_template' => $category === 'Salon' ? 'salon' : 'restaurant',
            'theme_config' => [
                'primary_color' => '#78350F',
                'secondary_color' => '#451A03',
                'accent_color' => '#C2410C',
                'surface_style' => 'warm',
                'font_family' => 'serif',
            ],
            'status' => $status,
            'current_version_number' => 1,
        ]);

        $hero = WebsiteSection::create([
            'website_id' => $website->id,
            'section_key' => 'hero',
            'section_type' => 'hero',
            'heading' => $name,
            'sort_order' => 1,
            'is_visible' => true,
            'content_json' => ['body' => 'Welcome to ' . $name],
        ]);

        $about = WebsiteSection::create([
            'website_id' => $website->id,
            'section_key' => 'about',
            'section_type' => 'about',
            'heading' => 'About Us',
            'sort_order' => 2,
            'is_visible' => true,
            'content_json' => ['body' => 'Our verified story.'],
        ]);

        $menu = WebsiteSection::create([
            'website_id' => $website->id,
            'section_key' => 'menu',
            'section_type' => 'menu',
            'heading' => 'Menu',
            'sort_order' => 3,
            'is_visible' => true,
            'content_json' => [
                'items' => [
                    ['title' => 'Paninis', 'price' => '₹260', 'description' => 'Fresh toasted paninis', 'tag' => 'Cafe'],
                ],
            ],
        ]);

        $gallery = WebsiteSection::create([
            'website_id' => $website->id,
            'section_key' => 'gallery',
            'section_type' => 'gallery',
            'heading' => 'Gallery',
            'sort_order' => 4,
            'is_visible' => true,
            'content_json' => ['body' => 'Gallery photos'],
        ]);

        $contact = WebsiteSection::create([
            'website_id' => $website->id,
            'section_key' => 'contact',
            'section_type' => 'contact',
            'heading' => 'Contact',
            'sort_order' => 5,
            'is_visible' => true,
            'content_json' => ['contact' => ['address' => 'Navi Mumbai']],
        ]);

        WebsiteSection::create([
            'website_id' => $website->id,
            'section_key' => 'footer',
            'section_type' => 'footer',
            'heading' => 'Footer',
            'sort_order' => 6,
            'is_visible' => true,
            'content_json' => ['body' => $name],
        ]);

        return [$business, $website, compact('hero', 'about', 'menu', 'gallery', 'contact')];
    }

    public function test_builder_shows_manage_images_for_all_sections_and_upload_updates_preview_and_published_preserving_theme(): void
    {
        Storage::fake('local');
        Http::fake();

        $user = User::factory()->create();
        [$business, $website, $sections] = $this->createBusinessWithWebsite($user);

        $builderHtml = $this->actingAs($user)
            ->get(route('websites.builder', $website))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Manage Images', $builderHtml);
        $this->assertStringContainsString(route('websites.sections.images', [$website, $sections['hero']]), $builderHtml);
        $this->assertStringContainsString(route('websites.sections.images', [$website, $sections['gallery']]), $builderHtml);
        $this->assertStringContainsString(route('websites.sections.images', [$website, $sections['contact']]), $builderHtml);

        $this->get(route('websites.sections.images', [$website, $sections['hero']]))->assertOk();

        // Upload valid image to Hero
        $file = UploadedFile::fake()->image('cafe-hero.jpg', 900, 600);
        $originalTheme = $website->theme_config;
        $originalBody = $sections['hero']->content_json['body'];

        $this->post(route('websites.sections.images.upload', [$website, $sections['hero']]), [
            'file' => $file,
            'target_type' => WebsiteMedia::TARGET_SECTION,
            'target_key' => 'hero',
            'alt_text' => 'Custom cafe seating',
        ])->assertRedirect();

        $uploadedFile = BusinessFile::where('business_id', $business->id)->latest('id')->firstOrFail();
        Storage::disk('local')->assertExists($uploadedFile->stored_path);

        $this->assertDatabaseHas('website_media', [
            'business_id' => $business->id,
            'website_id' => $website->id,
            'website_section_id' => $sections['hero']->id,
            'target_type' => WebsiteMedia::TARGET_SECTION,
            'target_key' => 'hero',
            'source_type' => WebsiteMedia::SOURCE_UPLOADED,
            'business_file_id' => $uploadedFile->id,
            'retrieval_status' => WebsiteMedia::STATUS_SUCCESS,
        ]);

        // Theme, other sections, verified facts, and section copy stay unchanged
        $this->assertSame($originalTheme, $website->fresh()->theme_config);
        $this->assertSame($originalBody, $sections['hero']->fresh()->content_json['body']);
        $this->assertSame(1, ExtractedFact::where('business_id', $business->id)->count());

        // Preview and published site both render the newly uploaded Hero image
        $previewHtml = $this->get(route('websites.preview.frame', $website))->assertOk()->getContent();
        $publicHtml = $this->get("/sites/{$website->slug}")->assertOk()->getContent();

        $this->assertStringContainsString(route('businesses.files.preview', [$business, $uploadedFile->id]), $previewHtml);
        $this->assertStringContainsString(route('sites.media', [$website->slug, $uploadedFile->id]), $publicHtml);
    }

    public function test_replace_and_remove_preserve_original_files_and_isolate_sections_and_websites(): void
    {
        Storage::fake('local');
        Http::fake();

        $user = User::factory()->create();
        [$business, $siteA, $sectionsA] = $this->createBusinessWithWebsite($user, 'Cafe Delhi Heights', 'Cafe', Website::STATUS_PUBLISHED);

        // Create second website for the SAME business
        $siteB = Website::create([
            'business_id' => $business->id,
            'user_id' => $user->id,
            'title' => 'Cafe Delhi Heights Express',
            'slug' => 'cafe-express-' . uniqid(),
            'category_template' => 'restaurant',
            'theme_config' => $siteA->theme_config,
            'status' => Website::STATUS_PUBLISHED,
            'current_version_number' => 1,
        ]);
        $heroB = WebsiteSection::create([
            'website_id' => $siteB->id,
            'section_key' => 'hero',
            'section_type' => 'hero',
            'heading' => 'Express Hero',
            'sort_order' => 1,
            'is_visible' => true,
            'content_json' => ['body' => 'Express outlet.'],
        ]);

        $this->actingAs($user);

        // Upload image 1 to Site A Hero
        $firstUpload = UploadedFile::fake()->image('hero-one.jpg', 800, 600);
        $this->post(route('websites.sections.images.upload', [$siteA, $sectionsA['hero']]), [
            'file' => $firstUpload,
            'target_type' => WebsiteMedia::TARGET_SECTION,
            'target_key' => 'hero',
        ])->assertRedirect();
        $file1 = BusinessFile::where('business_id', $business->id)->latest('id')->firstOrFail();

        // Assign same existing file to Site B Hero via Existing Library
        $this->post(route('websites.sections.images.existing', [$siteB, $heroB]), [
            'target_type' => WebsiteMedia::TARGET_SECTION,
            'target_key' => 'hero',
            'business_file_id' => $file1->id,
        ])->assertRedirect();

        // Replace Site B Hero with image 2 — Site A MUST still use file1!
        $secondUpload = UploadedFile::fake()->image('hero-two.png', 800, 600);
        $this->post(route('websites.sections.images.upload', [$siteB, $heroB]), [
            'file' => $secondUpload,
            'target_type' => WebsiteMedia::TARGET_SECTION,
            'target_key' => 'hero',
        ])->assertRedirect();
        $file2 = BusinessFile::where('business_id', $business->id)->latest('id')->firstOrFail();

        $this->assertDatabaseHas('website_media', [
            'website_id' => $siteA->id,
            'target_key' => 'hero',
            'business_file_id' => $file1->id,
        ]);
        $this->assertDatabaseHas('website_media', [
            'website_id' => $siteB->id,
            'target_key' => 'hero',
            'business_file_id' => $file2->id,
        ]);

        // Remove image from Site B Hero — file1 & file2 remain in DB/storage, Site A unaffected!
        $this->delete(route('websites.sections.images.remove', [$siteB, $heroB]), [
            'target_type' => WebsiteMedia::TARGET_SECTION,
            'target_key' => 'hero',
        ])->assertRedirect();

        Storage::disk('local')->assertExists($file1->stored_path);
        Storage::disk('local')->assertExists($file2->stored_path);
        $this->assertDatabaseHas('business_files', ['id' => $file1->id]);
        $this->assertDatabaseHas('business_files', ['id' => $file2->id]);

        $siteBHtml = $this->get("/sites/{$siteB->slug}")->assertOk()->getContent();
        $this->assertStringNotContainsString("/media/{$file2->id}", $siteBHtml);

        $siteAHtml = $this->get("/sites/{$siteA->slug}")->assertOk()->getContent();
        $this->assertStringContainsString("/media/{$file1->id}", $siteAHtml);
    }

    public function test_gallery_multi_image_and_menu_item_replace_search_and_security_validation(): void
    {
        Storage::fake('local');
        Cache::flush();
        config()->set('services.stock_images.enabled', true);
        config()->set('services.stock_images.pexels_api_key', '');
        config()->set('services.stock_images.unsplash_access_key', '');

        Http::fake([
            'https://commons.wikimedia.org/w/api.php*' => Http::response([
                'query' => [
                    'pages' => [
                        '10' => [
                            'title' => 'File:Fresh grilled panini sandwich cafe.jpg',
                            'imageinfo' => [[
                                'url' => 'https://upload.wikimedia.org/panini-fresh.jpg',
                                'thumburl' => 'https://upload.wikimedia.org/thumb/panini-fresh.jpg',
                                'descriptionurl' => 'https://commons.wikimedia.org/wiki/File:Panini.jpg',
                                'width' => 1200,
                                'height' => 800,
                                'mime' => 'image/jpeg',
                                'extmetadata' => [
                                    'LicenseShortName' => ['value' => 'CC BY-SA 4.0'],
                                    'Artist' => ['value' => 'Chef Photo'],
                                    'ImageDescription' => ['value' => 'Grilled panini sandwich in cafe'],
                                ],
                            ]],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        [$business, $website, $sections] = $this->createBusinessWithWebsite($owner);

        // Unauthorized user cannot access Manage Images endpoints
        $this->actingAs($stranger)
            ->get(route('websites.sections.images', [$website, $sections['gallery']]))
            ->assertForbidden();

        $this->actingAs($owner);

        // Invalid non-image payload disguised as .jpg is rejected cleanly
        $spoofed = UploadedFile::fake()->createWithContent('evil.jpg', '<?php echo "bad"; ?>');
        $this->post(route('websites.sections.images.upload', [$website, $sections['gallery']]), [
            'file' => $spoofed,
            'target_type' => WebsiteMedia::TARGET_GALLERY,
            'target_key' => 'new',
        ])->assertSessionHasErrors('file');

        // Upload 2 distinct gallery images
        $g1 = UploadedFile::fake()->image('gal-1.jpg', 700, 500);
        $g2 = UploadedFile::fake()->image('gal-2.png', 700, 500);

        $this->post(route('websites.sections.images.upload', [$website, $sections['gallery']]), [
            'file' => $g1,
            'target_type' => WebsiteMedia::TARGET_GALLERY,
            'target_key' => 'new',
        ])->assertRedirect();

        $this->post(route('websites.sections.images.upload', [$website, $sections['gallery']]), [
            'file' => $g2,
            'target_type' => WebsiteMedia::TARGET_GALLERY,
            'target_key' => 'new',
        ])->assertRedirect();

        $this->assertSame(2, WebsiteMedia::where('website_id', $website->id)->where('target_type', WebsiteMedia::TARGET_GALLERY)->count());

        // Search relevant stock images for Menu -> Paninis
        $searchResp = $this->getJson(route('websites.sections.images.search', [
            'website' => $website,
            'section' => $sections['menu'],
            'target_key' => 'paninis',
            'query' => 'grilled panini sandwich',
        ]))->assertOk();

        $searchResp->assertJsonPath('success', true);
        $searchResp->assertJsonPath('images.0.image_url', 'https://upload.wikimedia.org/thumb/panini-fresh.jpg');

        // Unsafe internal URL is blocked
        $this->post(route('websites.sections.images.stock', [$website, $sections['menu']]), [
            'target_type' => WebsiteMedia::TARGET_ITEM,
            'target_key' => 'paninis',
            'image_url' => 'http://127.0.0.1/internal.jpg',
        ])->assertSessionHasErrors('image_url');

        // Save selected relevant stock photo for Paninis card
        $this->post(route('websites.sections.images.stock', [$website, $sections['menu']]), [
            'target_type' => WebsiteMedia::TARGET_ITEM,
            'target_key' => 'paninis',
            'image_url' => 'https://upload.wikimedia.org/thumb/panini-fresh.jpg',
            'alt_text' => 'Grilled panini sandwich',
            'provider' => 'wikimedia_commons',
            'license' => 'CC BY-SA 4.0',
            'attribution_text' => 'Illustrative photo by Chef Photo via Wikimedia Commons (CC BY-SA 4.0)',
            'source_page_url' => 'https://commons.wikimedia.org/wiki/File:Panini.jpg',
        ])->assertRedirect();

        $publicHtml = $this->get("/sites/{$website->slug}")->assertOk()->getContent();
        $this->assertStringContainsString('https://upload.wikimedia.org/thumb/panini-fresh.jpg', $publicHtml);
        $this->assertStringContainsString('Illustrative photo by Chef Photo', $publicHtml);
    }

    public function test_image_editor_appears_immediately_after_upload_and_persists_non_destructive_crop_zoom_rotate_focal_point(): void
    {
        Storage::fake('local');
        Http::fake();

        $user = User::factory()->create();
        [$business, $website, $sections] = $this->createBusinessWithWebsite($user, 'Luxe Salon', 'Salon', Website::STATUS_PUBLISHED);

        $this->actingAs($user);

        // Upload a 1200x1200 original image for Hero (default 16:9)
        $uploadResp = $this->post(route('websites.sections.images.upload', [$website, $sections['hero']]), [
            'file' => UploadedFile::fake()->image('hero-square.jpg', 1200, 1200),
            'target_type' => WebsiteMedia::TARGET_SECTION,
            'target_key' => 'hero',
        ]);

        $media = WebsiteMedia::where('website_id', $website->id)->where('target_key', 'hero')->firstOrFail();
        $file = BusinessFile::findOrFail($media->business_file_id);

        // Redirect opens image editing interface immediately after upload
        $uploadResp->assertRedirect(route('websites.sections.images', [
            'website' => $website,
            'section' => $sections['hero'],
            'target_type' => WebsiteMedia::TARGET_SECTION,
            'target_key' => 'hero',
            'edit_media' => $media->id,
        ]));

        $editorHtml = $this->get(route('websites.sections.images', [
            'website' => $website,
            'section' => $sections['hero'],
            'target_type' => WebsiteMedia::TARGET_SECTION,
            'target_key' => 'hero',
            'edit_media' => $media->id,
        ]))->assertOk()->getContent();

        $this->assertStringContainsString('id="image-adjust-editor"', $editorHtml);
        $this->assertStringContainsString('Desktop Preview', $editorHtml);
        $this->assertStringContainsString('Mobile Preview', $editorHtml);
        $this->assertStringContainsString('Apply Adjustments', $editorHtml);

        // Apply crop (16:9), zoom (1.5x), pan, focal point, rotate (90), resize (800x450)
        $this->patch(route('websites.sections.images.adjust', [$website, $sections['hero'], $media]), [
            'aspect_ratio' => '16:9',
            'zoom' => 1.5,
            'offset_x' => 0.2,
            'offset_y' => -0.15,
            'focal_x' => 42,
            'focal_y' => 28,
            'rotation' => 90,
            'target_width' => 800,
            'target_height' => 450,
        ])->assertRedirect();

        $media->refresh();
        $this->assertNotNull($media->edited_file_path);
        Storage::disk('local')->assertExists($media->edited_file_path);
        Storage::disk('local')->assertExists($file->stored_path);

        // Original uploaded file remains 1200x1200 untouched!
        $origDim = @getimagesizefromstring(Storage::disk('local')->get($file->stored_path));
        $this->assertSame(1200, $origDim[0]);
        $this->assertSame(1200, $origDim[1]);

        // Cropped image file has exact adjusted dimensions 800x450
        $editedDim = @getimagesizefromstring(Storage::disk('local')->get($media->edited_file_path));
        $this->assertSame(800, $editedDim[0]);
        $this->assertSame(450, $editedDim[1]);

        // Preview & published pages reference adjusted media query string and render focal point
        $previewHtml = $this->get(route('websites.preview.frame', $website))->assertOk()->getContent();
        $publicHtml = $this->get("/sites/{$website->slug}")->assertOk()->getContent();
        $this->assertStringContainsString("media={$media->id}", $previewHtml);
        $this->assertStringContainsString("media={$media->id}", $publicHtml);
        $this->assertStringContainsString('object-position: 42% 28%', $publicHtml);
        $this->assertStringContainsString('aspect-video', $publicHtml);

        // Streamed adjusted bytes from public endpoint are 800x450
        $streamedResp = $this->get(route('sites.media', [$website->slug, $file->id, 'media' => $media->id]))->assertOk();
        $streamDim = @getimagesizefromstring($streamedResp->streamedContent());
        $this->assertSame(800, $streamDim[0]);
        $this->assertSame(450, $streamDim[1]);

        // Persists through unpublish + re-publish
        $website->update(['status' => Website::STATUS_DRAFT]);
        $website->update(['status' => Website::STATUS_PUBLISHED]);
        $this->assertStringContainsString("media={$media->id}", $this->get("/sites/{$website->slug}")->assertOk()->getContent());

        // Reset restores untouched original cleanly
        $this->delete(route('websites.sections.images.adjust.reset', [$website, $sections['hero'], $media]))->assertRedirect();
        $media->refresh();
        $this->assertNull($media->edited_file_path);
        $this->assertNull($media->edit_settings);
        Storage::disk('local')->assertExists($file->stored_path);
    }

    public function test_manual_section_image_is_preserved_when_section_is_regenerated_by_ai(): void
    {
        Storage::fake('local');
        Http::fake();

        $user = User::factory()->create();
        [$business, $website, $sections] = $this->createBusinessWithWebsite($user, 'Cafe Delhi Heights', 'Cafe', Website::STATUS_DRAFT);

        $this->actingAs($user);
        $this->post(route('websites.sections.images.upload', [$website, $sections['about']]), [
            'file' => UploadedFile::fake()->image('about-custom.png', 800, 600),
            'target_type' => WebsiteMedia::TARGET_SECTION,
            'target_key' => 'about',
        ])->assertRedirect();

        $aboutBefore = $sections['about']->fresh();
        $expectedImageIds = $aboutBefore->content_json['image_ids'] ?? [];
        $this->assertNotEmpty($expectedImageIds);

        $geminiMock = $this->mock(\App\Services\GeminiService::class);
        $geminiMock->shouldReceive('regenerateSection')->once()->andReturn([
            'success' => true,
            'data' => [
                'requires_verification' => false,
                'section' => [
                    'heading' => 'Updated Story',
                    'content' => ['body' => 'Fresh copy preserving verified facts.', 'image_ids' => []],
                ],
            ],
            'error' => null,
        ]);

        $regen = app(\App\Services\SectionRegenerationService::class);
        $regen->regenerate($aboutBefore, 'Improve clarity');
        $regen->accept($aboutBefore->fresh(), $user);

        $aboutAfter = $sections['about']->fresh();
        $this->assertSame('Updated Story', $aboutAfter->heading);
        $this->assertSame($expectedImageIds, $aboutAfter->content_json['image_ids'] ?? []);
    }

    public function test_global_builder_footer_renders_on_builder_pages_and_never_on_generated_websites_previews_or_published_sites(): void
    {
        $user = User::factory()->create();
        [$business, $website, $sections] = $this->createBusinessWithWebsite($user, 'New Ventures Studio', 'Cafe', Website::STATUS_PUBLISHED);

        $year = date('Y');
        $expectedCrafted = 'Website crafted by Jennica';
        $expectedCopyright = "© {$year} Jennica. All rights reserved.";

        $this->actingAs($user);

        $builderUrls = [
            route('dashboard'),
            route('businesses.index'),
            route('businesses.create'),
            route('businesses.show', $business),
            route('websites.index'),
            route('websites.builder', $website),
            route('websites.sections.edit', [$website, $sections['hero']]),
            route('websites.sections.images', [$website, $sections['hero']]),
            route('websites.preview', $website),
            route('websites.publish.show', $website),
            route('websites.versions.index', $website),
        ];

        foreach ($builderUrls as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, $expectedCrafted), "Expected single builder footer on {$url}");
            $this->assertStringContainsString($expectedCopyright, $html);
        }

        // Generated website preview-frame and publicly published site MUST NOT contain the builder attribution
        $previewFrameHtml = $this->get(route('websites.preview.frame', $website))->assertOk()->getContent();
        $publicSiteHtml = $this->get("/sites/{$website->slug}")->assertOk()->getContent();

        $this->assertStringNotContainsString('Jennica', $previewFrameHtml);
        $this->assertStringNotContainsString('Jennica', $publicSiteHtml);
        $this->assertStringNotContainsString('Website crafted by', $previewFrameHtml);
        $this->assertStringNotContainsString('Website crafted by', $publicSiteHtml);
    }
}
