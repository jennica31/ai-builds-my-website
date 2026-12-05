<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessSource;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WebResearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_web_research_handles_success_blocked_social_tavily_and_duplicate_name_mismatch(): void
    {
        config()->set('services.gemini.api_key', 'test-key-not-real');
        config()->set('services.web_research.provider', 'tavily');
        config()->set('services.tavily.api_key', 'tvly-test-key');

        Http::fake([
            'https://spicegarden.example*' => Http::response(
                '<html><head><title>Spice Garden Bistro Pune</title></head><body><p>Spice Garden Bistro in Pune. Phone: +91 9876543210. Hours: 11 AM - 11 PM</p></body></html>',
                200
            ),
            'https://instagram.com/*' => Http::response('<html><body>Log in to continue</body></html>', 403),
            'https://api.tavily.com/search*' => Http::response([
                'query' => '"Spice Garden Bistro" Pune Restaurant',
                'results' => [
                    [
                        'title' => 'Hotel Gandharva Shivajinagar Pune',
                        'url' => 'https://mapquest.example/hotel-gandharva-pune',
                        'content' => 'Hotel Gandharva in Shivajinagar Pune offers rooms and conference hall.',
                        'score' => 0.45,
                    ],
                    [
                        'title' => 'Spice Garden Bistro Jaipur',
                        'url' => 'https://directory.example/spice-jaipur',
                        'content' => 'Spice Garden Bistro in Jaipur offers Rajasthani thali. Phone: +91 9999988888',
                        'score' => 0.85,
                    ],
                ],
            ], 200),
            'https://generativelanguage.googleapis.com/*' => function ($request) {
                $payload = $request->data();
                $promptText = (string) ($payload['contents'][0]['parts'][0]['text'] ?? '');

                if (str_contains($promptText, 'actually belongs to THIS exact target business')) {
                    $isJaipur = str_contains($promptText, 'Jaipur');
                    return Http::response([
                        'candidates' => [[
                            'content' => [
                                'parts' => [[
                                    'text' => json_encode([
                                        'matched' => ! $isJaipur,
                                        'confidence' => $isJaipur ? 'low' : 'high',
                                        'reason' => $isJaipur ? 'City mismatch: Jaipur != Pune' : 'Matches Pune restaurant',
                                    ]),
                                ]],
                            ],
                        ]],
                    ], 200);
                }

                return Http::response([
                    'candidates' => [[
                        'content' => [
                            'parts' => [[
                                'text' => json_encode([
                                    'facts' => [
                                        [
                                            'fact_key' => 'opening_hours',
                                            'fact_label' => 'Opening Hours',
                                            'fact_value' => '11 AM - 11 PM',
                                            'structured_value' => null,
                                            'confidence' => 'high',
                                        ],
                                    ],
                                ]),
                            ]],
                        ],
                    ]],
                ], 200);
            },
        ]);

        $user = User::factory()->create();
        $business = Business::create([
            'user_id' => $user->id,
            'name' => 'Spice Garden Bistro',
            'city' => 'Pune',
            'category' => 'Restaurant',
            'website_url' => 'https://spicegarden.example',
            'instagram_url' => 'https://instagram.com/spicegardenpune',
        ]);

        $this->actingAs($user)
            ->post("/businesses/{$business->id}/research")
            ->assertRedirect(route('businesses.verification', $business));

        $this->assertDatabaseHas('business_sources', [
            'business_id' => $business->id,
            'source_type' => BusinessSource::TYPE_EXISTING_WEBSITE,
            'retrieval_status' => BusinessSource::STATUS_SUCCESS,
        ]);

        $this->assertDatabaseHas('business_sources', [
            'business_id' => $business->id,
            'source_type' => BusinessSource::TYPE_SOCIAL_LINK,
            'retrieval_status' => BusinessSource::STATUS_BLOCKED,
        ]);

        $webSearchSource = BusinessSource::where('business_id', $business->id)
            ->where('source_type', BusinessSource::TYPE_WEB_SEARCH)
            ->firstOrFail();

        // Conservative marking: identity mismatch sets retrieval_status to partial (unverified), never success
        $this->assertSame(BusinessSource::STATUS_PARTIAL, $webSearchSource->retrieval_status);
        $this->assertSame('Live Web Search (Tavily)', $webSearchSource->source_label);
        $this->assertSame(1, $webSearchSource->retrieval_metadata['discarded_irrelevant_count'] ?? 0);
        $this->assertFalse($webSearchSource->retrieval_metadata['identity_match']['matched'] ?? true);

        // Unrelated hotel and duplicate Jaipur business were rejected; neither polluted facts
        $this->assertDatabaseMissing('extracted_facts', [
            'business_id' => $business->id,
            'fact_value' => '+91 9999988888',
        ]);

        // Matched Pune website hours were extracted
        $this->assertDatabaseHas('extracted_facts', [
            'business_id' => $business->id,
            'fact_key' => 'opening_hours',
            'fact_value' => '11 AM - 11 PM',
        ]);
    }

    public function test_tavily_irrelevant_city_only_results_are_discarded_and_marked_unverified(): void
    {
        config()->set('services.gemini.api_key', 'test-key');
        config()->set('services.web_research.provider', 'tavily');
        config()->set('services.tavily.api_key', 'tvly-test-key');

        Http::fake([
            'https://api.tavily.com/search*' => Http::response([
                'query' => '"Spice Garden Bistro" Pune Restaurant',
                'results' => [
                    [
                        'title' => 'Hotel Gandharva Shivajinagar Pune',
                        'url' => 'https://mapquest.example/hotel-gandharva',
                        'content' => 'Hotel Gandharva in Pune Shivajinagar',
                        'score' => 0.1,
                    ],
                    [
                        'title' => 'College of Engineering Pune',
                        'url' => 'https://rocketreach.example/coep',
                        'content' => 'Engineering college in Shivajinagar Pune',
                        'score' => 0.05,
                    ],
                ],
            ], 200),
        ]);

        $user = User::factory()->create();
        $business = Business::create([
            'user_id' => $user->id,
            'name' => 'Spice Garden Bistro',
            'city' => 'Pune',
            'category' => 'Restaurant',
        ]);

        $this->actingAs($user)->post("/businesses/{$business->id}/research")->assertRedirect();

        $webSearchSource = BusinessSource::where('business_id', $business->id)
            ->where('source_type', BusinessSource::TYPE_WEB_SEARCH)
            ->firstOrFail();

        $this->assertSame(BusinessSource::STATUS_PARTIAL, $webSearchSource->retrieval_status);
        $this->assertSame(2, $webSearchSource->retrieval_metadata['discarded_irrelevant_count']);
        $this->assertCount(0, $webSearchSource->retrieval_metadata['grounding_chunks']);
        $this->assertSame(0, $business->facts()->count());
    }

    public function test_tavily_rate_limit_or_auth_error_is_recorded_honestly(): void
    {
        config()->set('services.gemini.api_key', '');
        config()->set('services.web_research.provider', 'tavily');
        config()->set('services.tavily.api_key', 'tvly-test-key');

        Http::fake([
            'https://api.tavily.com/search*' => Http::response(['detail' => ['error' => 'Rate limit exceeded']], 429),
        ]);

        $user = User::factory()->create();
        $business = Business::create([
            'user_id' => $user->id,
            'name' => 'Spice Garden Bistro',
            'city' => 'Pune',
        ]);

        $this->actingAs($user)
            ->post("/businesses/{$business->id}/research")
            ->assertRedirect(route('businesses.verification', $business));

        $this->assertDatabaseHas('business_sources', [
            'business_id' => $business->id,
            'source_type' => BusinessSource::TYPE_WEB_SEARCH,
            'retrieval_status' => BusinessSource::STATUS_FAILED,
        ]);
    }
}
