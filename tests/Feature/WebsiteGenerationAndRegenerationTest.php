<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessSource;
use App\Models\ExtractedFact;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteSection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WebsiteGenerationAndRegenerationTest extends TestCase
{
    use RefreshDatabase;

    private function createVerifiedBusiness(User $user, string $category = 'Restaurant'): Business
    {
        $business = Business::create([
            'user_id' => $user->id,
            'name' => 'Spice Garden Bistro',
            'city' => 'Pune',
            'category' => $category,
            'phone' => '9876543210',
        ]);

        $source = BusinessSource::create([
            'business_id' => $business->id,
            'source_type' => BusinessSource::TYPE_MANUAL_FORM,
            'source_label' => 'Owner Form',
            'retrieval_status' => BusinessSource::STATUS_SUCCESS,
        ]);

        foreach (['business_name' => 'Spice Garden Bistro', 'city' => 'Pune', 'phone' => '9876543210'] as $k => $v) {
            ExtractedFact::create([
                'business_id' => $business->id,
                'source_id' => $source->id,
                'fact_key' => $k,
                'fact_label' => ucfirst($k),
                'fact_value' => $v,
                'verification_status' => ExtractedFact::STATUS_VERIFIED,
            ]);
        }

        return $business;
    }

    public function test_ai_generates_category_website_and_regenerates_only_target_section(): void
    {
        config()->set('services.gemini.api_key', 'test-key');

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => function ($request) {
                $prompt = (string) ($request->data()['contents'][0]['parts'][0]['text'] ?? '');

                if (str_contains($prompt, 'Regenerate ONLY this single website section')) {
                    if (str_contains($prompt, 'unverified discount')) {
                        return Http::response([
                            'candidates' => [[
                                'content' => ['parts' => [[
                                    'text' => json_encode([
                                        'requires_verification' => true,
                                        'verification_message' => 'Please verify discount offers first before publishing them.',
                                        'section' => ['heading' => 'About Us', 'content' => ['body' => 'Original verified body']],
                                    ]),
                                ]]],
                            ]],
                        ], 200);
                    }

                    return Http::response([
                        'candidates' => [[
                            'content' => ['parts' => [[
                                'text' => json_encode([
                                    'requires_verification' => false,
                                    'verification_message' => '',
                                    'section' => [
                                        'heading' => 'Our Story in Pune',
                                        'content' => [
                                            'eyebrow' => 'Updated Story',
                                            'subheading' => 'Warm hospitality in Pune',
                                            'body' => 'Serving Pune guests with verified dishes.',
                                        ],
                                    ],
                                ]),
                            ]]],
                        ]],
                    ], 200);
                }

                return Http::response([
                    'candidates' => [[
                        'content' => ['parts' => [[
                            'text' => json_encode([
                                'website_title' => 'Spice Garden Bistro — Pune',
                                'meta_description' => 'Spice Garden Bistro in Pune.',
                                'sections' => [
                                    ['section_key' => 'hero', 'section_type' => 'hero', 'heading' => 'Spice Garden Bistro', 'content' => ['body' => 'Located in Pune.', 'cta_text' => 'Contact Us', 'cta_anchor' => 'contact']],
                                    ['section_key' => 'about', 'section_type' => 'about', 'heading' => 'About Us', 'content' => ['body' => 'Initial verified about text.']],
                                    ['section_key' => 'menu', 'section_type' => 'menu', 'heading' => 'Menu', 'content' => ['items' => [['title' => 'Paneer Tikka', 'price' => '₹320', 'description' => '', 'tag' => '']]]],
                                    ['section_key' => 'gallery', 'section_type' => 'gallery', 'heading' => 'Gallery', 'content' => ['body' => 'Photos']],
                                    ['section_key' => 'contact', 'section_type' => 'contact', 'heading' => 'Contact', 'content' => ['contact' => ['phone' => '9876543210']]],
                                    ['section_key' => 'footer', 'section_type' => 'footer', 'heading' => 'Footer', 'content' => ['body' => 'Spice Garden Bistro, Pune']],
                                ],
                            ]),
                        ]]],
                    ]],
                ], 200);
            },
        ]);

        $user = User::factory()->create();
        $business = $this->createVerifiedBusiness($user, 'Restaurant');

        $this->actingAs($user)->post("/businesses/{$business->id}/generate", [
            'category_template' => 'restaurant',
        ])->assertRedirect();

        $website = Website::firstOrFail();
        $this->assertSame('restaurant', $website->category_template);
        $this->assertDatabaseHas('website_sections', ['website_id' => $website->id, 'section_key' => 'menu']);

        $aboutSection = WebsiteSection::where('website_id', $website->id)->where('section_key', 'about')->firstOrFail();
        $heroSection = WebsiteSection::where('website_id', $website->id)->where('section_key', 'hero')->firstOrFail();

        $this->actingAs($user)->get("/websites/{$website->id}/builder")->assertOk()->assertSee('Website Sections');
        $this->actingAs($user)->get("/websites/{$website->id}/sections/{$aboutSection->id}")->assertOk()->assertSee('AI Section Regeneration');
        $this->actingAs($user)->get("/websites/{$website->id}/preview")->assertOk()->assertSee('Responsive Preview');
        $this->actingAs($user)->get("/websites/{$website->id}/preview-frame")
            ->assertOk()
            ->assertSee('Spice Garden Bistro')
            ->assertSee('Paneer Tikka')
            ->assertSee('₹320');
        $this->actingAs($user)->get("/websites/{$website->id}/versions")->assertOk()->assertSee('Version History');
        $this->actingAs($user)->get("/websites/{$website->id}/publish")->assertOk()->assertSee('Publish Management');

        // Requesting unverified facts should NOT overwrite or create pending candidate
        $this->actingAs($user)->post("/websites/{$website->id}/sections/{$aboutSection->id}/regenerate", [
            'instruction' => 'Add unverified discount 50% off today',
        ])->assertSessionHas('warning');
        $this->assertNull($aboutSection->fresh()->pending_regeneration_json);

        // Valid regeneration populates pending candidate ONLY on target section
        $this->actingAs($user)->post("/websites/{$website->id}/sections/{$aboutSection->id}/regenerate", [
            'instruction' => 'Make the About section warmer',
        ])->assertRedirect();

        $this->assertNotNull($aboutSection->fresh()->pending_regeneration_json);
        $this->assertNull($heroSection->fresh()->pending_regeneration_json);

        // Accept saves old content into website_versions first, then updates section
        $this->actingAs($user)->post("/websites/{$website->id}/sections/{$aboutSection->id}/accept")
            ->assertRedirect();

        $this->assertSame('Our Story in Pune', $aboutSection->fresh()->heading);
        $this->assertSame('Spice Garden Bistro', $heroSection->fresh()->heading);
        $this->assertDatabaseHas('website_versions', [
            'website_id' => $website->id,
            'version_number' => 2,
            'change_type' => 'section_regeneration',
        ]);
    }

    public function test_invalid_ai_json_response_fails_safely_without_creating_broken_website(): void
    {
        config()->set('services.gemini.api_key', 'test-key');

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => 'NOT VALID JSON AT ALL']]],
                ]],
            ], 200),
        ]);

        $user = User::factory()->create();
        $business = $this->createVerifiedBusiness($user);

        $this->actingAs($user)->post("/businesses/{$business->id}/generate")
            ->assertSessionHasErrors('generation');

        $this->assertSame(0, Website::count());
    }

    public function test_menu_hero_graphic_uses_object_contain_and_menu_items_use_dish_photo_or_placeholder(): void
    {
        $user = User::factory()->create();
        $business = $this->createVerifiedBusiness($user, 'Restaurant');

        $menuGraphic = \App\Models\BusinessFile::create([
            'business_id' => $business->id,
            'file_category' => 'price_list',
            'original_filename' => 'menu-card.png',
            'stored_path' => 'private/menu-card.png',
            'storage_disk' => 'local',
            'mime_type' => 'image/png',
            'file_size' => 1024,
            'approved_for_website' => true,
        ]);

        $website = Website::create([
            'business_id' => $business->id,
            'user_id' => $user->id,
            'title' => 'Spice Garden Bistro — Pune',
            'slug' => 'spice-garden-test-layout',
            'category_template' => 'restaurant',
            'theme_config' => ['primary_color' => '#9A3412', 'accent_color' => '#D97706', 'surface_style' => 'warm', 'font_family' => 'serif'],
            'status' => Website::STATUS_DRAFT,
            'current_version_number' => 1,
        ]);

        WebsiteSection::create([
            'website_id' => $website->id,
            'section_key' => 'hero',
            'section_type' => 'hero',
            'heading' => 'Home',
            'sort_order' => 1,
            'is_visible' => true,
            'content_json' => ['body' => 'Welcome', 'image_ids' => [$menuGraphic->id]],
        ]);

        WebsiteSection::create([
            'website_id' => $website->id,
            'section_key' => 'menu',
            'section_type' => 'menu',
            'heading' => 'Menu',
            'sort_order' => 2,
            'is_visible' => true,
            'content_json' => [
                'items' => [
                    ['title' => 'Paneer Tikka', 'price' => '₹320', 'tag' => 'Starters', 'description' => 'Grilled paneer'],
                    ['title' => 'Masala Papad', 'price' => '₹180', 'tag' => 'Starters', 'description' => 'Crispy papad'],
                ],
            ],
        ]);

        $html = $this->actingAs($user)
            ->get("/websites/{$website->id}/preview-frame")
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('object-contain', $html);
        $this->assertStringContainsString('images/menu/paneer-tikka.jpg', $html);
        $this->assertStringContainsString('Dish photo not uploaded', $html);
        $this->assertStringContainsString('whitespace-nowrap', $html);
        $this->assertStringContainsString('site-mobile-toggle', $html);

        $this->actingAs($user)
            ->get("/websites/{$website->id}/builder")
            ->assertOk()
            ->assertSee('setBuilderViewport');
    }
}

