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
use App\Services\PdfExtractionService;
use App\Services\SectionRegenerationService;
use App\Services\StockImageService;
use App\Services\ThemeGenerationService;
use App\Services\WebResearchService;
use App\Services\WebsiteGenerationService;
use App\Services\WebsiteMediaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WebsiteMediaAndThemeUpgradeTest extends TestCase
{
    use RefreshDatabase;

    private function seedVerifiedBusiness(User $user, string $name = 'Cafe Delhi Heights', string $category = 'Cafe', ?string $websiteUrl = null): Business
    {
        $business = Business::create([
            'user_id' => $user->id,
            'name' => $name,
            'city' => 'Navi Mumbai',
            'category' => $category,
            'website_url' => $websiteUrl,
        ]);

        $source = BusinessSource::create([
            'business_id' => $business->id,
            'source_type' => BusinessSource::TYPE_MANUAL_FORM,
            'source_label' => 'Owner Form',
            'retrieval_status' => BusinessSource::STATUS_SUCCESS,
        ]);

        foreach (['business_name' => $name, 'city' => 'Navi Mumbai', 'phone' => '+91 9876543210'] as $k => $v) {
            ExtractedFact::create([
                'business_id' => $business->id,
                'source_id' => $source->id,
                'fact_key' => $k,
                'fact_label' => ucfirst(str_replace('_', ' ', $k)),
                'fact_value' => $v,
                'verification_status' => ExtractedFact::STATUS_VERIFIED,
            ]);
        }

        return $business;
    }

    private function seedStructuredWebsite(User $user, Business $business, string $template = 'restaurant', string $status = Website::STATUS_PUBLISHED): Website
    {
        $theme = app(ThemeGenerationService::class)->generateForBusiness($business, $template);

        $website = Website::create([
            'business_id' => $business->id,
            'user_id' => $user->id,
            'title' => $business->name . ' - ' . $business->city,
            'slug' => \Illuminate\Support\Str::slug($business->name) . '-' . uniqid(),
            'category_template' => $template,
            'theme_config' => $theme,
            'status' => $status,
            'current_version_number' => 1,
        ]);

        WebsiteSection::create([
            'website_id' => $website->id,
            'section_key' => 'hero',
            'section_type' => 'hero',
            'heading' => $business->name,
            'sort_order' => 1,
            'is_visible' => true,
            'content_json' => ['eyebrow' => $business->category, 'body' => 'Authentic local hospitality.', 'cta_text' => 'Contact Us', 'cta_anchor' => 'contact'],
        ]);

        WebsiteSection::create([
            'website_id' => $website->id,
            'section_key' => 'about',
            'section_type' => 'about',
            'heading' => 'About Us',
            'sort_order' => 2,
            'is_visible' => true,
            'content_json' => ['body' => 'Crafted with verified details.'],
        ]);

        WebsiteSection::create([
            'website_id' => $website->id,
            'section_key' => 'menu',
            'section_type' => 'menu',
            'heading' => 'Menu',
            'sort_order' => 3,
            'is_visible' => true,
            'content_json' => [
                'items' => [
                    ['title' => 'Artisan Cold Brew', 'price' => '₹220', 'description' => 'Slow-steeped coffee.', 'tag' => 'Beverages'],
                    ['title' => 'Truffle Fries', 'price' => '₹280', 'description' => 'Crispy hand-cut fries.', 'tag' => 'Small Plates'],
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
            'content_json' => ['body' => 'Highlights'],
        ]);

        WebsiteSection::create([
            'website_id' => $website->id,
            'section_key' => 'contact',
            'section_type' => 'contact',
            'heading' => 'Contact',
            'sort_order' => 5,
            'is_visible' => true,
            'content_json' => ['contact' => ['phone' => '+91 9876543210', 'address' => $business->city]],
        ]);

        WebsiteSection::create([
            'website_id' => $website->id,
            'section_key' => 'footer',
            'section_type' => 'footer',
            'heading' => 'Footer',
            'sort_order' => 6,
            'is_visible' => true,
            'content_json' => ['body' => $business->name],
        ]);

        return $website;
    }

    public function test_pdf_embedded_photographs_are_extracted_while_blank_boxes_are_filtered_and_prioritized_over_stock(): void
    {
        Storage::fake('local');
        Http::fake();

        $user = User::factory()->create();
        $business = $this->seedVerifiedBusiness($user, 'Koffee Bean Roasters', 'Cafe');

        // Build a synthetic colorful 240x200 JPEG photo (passes color variance check)
        $gdPhoto = imagecreatetruecolor(240, 200);
        for ($y = 0; $y < 200; $y += 10) {
            for ($x = 0; $x < 240; $x += 10) {
                $col = imagecolorallocate($gdPhoto, ($x * 3) % 255, ($y * 5) % 255, (($x + $y) * 2) % 255);
                imagefilledrectangle($gdPhoto, $x, $y, $x + 9, $y + 9, $col);
            }
        }
        ob_start();
        imagejpeg($gdPhoto, null, 90);
        $photoJpeg = (string) ob_get_clean();
        imagedestroy($gdPhoto);

        // Build a plain white 240x200 table box (should be rejected as non-photo)
        $gdBlank = imagecreatetruecolor(240, 200);
        $white = imagecolorallocate($gdBlank, 255, 255, 255);
        imagefilledrectangle($gdBlank, 0, 0, 239, 199, $white);
        ob_start();
        imagejpeg($gdBlank, null, 90);
        $blankJpeg = (string) ob_get_clean();
        imagedestroy($gdBlank);

        $pdfBytes = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\nstream\n{$photoJpeg}\nendstream\nstream\n{$blankJpeg}\nendstream\n%%EOF";

        $source = BusinessSource::create([
            'business_id' => $business->id,
            'source_type' => BusinessSource::TYPE_UPLOADED_PDF,
            'source_label' => 'Menu PDF',
            'retrieval_status' => BusinessSource::STATUS_SUCCESS,
        ]);

        $pdfFile = BusinessFile::create([
            'business_id' => $business->id,
            'source_id' => $source->id,
            'file_category' => 'pdf_document',
            'original_filename' => 'cafe-menu.pdf',
            'stored_path' => 'private/cafe-menu.pdf',
            'storage_disk' => 'local',
            'mime_type' => 'application/pdf',
            'file_size' => strlen($pdfBytes),
            'approved_for_website' => false,
        ]);

        $extractedIds = app(PdfExtractionService::class)->extractEmbeddedImages(null, $pdfBytes, $pdfFile, $source);
        $this->assertCount(1, $extractedIds);

        $extractedRecord = BusinessFile::findOrFail($extractedIds[0]);
        $this->assertSame('pdf_extracted_image', $extractedRecord->file_category);
        $this->assertTrue($extractedRecord->approved_for_website);

        // Populate media when only Hero PDF image exists + stock unavailable
        config()->set('services.stock_images.enabled', false);
        $website = $this->seedStructuredWebsite($user, $business);
        app(WebsiteMediaService::class)->populateForWebsite($website);

        $this->assertDatabaseHas('website_media', [
            'website_id' => $website->id,
            'business_id' => $business->id,
            'target_type' => WebsiteMedia::TARGET_SECTION,
            'target_key' => 'hero',
            'source_type' => WebsiteMedia::SOURCE_PDF_EXTRACTED,
            'business_file_id' => $extractedRecord->id,
            'is_illustrative_stock' => false,
        ]);

        $publicHtml = $this->get("/sites/{$website->slug}")->assertOk()->getContent();
        $this->assertStringContainsString("/sites/{$website->slug}/media/{$extractedRecord->id}", $publicHtml);
    }

    public function test_official_website_public_images_and_branding_colors_are_extracted_and_prioritized_over_stock(): void
    {
        config()->set('services.stock_images.enabled', false);

        Http::fake([
            'https://auratech.example.com' => Http::response(
                '<!doctype html><html><head><title>Aura Tech Official</title>'
                . '<meta name="theme-color" content="#0EA5E9">'
                . '<meta property="og:image" content="https://auratech.example.com/images/hero-team.jpg">'
                . '<style>:root { --primary: #0F766E; }</style></head>'
                . '<body><h1>Aura Tech</h1><p>Verified enterprise cloud and software solutions in Pune for growing businesses.</p>'
                . '<img src="/images/office-lab.png" width="800" height="500" alt="Aura Tech Engineering Lab">'
                . '<img src="/favicon.ico" width="16" height="16" alt="icon">'
                . '</body></html>',
                200,
                ['Content-Type' => 'text/html']
            ),
            '*' => Http::response('[]', 200),
        ]);

        $user = User::factory()->create();
        $business = $this->seedVerifiedBusiness($user, 'Aura Tech Systems', 'Technology / IT', 'https://auratech.example.com');

        // Bypass public-DNS check in fake HTTP environment by checking HTML extraction logic cleanly through safeFetch mock
        $urlSafetyMock = $this->mock(\App\Services\UrlSafetyService::class);
        $urlSafetyMock->shouldReceive('safeFetch')->andReturn([
            'success' => true,
            'status' => 200,
            'body' => '<!doctype html><html><head><title>Aura Tech Official</title>'
                . '<meta name="theme-color" content="#0F766E">'
                . '<meta property="og:image" content="https://auratech.example.com/images/hero-team.jpg">'
                . '</head><body><p>Aura Tech Systems provides cloud software engineering services in Navi Mumbai.</p>'
                . '<img src="/images/office-lab.png" width="800" height="500" alt="Aura Tech Engineering Lab">'
                . '</body></html>',
            'final_url' => 'https://auratech.example.com',
            'content_type' => 'text/html',
            'error' => null,
        ]);
        $urlSafetyMock->shouldReceive('validatePublicUrl')->andReturn(['safe' => true, 'reason' => null, 'normalized_url' => 'https://auratech.example.com']);

        app(WebResearchService::class)->fetchPublicUrlSource(
            $business,
            'https://auratech.example.com',
            BusinessSource::TYPE_EXISTING_WEBSITE,
            'Official Business Website'
        );

        $source = BusinessSource::where('business_id', $business->id)
            ->where('source_type', BusinessSource::TYPE_EXISTING_WEBSITE)
            ->firstOrFail();

        $this->assertContains('#0F766E', $source->retrieval_metadata['branding_colors'] ?? []);
        $this->assertCount(2, $source->retrieval_metadata['extracted_images'] ?? []);

        $theme = app(ThemeGenerationService::class)->generateForBusiness($business->fresh('sources'), 'it_company');
        $this->assertSame('#0F766E', $theme['primary_color']);
        $this->assertSame('official_website_branding', $theme['theme_source']);

        $website = $this->seedStructuredWebsite($user, $business, 'it_company');
        app(WebsiteMediaService::class)->populateForWebsite($website);

        $this->assertDatabaseHas('website_media', [
            'website_id' => $website->id,
            'target_type' => WebsiteMedia::TARGET_SECTION,
            'target_key' => 'hero',
            'source_type' => WebsiteMedia::SOURCE_OFFICIAL_WEBSITE,
            'image_url' => 'https://auratech.example.com/images/hero-team.jpg',
            'is_illustrative_stock' => false,
        ]);

        $this->assertDatabaseHas('website_media', [
            'website_id' => $website->id,
            'target_type' => WebsiteMedia::TARGET_SECTION,
            'target_key' => 'about',
            'source_type' => WebsiteMedia::SOURCE_OFFICIAL_WEBSITE,
            'image_url' => 'https://auratech.example.com/images/office-lab.png',
        ]);
    }

    public function test_stock_images_are_cached_tailored_per_category_and_avoid_duplicates_across_sections(): void
    {
        Cache::flush();
        config()->set('services.stock_images.enabled', true);
        config()->set('services.stock_images.pexels_api_key', '');
        config()->set('services.stock_images.unsplash_access_key', '');

        $imgIdx = 0;
        Http::fake([
            'https://commons.wikimedia.org/w/api.php*' => function () use (&$imgIdx) {
                $pages = [];
                for ($i = 0; $i < 4; $i++) {
                    $imgIdx++;
                    $pages[(string) $imgIdx] = [
                        'title' => "File:CafePhoto{$imgIdx}.jpg",
                        'imageinfo' => [[
                            'url' => "https://upload.wikimedia.org/wikipedia/commons/cafe-{$imgIdx}.jpg",
                            'thumburl' => "https://upload.wikimedia.org/wikipedia/commons/thumb/cafe-{$imgIdx}.jpg",
                            'descriptionurl' => "https://commons.wikimedia.org/wiki/File:CafePhoto{$imgIdx}.jpg",
                            'width' => 1200,
                            'height' => 800,
                            'mime' => 'image/jpeg',
                            'extmetadata' => [
                                'LicenseShortName' => ['value' => 'CC BY-SA 4.0'],
                                'Artist' => ['value' => 'Cafe Photographer'],
                                'ImageDescription' => ['value' => 'Specialty coffee cafe photo'],
                            ],
                        ]],
                    ];
                }

                return Http::response(['query' => ['pages' => $pages]], 200);
            },
        ]);

        $stockService = app(StockImageService::class);
        $first = $stockService->searchImages('specialty coffee cafe', 3);
        $second = $stockService->searchImages('specialty coffee cafe', 3);
        $this->assertTrue($first['success']);
        $this->assertSame($first['images'], $second['images']);
        Http::assertSentCount(1); // Cache prevented redundant API call

        $user = User::factory()->create();
        $cafe = $this->seedVerifiedBusiness($user, 'Cafe Delhi Heights', 'Cafe');
        $website = $this->seedStructuredWebsite($user, $cafe, 'restaurant');

        app(WebsiteMediaService::class)->populateForWebsite($website);

        $heroMedia = WebsiteMedia::where('website_id', $website->id)->where('target_key', 'hero')->firstOrFail();
        $aboutMedia = WebsiteMedia::where('website_id', $website->id)->where('target_key', 'about')->firstOrFail();
        $galleryUrls = WebsiteMedia::where('website_id', $website->id)
            ->where('target_type', WebsiteMedia::TARGET_GALLERY)
            ->where('retrieval_status', WebsiteMedia::STATUS_SUCCESS)
            ->pluck('image_url')
            ->all();

        $this->assertNotSame($heroMedia->image_url, $aboutMedia->image_url);
        $this->assertNotEmpty($galleryUrls);
        $this->assertNotContains($heroMedia->image_url, $galleryUrls);
        $this->assertNotNull($heroMedia->business_id);
        $this->assertNotNull($heroMedia->description);
    }

    public function test_category_themes_differ_logo_color_extraction_works_and_regeneration_preserves_theme(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();

        $cafe = $this->seedVerifiedBusiness($user, 'Bean & Brew Cafe', 'Cafe');
        $it = $this->seedVerifiedBusiness($user, 'CloudPulse Solutions', 'Technology / IT');

        $themeService = app(ThemeGenerationService::class);
        $cafeTheme = $themeService->generateForBusiness($cafe, 'restaurant');
        $itTheme = $themeService->generateForBusiness($it, 'it_company');

        $this->assertNotSame($cafeTheme['primary_color'], $itTheme['primary_color']);
        $this->assertSame('warm', $cafeTheme['surface_style']);
        $this->assertSame('slate', $itTheme['surface_style']);

        // Create a vibrant purple 120x120 PNG logo for IT business and verify logo color detection
        $gdLogo = imagecreatetruecolor(120, 120);
        $purple = imagecolorallocate($gdLogo, 124, 58, 237); // #7C3AED
        imagefilledrectangle($gdLogo, 0, 0, 119, 119, $purple);
        ob_start();
        imagepng($gdLogo);
        $logoPng = (string) ob_get_clean();
        imagedestroy($gdLogo);

        Storage::disk('local')->put('private/logo.png', $logoPng);
        BusinessFile::create([
            'business_id' => $it->id,
            'file_category' => 'logo',
            'original_filename' => 'brand-logo.png',
            'stored_path' => 'private/logo.png',
            'storage_disk' => 'local',
            'mime_type' => 'image/png',
            'file_size' => strlen($logoPng),
            'approved_for_website' => true,
        ]);

        $logoTheme = $themeService->generateForBusiness($it->fresh('files'), 'it_company');
        $this->assertSame('logo_branding', $logoTheme['theme_source']);
        $this->assertSame('#7030E0', $logoTheme['primary_color']);

        // Verify section regeneration leaves theme_config untouched
        $website = $this->seedStructuredWebsite($user, $cafe, 'restaurant');
        $originalTheme = $website->theme_config;
        $aboutSection = $website->sections()->where('section_type', 'about')->firstOrFail();

        $geminiMock = $this->mock(\App\Services\GeminiService::class);
        $geminiMock->shouldReceive('regenerateSection')->once()->andReturn([
            'success' => true,
            'data' => [
                'requires_verification' => false,
                'section' => [
                    'heading' => 'Our Cafe Story',
                    'content' => ['body' => 'Freshly roasted coffee in Navi Mumbai.'],
                ],
            ],
            'error' => null,
        ]);

        $regenService = app(SectionRegenerationService::class);
        $result = $regenService->regenerate($aboutSection, 'Make copy warmer');
        $this->assertTrue($result['success']);

        $regenService->accept($aboutSection->fresh(), $user);
        $this->assertSame($originalTheme, $website->fresh()->theme_config);
    }

    public function test_preview_and_published_render_parity_and_refresh_media_preserves_existing_data(): void
    {
        Storage::fake('local');
        Http::fake();
        config()->set('services.stock_images.enabled', false);

        $user = User::factory()->create();
        $business = $this->seedVerifiedBusiness($user, 'Cafe Delhi Heights', 'Cafe');
        $website = $this->seedStructuredWebsite($user, $business, 'restaurant', Website::STATUS_PUBLISHED);

        $this->actingAs($user);

        // Refresh media route works even when stock search fails (falls back cleanly to placeholders)
        $this->post(route('websites.media.refresh', $website))->assertRedirect();

        $previewHtml = $this->get(route('websites.preview.frame', $website))->assertOk()->getContent();
        $publicHtml = $this->get("/sites/{$website->slug}")->assertOk()->getContent();

        $expectedPrimary = $website->theme_config['primary_color'];
        $this->assertStringContainsString("--site-primary: {$expectedPrimary}", $previewHtml);
        $this->assertStringContainsString("--site-primary: {$expectedPrimary}", $publicHtml);
        $this->assertStringContainsString('id="site-desktop-nav"', $previewHtml);
        $this->assertStringContainsString('id="site-mobile-toggle"', $previewHtml);
        $this->assertStringContainsString('id="mobile-site-nav"', $previewHtml);
        $this->assertStringContainsString('Dish photo not uploaded', $publicHtml);

        // Verified facts count remains completely untouched
        $this->assertSame(3, ExtractedFact::where('business_id', $business->id)->where('verification_status', ExtractedFact::STATUS_VERIFIED)->count());
    }

    public function test_website_builder_and_all_blade_templates_compile_without_raw_directives(): void
    {
        $compiler = app('blade.compiler');
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views')));

        foreach ($iterator as $file) {
            if ($file->isDir() || ! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $compiled = $compiler->compileString((string) file_get_contents($file->getPathname()));
            $this->assertDoesNotMatchRegularExpression(
                '/(^|[^a-zA-Z0-9_])@(if|elseif|else|endif|foreach|endforeach|csrf|php|endphp|selected|section|endsection)\b/',
                $compiled,
                'Raw Blade directive found in compiled template: ' . $file->getPathname()
            );
            $this->assertDoesNotMatchRegularExpression(
                '/\{\{\s*\$[a-zA-Z_]/',
                $compiled,
                'Raw Blade echo expression found in compiled template: ' . $file->getPathname()
            );
        }

        $user = User::factory()->create();
        $business = $this->seedVerifiedBusiness($user, 'Cafe Delhi Heights', 'Cafe');
        $website = $this->seedStructuredWebsite($user, $business, 'restaurant', Website::STATUS_DRAFT);

        $builderHtml = $this->actingAs($user)
            ->get(route('websites.builder', $website))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString($website->title, $builderHtml);
        $this->assertStringContainsString('Theme &amp; Metadata', $builderHtml);
        $this->assertStringContainsString('Refresh Media', $builderHtml);
        $this->assertStringNotContainsString('@if', $builderHtml);
        $this->assertStringNotContainsString('@foreach', $builderHtml);
        $this->assertStringNotContainsString('@csrf', $builderHtml);
        $this->assertStringNotContainsString('@php', $builderHtml);
        $this->assertStringNotContainsString('{{ $website', $builderHtml);
    }

    public function test_stock_image_service_rejects_irrelevant_historical_wildlife_and_wrong_category_images(): void
    {
        Cache::flush();
        config()->set('services.stock_images.enabled', true);
        config()->set('services.stock_images.pexels_api_key', '');
        config()->set('services.stock_images.unsplash_access_key', '');

        Http::fake([
            'https://commons.wikimedia.org/w/api.php*' => Http::response([
                'query' => [
                    'pages' => [
                        '1' => [
                            'title' => 'File:002 Jabiru feeding its babies in their nest.jpg',
                            'imageinfo' => [[
                                'url' => 'https://upload.wikimedia.org/bird.jpg',
                                'thumburl' => 'https://upload.wikimedia.org/thumb/bird.jpg',
                                'descriptionurl' => 'https://commons.wikimedia.org/wiki/File:Bird.jpg',
                                'width' => 1200,
                                'height' => 800,
                                'mime' => 'image/jpeg',
                                'extmetadata' => [
                                    'LicenseShortName' => ['value' => 'CC BY-SA 4.0'],
                                    'ImageDescription' => ['value' => 'Wildlife bird dining in wetlands'],
                                ],
                            ]],
                        ],
                        '2' => [
                            'title' => 'File:1915 advertisment for XLNT Foods.jpg',
                            'imageinfo' => [[
                                'url' => 'https://upload.wikimedia.org/1915-ad.jpg',
                                'thumburl' => 'https://upload.wikimedia.org/thumb/1915-ad.jpg',
                                'descriptionurl' => 'https://commons.wikimedia.org/wiki/File:1915_ad.jpg',
                                'width' => 1200,
                                'height' => 800,
                                'mime' => 'image/jpeg',
                                'extmetadata' => [
                                    'LicenseShortName' => ['value' => 'Public domain'],
                                    'ImageDescription' => ['value' => 'Historic food delivery advertisement'],
                                ],
                            ]],
                        ],
                        '3' => [
                            'title' => 'File:Hairdresser styling client in modern salon.jpg',
                            'imageinfo' => [[
                                'url' => 'https://upload.wikimedia.org/salon.jpg',
                                'thumburl' => 'https://upload.wikimedia.org/thumb/salon.jpg',
                                'descriptionurl' => 'https://commons.wikimedia.org/wiki/File:Salon.jpg',
                                'width' => 1200,
                                'height' => 800,
                                'mime' => 'image/jpeg',
                                'extmetadata' => [
                                    'LicenseShortName' => ['value' => 'CC BY-SA 4.0'],
                                    'ImageDescription' => ['value' => 'Hair salon interior'],
                                ],
                            ]],
                        ],
                        '4' => [
                            'title' => 'File:Modern coffee cafe dining table interior.jpg',
                            'imageinfo' => [[
                                'url' => 'https://upload.wikimedia.org/relevant-cafe.jpg',
                                'thumburl' => 'https://upload.wikimedia.org/thumb/relevant-cafe.jpg',
                                'descriptionurl' => 'https://commons.wikimedia.org/wiki/File:Cafe.jpg',
                                'width' => 1280,
                                'height' => 853,
                                'mime' => 'image/jpeg',
                                'extmetadata' => [
                                    'LicenseShortName' => ['value' => 'CC BY-SA 4.0'],
                                    'ImageDescription' => ['value' => 'Modern cafe dining interior with coffee'],
                                ],
                            ]],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $res = app(StockImageService::class)->searchImages('cafe coffee interior', 4, [
            'must_match_any' => ['cafe', 'coffee', 'espresso'],
            'avoid_terms' => ['salon', 'hairdresser'],
        ]);

        $this->assertTrue($res['success']);
        $this->assertCount(1, $res['images']);
        $this->assertSame('https://upload.wikimedia.org/thumb/relevant-cafe.jpg', $res['images'][0]['image_url']);

        // When only irrelevant images exist for a query, service returns failure so placeholder renders instead
        $onlyBad = app(StockImageService::class)->searchImages('delivery food box', 4, [
            'must_match_any' => ['delivery', 'courier', 'meal box'],
            'avoid_terms' => ['1915', 'advertisment', 'advertisement'],
        ]);

        $this->assertFalse($onlyBad['success']);
        $this->assertSame([], $onlyBad['images']);
    }
}
