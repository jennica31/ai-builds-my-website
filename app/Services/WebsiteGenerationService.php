<?php

namespace App\Services;

use App\Models\Business;
use App\Models\SourceConflict;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteSection;
use App\Models\WebsiteVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class WebsiteGenerationService
{
    public function __construct(
        private readonly GeminiService $geminiService,
        private readonly FactVerificationService $factVerificationService,
        private readonly WebsiteMediaService $websiteMediaService,
        private readonly ThemeGenerationService $themeGenerationService,
    ) {
    }

    public function resolveCategoryTemplate(?string $category): string
    {
        $cat = strtolower(trim((string) $category));

        return match (true) {
            str_contains($cat, 'restaurant') || str_contains($cat, 'cafe') || str_contains($cat, 'bakery') || str_contains($cat, 'food') => 'restaurant',
            str_contains($cat, 'salon') || str_contains($cat, 'spa') || str_contains($cat, 'beauty') => 'salon',
            str_contains($cat, 'it') || str_contains($cat, 'software') || str_contains($cat, 'tech') || str_contains($cat, 'agency') => 'it_company',
            str_contains($cat, 'coach') || str_contains($cat, 'academy') || str_contains($cat, 'institute') || str_contains($cat, 'tuition') => 'coaching_centre',
            default => 'general',
        };
    }

    /**
     * @return list<array{section_key: string, section_type: string, heading: string, purpose: string}>
     */
    public function getSectionBlueprint(string $templateKey): array
    {
        return match ($templateKey) {
            'restaurant' => [
                ['section_key' => 'hero', 'section_type' => 'hero', 'heading' => 'Home', 'purpose' => 'Hero introduction with verified restaurant name, city, cuisine/category, approved dish photo, and contact CTA'],
                ['section_key' => 'about', 'section_type' => 'about', 'heading' => 'About Us', 'purpose' => 'Verified story and dining overview without inventing history, years, or awards'],
                ['section_key' => 'menu', 'section_type' => 'menu', 'heading' => 'Menu', 'purpose' => 'Verified dishes grouped by category tag (e.g. Starters, Main Course, Breads, Beverages) with exact verified prices only'],
                ['section_key' => 'services', 'section_type' => 'services', 'heading' => 'Services', 'purpose' => 'Verified dining services such as Dine-in and Takeaway only (never invent delivery if not verified)'],
                ['section_key' => 'gallery', 'section_type' => 'gallery', 'heading' => 'Food Gallery', 'purpose' => 'Approved uploaded restaurant and dish photos using approved_images IDs'],
                ['section_key' => 'contact', 'section_type' => 'contact', 'heading' => 'Contact Information', 'purpose' => 'Verified phone and email only (leave opening_hours empty if not verified)'],
                ['section_key' => 'location', 'section_type' => 'location', 'heading' => 'Location & Address', 'purpose' => 'Verified street address and city'],
                ['section_key' => 'footer', 'section_type' => 'footer', 'heading' => 'Footer', 'purpose' => 'Business summary and verified city/contact'],
            ],
            'salon' => [
                ['section_key' => 'hero', 'section_type' => 'hero', 'heading' => 'Home', 'purpose' => 'Hero welcome with verified salon name and city'],
                ['section_key' => 'about', 'section_type' => 'about', 'heading' => 'About', 'purpose' => 'Verified salon overview'],
                ['section_key' => 'services', 'section_type' => 'services', 'heading' => 'Services', 'purpose' => 'Verified beauty/grooming services'],
                ['section_key' => 'pricing', 'section_type' => 'pricing', 'heading' => 'Pricing', 'purpose' => 'Verified service rates only'],
                ['section_key' => 'gallery', 'section_type' => 'gallery', 'heading' => 'Gallery', 'purpose' => 'Approved salon photographs'],
                ['section_key' => 'contact', 'section_type' => 'contact', 'heading' => 'Book & Contact', 'purpose' => 'Verified phone, address, hours, and booking CTA'],
                ['section_key' => 'footer', 'section_type' => 'footer', 'heading' => 'Footer', 'purpose' => 'Verified summary and links'],
            ],
            'it_company' => [
                ['section_key' => 'hero', 'section_type' => 'hero', 'heading' => 'Home', 'purpose' => 'Hero positioning using verified company description'],
                ['section_key' => 'about', 'section_type' => 'about', 'heading' => 'About Us', 'purpose' => 'Verified company overview and city'],
                ['section_key' => 'services', 'section_type' => 'services', 'heading' => 'Services', 'purpose' => 'Verified IT services and solutions'],
                ['section_key' => 'portfolio', 'section_type' => 'portfolio', 'heading' => 'Work & Capabilities', 'purpose' => 'Only verified project/capability details or approved images'],
                ['section_key' => 'technologies', 'section_type' => 'technologies', 'heading' => 'Technologies', 'purpose' => 'Only verified technologies/platforms mentioned in facts'],
                ['section_key' => 'contact', 'section_type' => 'contact', 'heading' => 'Contact Us', 'purpose' => 'Verified email, phone, address, and inquiry CTA'],
                ['section_key' => 'footer', 'section_type' => 'footer', 'heading' => 'Footer', 'purpose' => 'Verified footer'],
            ],
            'coaching_centre' => [
                ['section_key' => 'hero', 'section_type' => 'hero', 'heading' => 'Home', 'purpose' => 'Hero introduction with verified coaching institute name and city'],
                ['section_key' => 'about', 'section_type' => 'about', 'heading' => 'About', 'purpose' => 'Verified institute background'],
                ['section_key' => 'courses', 'section_type' => 'courses', 'heading' => 'Courses & Batches', 'purpose' => 'Verified courses, subjects, and verified fees only'],
                ['section_key' => 'admissions', 'section_type' => 'admissions', 'heading' => 'Admissions', 'purpose' => 'Verified admission/inquiry process and schedule if provided'],
                ['section_key' => 'contact', 'section_type' => 'contact', 'heading' => 'Contact', 'purpose' => 'Verified phone, email, address, hours'],
                ['section_key' => 'footer', 'section_type' => 'footer', 'heading' => 'Footer', 'purpose' => 'Verified footer'],
            ],
            default => [
                ['section_key' => 'hero', 'section_type' => 'hero', 'heading' => 'Home', 'purpose' => 'Hero welcome with verified name and city'],
                ['section_key' => 'about', 'section_type' => 'about', 'heading' => 'About', 'purpose' => 'Verified business overview'],
                ['section_key' => 'services', 'section_type' => 'services', 'heading' => 'Services & Offerings', 'purpose' => 'Verified products, services, and verified prices'],
                ['section_key' => 'why_choose_us', 'section_type' => 'why_choose_us', 'heading' => 'Highlights', 'purpose' => 'Only highlights directly supported by verified facts'],
                ['section_key' => 'gallery', 'section_type' => 'gallery', 'heading' => 'Gallery', 'purpose' => 'Approved uploaded business photos'],
                ['section_key' => 'contact', 'section_type' => 'contact', 'heading' => 'Contact', 'purpose' => 'Verified contact details and hours'],
                ['section_key' => 'footer', 'section_type' => 'footer', 'heading' => 'Footer', 'purpose' => 'Verified summary and links'],
            ],
        };
    }

    /**
     * Check whether the business is ready for fact-grounded website generation.
     *
     * @return array{ready: bool, blockers: list<string>, warnings: list<string>}
     */
    public function checkReadiness(Business $business): array
    {
        $blockers = [];
        $warnings = [];

        $unresolvedConflicts = $business->conflicts()
            ->where('resolution_status', SourceConflict::STATUS_UNRESOLVED)
            ->count();

        if ($unresolvedConflicts > 0) {
            $blockers[] = "Resolve {$unresolvedConflicts} conflicting fact(s) before generating the website.";
        }

        $report = $this->factVerificationService->getMissingAndStatusReport($business);

        if ($report['business_name']['status'] !== 'available' || $report['city']['status'] !== 'available') {
            $blockers[] = 'Verified business name and city are required.';
        }

        if ($report['phone']['status'] === 'missing' && $report['email']['status'] === 'missing') {
            $warnings[] = 'Neither a verified phone number nor email is present; the contact section will omit missing contact fields.';
        }
        if ($report['services']['status'] === 'missing' && $report['prices']['status'] === 'missing') {
            $warnings[] = 'No verified products, services, or prices were found yet.';
        }
        if ($business->files()->where('approved_for_website', true)->count() === 0) {
            $warnings[] = 'No approved photos uploaded; neutral visual placeholders will be used where needed.';
        }

        return [
            'ready' => $blockers === [],
            'blockers' => $blockers,
            'warnings' => $warnings,
        ];
    }

    /**
     * Generate and persist a new draft website using Gemini structured JSON output.
     *
     * @return array{success: bool, website: Website|null, error: string|null}
     */
    public function generate(Business $business, User $user, ?string $templateOverride = null): array
    {
        $readiness = $this->checkReadiness($business);
        if (! $readiness['ready']) {
            return [
                'success' => false,
                'website' => null,
                'error' => implode(' ', $readiness['blockers']),
            ];
        }

        $templateKey = $templateOverride ?: $this->resolveCategoryTemplate($business->category);
        $blueprint = $this->getSectionBlueprint($templateKey);
        $verifiedPayload = $this->factVerificationService->getVerifiedPayloadForWebsite($business);

        $aiResult = $this->geminiService->generateWebsiteContent(
            $business,
            $templateKey,
            $verifiedPayload,
            $blueprint
        );

        if (! $aiResult['success'] || ! is_array($aiResult['data'])) {
            return [
                'success' => false,
                'website' => null,
                'error' => $aiResult['error'] ?? 'Website generation failed.',
            ];
        }

        $payload = $aiResult['data'];
        $approvedImageIds = collect($verifiedPayload['approved_images'])->pluck('id')->all();
        $normalizedSections = $this->normalizeSections($payload['sections'] ?? [], $blueprint, $approvedImageIds);

        if ($normalizedSections === []) {
            return [
                'success' => false,
                'website' => null,
                'error' => 'AI response did not contain valid website sections. Please try again.',
            ];
        }

        $defaultTheme = $this->themeGenerationService->generateForBusiness($business, $templateKey);

        $website = DB::transaction(function () use ($business, $user, $templateKey, $payload, $normalizedSections, $defaultTheme) {
            $slug = $this->generateUniqueSlug($business->name);

            $website = Website::create([
                'business_id' => $business->id,
                'user_id' => $user->id,
                'title' => substr(trim((string) ($payload['website_title'] ?? $business->name)), 0, 255),
                'slug' => $slug,
                'meta_description' => substr(trim((string) ($payload['meta_description'] ?? '')), 0, 300),
                'category_template' => $templateKey,
                'theme_config' => $defaultTheme,
                'status' => Website::STATUS_DRAFT,
                'current_version_number' => 1,
            ]);

            $snapshotSections = [];
            foreach ($normalizedSections as $index => $sec) {
                $createdSection = WebsiteSection::create([
                    'website_id' => $website->id,
                    'section_key' => $sec['section_key'],
                    'section_type' => $sec['section_type'],
                    'heading' => $sec['heading'],
                    'sort_order' => $index + 1,
                    'is_visible' => $sec['is_visible'],
                    'content_json' => $sec['content'],
                ]);

                $snapshotSections[] = [
                    'section_key' => $createdSection->section_key,
                    'section_type' => $createdSection->section_type,
                    'heading' => $createdSection->heading,
                    'sort_order' => $createdSection->sort_order,
                    'is_visible' => $createdSection->is_visible,
                    'content_json' => $createdSection->content_json,
                ];
            }

            WebsiteVersion::create([
                'website_id' => $website->id,
                'version_number' => 1,
                'change_type' => 'initial_generation',
                'change_summary' => 'Initial AI-generated website from verified business facts',
                'sections_snapshot' => $snapshotSections,
                'theme_snapshot' => $defaultTheme,
                'created_by' => $user->id,
            ]);

            return $website;
        });

        try {
            $this->websiteMediaService->populateForWebsite($website);
        } catch (\Throwable $e) {
            Log::warning('Website fallback media population failed safely', [
                'website_id' => $website->id,
                'message' => $e->getMessage(),
            ]);
        }

        return [
            'success' => true,
            'website' => $website->load('sections'),
            'error' => null,
        ];
    }

    public function generateUniqueSlug(string $businessName, ?int $ignoreWebsiteId = null): string
    {
        $base = Str::slug($businessName) ?: 'business-site';
        $base = substr($base, 0, 160);
        $slug = $base;
        $counter = 2;

        while (
            Website::where('slug', $slug)
                ->when($ignoreWebsiteId, fn ($q) => $q->where('id', '!=', $ignoreWebsiteId))
                ->exists()
        ) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }

    /**
     * Validate and sanitize AI-generated sections into trusted structured arrays.
     *
     * @param list<array<string, mixed>> $rawSections
     * @param list<array<string, mixed>> $blueprint
     * @param list<int> $approvedImageIds
     * @return list<array<string, mixed>>
     */
    public function normalizeSections(array $rawSections, array $blueprint, array $approvedImageIds): array
    {
        $byKey = [];
        foreach ($rawSections as $sec) {
            if (is_array($sec) && ! empty($sec['section_key'])) {
                $byKey[(string) $sec['section_key']] = $sec;
            }
        }

        $result = [];
        foreach ($blueprint as $bp) {
            $key = $bp['section_key'];
            $source = $byKey[$key] ?? null;
            if (! is_array($source)) {
                continue;
            }

            $content = is_array($source['content'] ?? null) ? $source['content'] : [];
            $result[] = [
                'section_key' => $key,
                'section_type' => $bp['section_type'],
                'heading' => $this->cleanText((string) ($source['heading'] ?? $bp['heading']), 255) ?: $bp['heading'],
                'is_visible' => array_key_exists('is_visible', $source) ? (bool) $source['is_visible'] : true,
                'content' => $this->sanitizeSectionContent($content, $approvedImageIds),
            ];
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $content
     * @param list<int> $approvedImageIds
     * @return array<string, mixed>
     */
    public function sanitizeSectionContent(array $content, array $approvedImageIds): array
    {
        $items = [];
        if (is_array($content['items'] ?? null)) {
            foreach (array_slice($content['items'], 0, 30) as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $title = $this->cleanText((string) ($item['title'] ?? ''), 180);
                $desc = $this->cleanText((string) ($item['description'] ?? ''), 600);
                $price = $this->cleanText((string) ($item['price'] ?? ''), 80);
                $tag = $this->cleanText((string) ($item['tag'] ?? ''), 60);
                if ($title !== '' || $desc !== '') {
                    $items[] = [
                        'title' => $title,
                        'description' => $desc,
                        'price' => $price,
                        'tag' => $tag,
                    ];
                }
            }
        }

        $rawContact = is_array($content['contact'] ?? null) ? $content['contact'] : [];
        $contact = [
            'phone' => $this->cleanText((string) ($rawContact['phone'] ?? ''), 80),
            'email' => $this->cleanText((string) ($rawContact['email'] ?? ''), 191),
            'address' => $this->cleanText((string) ($rawContact['address'] ?? ''), 500),
            'opening_hours' => $this->cleanText((string) ($rawContact['opening_hours'] ?? ''), 255),
        ];

        $imageIds = [];
        if (is_array($content['image_ids'] ?? null)) {
            foreach ($content['image_ids'] as $id) {
                $intId = (int) $id;
                if (in_array($intId, $approvedImageIds, true) && ! in_array($intId, $imageIds, true)) {
                    $imageIds[] = $intId;
                }
            }
        }

        return [
            'eyebrow' => $this->cleanText((string) ($content['eyebrow'] ?? ''), 100),
            'subheading' => $this->cleanText((string) ($content['subheading'] ?? ''), 400),
            'body' => $this->cleanText((string) ($content['body'] ?? ''), 3000),
            'cta_text' => $this->cleanText((string) ($content['cta_text'] ?? ''), 80),
            'cta_anchor' => preg_replace('/[^a-z0-9_\-]/i', '', (string) ($content['cta_anchor'] ?? 'contact')),
            'items' => $items,
            'contact' => $contact,
            'image_ids' => $imageIds,
        ];
    }

    private function cleanText(string $value, int $maxLength): string
    {
        $stripped = trim(strip_tags($value));

        return mb_substr($stripped, 0, $maxLength);
    }
}

