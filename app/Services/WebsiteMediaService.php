<?php

namespace App\Services;

use App\Models\Business;
use App\Models\BusinessFile;
use App\Models\BusinessSource;
use App\Models\Website;
use App\Models\WebsiteMedia;
use App\Models\WebsiteSection;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class WebsiteMediaService
{
    public function __construct(
        private readonly StockImageService $stockImageService,
    ) {
    }

    /**
     * Populate website_media records enforcing the 5-tier global image priority:
     * 1) Owner-uploaded approved images
     * 2) Usable embedded photographs extracted from uploaded PDFs
     * 3) Permitted public images from the business's official website
     * 4) Category/service/section-tailored licensed stock images (never when owner uploads satisfy the site)
     * 5) Neutral placeholder when none of Priorities 1-4 yield a usable image
     */
    public function populateForWebsite(Website $website): void
    {
        $website->loadMissing(['business.files', 'business.sources', 'sections', 'media']);
        $business = $website->business;

        $allApprovedImages = $business->files
            ->filter(fn (BusinessFile $f) => $f->isImage() && $f->approved_for_website)
            ->values();

        $uploadedImages = $allApprovedImages
            ->filter(fn (BusinessFile $f) => $f->file_category !== 'pdf_extracted_image')
            ->values();

        $pdfImages = $allApprovedImages
            ->filter(fn (BusinessFile $f) => $f->file_category === 'pdf_extracted_image')
            ->values();

        $officialWebsiteImages = $this->collectOfficialWebsiteImages($business);

        $usedUrls = [];
        $usedFileIds = [];

        $heroSection = $website->sections->firstWhere('section_type', 'hero');
        $aboutSection = $website->sections->firstWhere('section_type', 'about');
        $gallerySection = $website->sections->firstWhere('section_type', 'gallery');

        // Priority 1: Owner-uploaded approved images.
        if ($uploadedImages->isNotEmpty()) {
            $this->recordUploadedMedia($website, $uploadedImages, $usedFileIds);

            // If supplementary PDF or official website images also exist for empty slots (about / secondary gallery), fill them without invoking stock APIs.
            $nonHeroPool = $this->buildBusinessPool($pdfImages, $officialWebsiteImages, $usedFileIds, $usedUrls);
            if ($aboutSection && $uploadedImages->count() < 2 && $nonHeroPool !== []) {
                $asset = array_shift($nonHeroPool);
                $this->persistPoolAsset($website, $aboutSection, WebsiteMedia::TARGET_SECTION, 'about', $asset, $usedFileIds, $usedUrls);
            }

            return;
        }

        // Priority 2 (PDF extracted) + Priority 3 (Official website) pool
        $businessPool = $this->buildBusinessPool($pdfImages, $officialWebsiteImages, $usedFileIds, $usedUrls);

        if ($heroSection && $businessPool !== []) {
            $asset = array_shift($businessPool);
            $this->persistPoolAsset($website, $heroSection, WebsiteMedia::TARGET_SECTION, 'hero', $asset, $usedFileIds, $usedUrls);
        }

        if ($aboutSection && $businessPool !== []) {
            $asset = array_shift($businessPool);
            $this->persistPoolAsset($website, $aboutSection, WebsiteMedia::TARGET_SECTION, 'about', $asset, $usedFileIds, $usedUrls);
        }

        $filledGallerySlots = 0;
        if ($gallerySection && $businessPool !== []) {
            while ($businessPool !== [] && $filledGallerySlots < 3) {
                $filledGallerySlots++;
                $asset = array_shift($businessPool);
                $this->persistPoolAsset(
                    $website,
                    $gallerySection,
                    WebsiteMedia::TARGET_GALLERY,
                    'gallery-' . $filledGallerySlots,
                    $asset,
                    $usedFileIds,
                    $usedUrls
                );
            }
        }

        // Track existing successful non-stock URLs so stock never repeats an already assigned URL
        $website->refresh();
        foreach ($website->media->where('retrieval_status', WebsiteMedia::STATUS_SUCCESS) as $existing) {
            if ($existing->image_url && ! in_array($existing->image_url, $usedUrls, true)) {
                $usedUrls[] = $existing->image_url;
            }
        }

        $category = trim((string) ($business->category ?: 'business'));
        $serviceHint = $this->extractServiceHint($business, $website);
        $queries = $this->buildCategoryQueries($category, $website->category_template, $serviceHint);

        // Priority 4: Fill remaining unassigned targets with category-tailored stock images
        if ($heroSection && ! $this->hasSuccessfulTarget($website, WebsiteMedia::TARGET_SECTION, 'hero')) {
            $this->assignStockForTarget(
                $website,
                $heroSection,
                WebsiteMedia::TARGET_SECTION,
                'hero',
                $queries['hero']['query'],
                $usedUrls,
                "Hero banner illustrative image for {$business->name}",
                $queries['hero']['criteria']
            );
        }

        if ($aboutSection && ! $this->hasSuccessfulTarget($website, WebsiteMedia::TARGET_SECTION, 'about')) {
            $this->assignStockForTarget(
                $website,
                $aboutSection,
                WebsiteMedia::TARGET_SECTION,
                'about',
                $queries['about']['query'],
                $usedUrls,
                "About section illustrative image for {$business->name}",
                $queries['about']['criteria']
            );
        }

        if ($gallerySection && $filledGallerySlots === 0) {
            $galleryQuery = $queries['gallery']['query'];
            $galleryCriteria = $queries['gallery']['criteria'];
            $res = $this->stockImageService->searchImages($galleryQuery, 6, $galleryCriteria);
            if ($res['success'] && $res['images'] !== []) {
                $slot = 1;
                foreach ($res['images'] as $img) {
                    if (in_array($img['image_url'], $usedUrls, true)) {
                        continue;
                    }
                    WebsiteMedia::updateOrCreate(
                        [
                            'website_id' => $website->id,
                            'target_type' => WebsiteMedia::TARGET_GALLERY,
                            'target_key' => 'gallery-' . $slot,
                        ],
                        [
                            'business_id' => $business->id,
                            'website_section_id' => $gallerySection->id,
                            'source_type' => WebsiteMedia::SOURCE_STOCK,
                            'image_url' => $img['image_url'],
                            'thumbnail_url' => $img['thumbnail_url'],
                            'alt_text' => $img['alt_text'],
                            'description' => "Gallery slot {$slot} illustrative image for {$business->name}",
                            'query_used' => $galleryQuery,
                            'provider' => $img['provider'],
                            'license' => $img['license'],
                            'attribution_text' => $img['attribution_text'],
                            'source_page_url' => $img['source_page_url'],
                            'is_illustrative_stock' => true,
                            'retrieval_status' => WebsiteMedia::STATUS_SUCCESS,
                            'error_message' => null,
                        ]
                    );
                    $usedUrls[] = $img['image_url'];
                    $slot++;
                    if ($slot > 3) {
                        break;
                    }
                }
            } else {
                WebsiteMedia::updateOrCreate(
                    [
                        'website_id' => $website->id,
                        'target_type' => WebsiteMedia::TARGET_GALLERY,
                        'target_key' => 'gallery-1',
                    ],
                    [
                        'business_id' => $business->id,
                        'website_section_id' => $gallerySection->id,
                        'source_type' => WebsiteMedia::SOURCE_STOCK,
                        'description' => 'Gallery fallback failed; showing clean placeholder',
                        'query_used' => $galleryQuery,
                        'is_illustrative_stock' => true,
                        'retrieval_status' => WebsiteMedia::STATUS_FAILED,
                        'error_message' => $res['error'] ?? 'No relevant stock gallery images retrieved.',
                    ]
                );
            }
        }

        // 4. Menu / Product / Service / Courses item cards fallback (cap at 12 items to keep generation fast)
        $itemSections = $website->sections->filter(fn (WebsiteSection $s) => in_array($s->section_type, ['menu', 'services', 'courses', 'portfolio'], true));
        $itemSearches = 0;
        foreach ($itemSections as $section) {
            foreach ($section->content_json['items'] ?? [] as $item) {
                $title = trim((string) ($item['title'] ?? ''));
                $slug = Str::slug($title);
                if ($slug === '' || $this->hasCuratedLocalMenuImage($slug)) {
                    continue;
                }
                if ($this->hasSuccessfulTarget($website, WebsiteMedia::TARGET_ITEM, $slug)) {
                    continue;
                }
                if ($itemSearches >= 12) {
                    break 2;
                }

                $itemPlan = $this->buildItemQueryAndCriteria(
                    $title,
                    $section->section_type,
                    $category,
                    $website->category_template,
                    (string) ($item['tag'] ?? ''),
                    (string) ($item['description'] ?? '')
                );

                $this->assignStockForTarget(
                    $website,
                    $section,
                    WebsiteMedia::TARGET_ITEM,
                    $slug,
                    $itemPlan['query'],
                    $usedUrls,
                    "Illustrative image for {$title}",
                    $itemPlan['criteria']
                );
                $itemSearches++;
            }
        }
    }

    /**
     * Safely refresh media for an existing website without deleting or overwriting approved owner uploads.
     */
    public function refreshForWebsite(Website $website): void
    {
        $website->loadMissing(['business.files', 'business.sources', 'sections', 'media']);

        $hasOwnerUploads = $website->business->files
            ->contains(fn (BusinessFile $f) => $f->isImage() && $f->approved_for_website && $f->file_category !== 'pdf_extracted_image');

        if (! $hasOwnerUploads) {
            // Allow superseded non-upload fallback rows to be re-evaluated cleanly while respecting owner-removed slots
            WebsiteMedia::where('website_id', $website->id)
                ->where('source_type', '!=', WebsiteMedia::SOURCE_UPLOADED)
                ->where('retrieval_status', '!=', WebsiteMedia::STATUS_REMOVED)
                ->delete();
        }

        $website->unsetRelation('media');
        $this->populateForWebsite($website);
    }

    /**
     * Build a structured media lookup map for Blade rendering on both Preview and Public views.
     *
     * @return array{
     *   sections: array<string, WebsiteMedia>,
     *   gallery: list<WebsiteMedia>,
     *   items: array<string, WebsiteMedia>,
     *   removed_sections: array<string, bool>,
     *   removed_gallery: bool,
     *   removed_items: array<string, bool>,
     *   attributions: list<array{text: string, url: string|null, license: string|null}>
     * }
     */
    public function resolveRenderMedia(Website $website): array
    {
        $website->loadMissing('media');

        $successfulMedia = $website->media
            ->where('retrieval_status', WebsiteMedia::STATUS_SUCCESS)
            ->whereIn('source_type', [
                WebsiteMedia::SOURCE_UPLOADED,
                WebsiteMedia::SOURCE_STOCK,
                WebsiteMedia::SOURCE_PDF_EXTRACTED,
                WebsiteMedia::SOURCE_OFFICIAL_WEBSITE,
            ]);

        $sections = [];
        $galleryUnsorted = [];
        $items = [];
        $attributions = [];
        $seenAttr = [];

        foreach ($successfulMedia as $media) {
            if ($media->target_type === WebsiteMedia::TARGET_SECTION) {
                $sections[$media->target_key] = $media;
            } elseif ($media->target_type === WebsiteMedia::TARGET_GALLERY) {
                $galleryUnsorted[] = $media;
            } elseif ($media->target_type === WebsiteMedia::TARGET_ITEM) {
                $items[$media->target_key] = $media;
            }

            if ($media->is_illustrative_stock && $media->attribution_text && ! isset($seenAttr[$media->attribution_text])) {
                $seenAttr[$media->attribution_text] = true;
                $attributions[] = [
                    'text' => $media->attribution_text,
                    'url' => $media->source_page_url,
                    'license' => $media->license,
                ];
            }
        }

        usort($galleryUnsorted, fn (WebsiteMedia $a, WebsiteMedia $b) => strnatcasecmp($a->target_key, $b->target_key));

        $removedSections = [];
        $removedItems = [];
        $hasRemovedGalleryMarker = false;

        foreach ($website->media->where('retrieval_status', WebsiteMedia::STATUS_REMOVED) as $removed) {
            if ($removed->target_type === WebsiteMedia::TARGET_SECTION) {
                $removedSections[$removed->target_key] = true;
            } elseif ($removed->target_type === WebsiteMedia::TARGET_ITEM) {
                $removedItems[$removed->target_key] = true;
            } elseif ($removed->target_type === WebsiteMedia::TARGET_GALLERY) {
                $hasRemovedGalleryMarker = true;
            }
        }

        return [
            'sections' => $sections,
            'gallery' => $galleryUnsorted,
            'items' => $items,
            'removed_sections' => $removedSections,
            'removed_gallery' => $hasRemovedGalleryMarker && $galleryUnsorted === [],
            'removed_items' => $removedItems,
            'attributions' => $attributions,
        ];
    }

    /**
     * @param Collection<int, BusinessFile> $uploadedImages
     * @param list<int> $usedFileIds
     */
    private function recordUploadedMedia(Website $website, Collection $uploadedImages, array &$usedFileIds): void
    {
        $heroSection = $website->sections->firstWhere('section_type', 'hero');
        $first = $uploadedImages->first();

        if ($heroSection && $first) {
            $usedFileIds[] = $first->id;
            WebsiteMedia::updateOrCreate(
                [
                    'website_id' => $website->id,
                    'target_type' => WebsiteMedia::TARGET_SECTION,
                    'target_key' => 'hero',
                ],
                [
                    'business_id' => $website->business_id,
                    'website_section_id' => $heroSection->id,
                    'source_type' => WebsiteMedia::SOURCE_UPLOADED,
                    'business_file_id' => $first->id,
                    'alt_text' => $first->original_filename,
                    'description' => "Owner uploaded hero asset ({$first->original_filename})",
                    'provider' => 'owner_upload',
                    'license' => 'Owner Uploaded Asset',
                    'is_illustrative_stock' => false,
                    'retrieval_status' => WebsiteMedia::STATUS_SUCCESS,
                    'error_message' => null,
                ]
            );
        }

        $aboutSection = $website->sections->firstWhere('section_type', 'about');
        if ($aboutSection && $uploadedImages->count() >= 2) {
            $second = $uploadedImages->get(1);
            if ($second) {
                $usedFileIds[] = $second->id;
                WebsiteMedia::updateOrCreate(
                    [
                        'website_id' => $website->id,
                        'target_type' => WebsiteMedia::TARGET_SECTION,
                        'target_key' => 'about',
                    ],
                    [
                        'business_id' => $website->business_id,
                        'website_section_id' => $aboutSection->id,
                        'source_type' => WebsiteMedia::SOURCE_UPLOADED,
                        'business_file_id' => $second->id,
                        'alt_text' => $second->original_filename,
                        'description' => "Owner uploaded about image ({$second->original_filename})",
                        'provider' => 'owner_upload',
                        'license' => 'Owner Uploaded Asset',
                        'is_illustrative_stock' => false,
                        'retrieval_status' => WebsiteMedia::STATUS_SUCCESS,
                        'error_message' => null,
                    ]
                );
            }
        }

        $gallerySection = $website->sections->firstWhere('section_type', 'gallery');
        if ($gallerySection) {
            foreach ($uploadedImages->values() as $idx => $file) {
                if (! in_array($file->id, $usedFileIds, true)) {
                    $usedFileIds[] = $file->id;
                }
                WebsiteMedia::updateOrCreate(
                    [
                        'website_id' => $website->id,
                        'target_type' => WebsiteMedia::TARGET_GALLERY,
                        'target_key' => 'gallery-' . ($idx + 1),
                    ],
                    [
                        'business_id' => $website->business_id,
                        'website_section_id' => $gallerySection->id,
                        'source_type' => WebsiteMedia::SOURCE_UPLOADED,
                        'business_file_id' => $file->id,
                        'alt_text' => $file->original_filename,
                        'description' => "Owner uploaded gallery photo (" . ($idx + 1) . ")",
                        'provider' => 'owner_upload',
                        'license' => 'Owner Uploaded Asset',
                        'is_illustrative_stock' => false,
                        'retrieval_status' => WebsiteMedia::STATUS_SUCCESS,
                        'error_message' => null,
                    ]
                );
            }
        }
    }

    /**
     * @return list<array{image_url: string, alt_text: string, attribution_text: string, source_page_url: string, is_logo: bool}>
     */
    private function collectOfficialWebsiteImages(Business $business): array
    {
        $source = $business->sources
            ->where('source_type', BusinessSource::TYPE_EXISTING_WEBSITE)
            ->where('retrieval_status', BusinessSource::STATUS_SUCCESS)
            ->first();

        $images = $source?->retrieval_metadata['extracted_images'] ?? [];
        if (! is_array($images)) {
            return [];
        }

        $photos = array_values(array_filter($images, fn ($img) => is_array($img) && ! empty($img['image_url']) && empty($img['is_logo'])));
        if ($photos !== []) {
            return $photos;
        }

        return array_values(array_filter($images, fn ($img) => is_array($img) && ! empty($img['image_url'])));
    }

    /**
     * @param Collection<int, BusinessFile> $pdfImages
     * @param list<array{image_url: string, alt_text: string, attribution_text: string, source_page_url: string}> $officialWebsiteImages
     * @param list<int> $usedFileIds
     * @param list<string> $usedUrls
     * @return list<array<string, mixed>>
     */
    private function buildBusinessPool(Collection $pdfImages, array $officialWebsiteImages, array $usedFileIds, array $usedUrls): array
    {
        $pool = [];

        foreach ($pdfImages as $file) {
            if (in_array($file->id, $usedFileIds, true)) {
                continue;
            }
            $pool[] = [
                'source_type' => WebsiteMedia::SOURCE_PDF_EXTRACTED,
                'file' => $file,
            ];
        }

        foreach ($officialWebsiteImages as $img) {
            $url = (string) ($img['image_url'] ?? '');
            if ($url === '' || in_array($url, $usedUrls, true)) {
                continue;
            }
            $pool[] = [
                'source_type' => WebsiteMedia::SOURCE_OFFICIAL_WEBSITE,
                'web' => $img,
            ];
        }

        return $pool;
    }

    /**
     * @param array<string, mixed> $asset
     * @param list<int> $usedFileIds
     * @param list<string> $usedUrls
     */
    private function persistPoolAsset(
        Website $website,
        WebsiteSection $section,
        string $targetType,
        string $targetKey,
        array $asset,
        array &$usedFileIds,
        array &$usedUrls
    ): void {
        if ($asset['source_type'] === WebsiteMedia::SOURCE_PDF_EXTRACTED) {
            /** @var BusinessFile $file */
            $file = $asset['file'];
            $usedFileIds[] = $file->id;

            WebsiteMedia::updateOrCreate(
                [
                    'website_id' => $website->id,
                    'target_type' => $targetType,
                    'target_key' => $targetKey,
                ],
                [
                    'business_id' => $website->business_id,
                    'website_section_id' => $section->id,
                    'source_type' => WebsiteMedia::SOURCE_PDF_EXTRACTED,
                    'business_file_id' => $file->id,
                    'alt_text' => $file->original_filename,
                    'description' => "Photograph extracted from uploaded document ({$file->original_filename})",
                    'provider' => 'pdf_document',
                    'license' => 'Owner Document Extract',
                    'is_illustrative_stock' => false,
                    'retrieval_status' => WebsiteMedia::STATUS_SUCCESS,
                    'error_message' => null,
                ]
            );

            return;
        }

        $web = $asset['web'];
        $url = (string) $web['image_url'];
        $usedUrls[] = $url;

        WebsiteMedia::updateOrCreate(
            [
                'website_id' => $website->id,
                'target_type' => $targetType,
                'target_key' => $targetKey,
            ],
            [
                'business_id' => $website->business_id,
                'website_section_id' => $section->id,
                'source_type' => WebsiteMedia::SOURCE_OFFICIAL_WEBSITE,
                'image_url' => $url,
                'thumbnail_url' => $url,
                'alt_text' => (string) ($web['alt_text'] ?? $website->business->name),
                'description' => "Public image extracted from official website for {$targetKey}",
                'provider' => 'official_website',
                'license' => 'Official Website Asset',
                'attribution_text' => (string) ($web['attribution_text'] ?? 'Official business website'),
                'source_page_url' => (string) ($web['source_page_url'] ?? $website->business->website_url),
                'is_illustrative_stock' => false,
                'retrieval_status' => WebsiteMedia::STATUS_SUCCESS,
                'error_message' => null,
            ]
        );
    }

    private function hasSuccessfulTarget(Website $website, string $targetType, string $targetKey): bool
    {
        return $website->media
            ->where('target_type', $targetType)
            ->where('target_key', $targetKey)
            ->whereIn('retrieval_status', [WebsiteMedia::STATUS_SUCCESS, WebsiteMedia::STATUS_REMOVED])
            ->isNotEmpty();
    }

    /**
     * Build category-tailored section search queries alongside explicit relevance & exclusion rules.
     *
     * @return array{
     *   hero: array{query: string, criteria: array<string, list<string>>},
     *   about: array{query: string, criteria: array<string, list<string>>},
     *   gallery: array{query: string, criteria: array<string, list<string>>},
     *   item_suffix: string
     * }
     */
    private function buildCategoryQueries(string $category, string $template, string $serviceHint): array
    {
        $cat = strtolower($category);

        if (str_contains($cat, 'cafe') || str_contains($cat, 'coffee') || str_contains($cat, 'bakery')) {
            return [
                'hero' => [
                    'query' => 'cafe coffee interior',
                    'criteria' => [
                        'must_match_any' => ['cafe', 'coffee', 'espresso', 'latte', 'cappuccino', 'coffeehouse'],
                        'preferred_terms' => ['interior', 'table', 'barista', 'cup'],
                        'avoid_terms' => ['17th century', 'salon', 'gym', 'software'],
                    ],
                ],
                'about' => [
                    'query' => 'barista espresso coffee machine',
                    'criteria' => [
                        'must_match_any' => ['barista', 'espresso', 'coffee', 'roasting', 'cafe'],
                        'preferred_terms' => ['brewing', 'latte', 'machine'],
                        'avoid_terms' => ['salon', 'gym'],
                    ],
                ],
                'gallery' => [
                    'query' => 'latte art coffee pastry',
                    'criteria' => [
                        'must_match_any' => ['latte', 'coffee', 'espresso', 'pastry', 'croissant', 'cake', 'cafe'],
                        'preferred_terms' => ['cup', 'table', 'breakfast'],
                        'avoid_terms' => ['17th century', 'street sign', 'salon'],
                    ],
                ],
                'item_suffix' => 'cafe food',
            ];
        }

        if (str_contains($cat, 'clothing') || str_contains($cat, 'fashion') || str_contains($cat, 'apparel') || str_contains($cat, 'boutique')) {
            return [
                'hero' => [
                    'query' => 'fashion boutique interior clothing',
                    'criteria' => ['must_match_any' => ['fashion', 'clothing', 'boutique', 'apparel', 'garment', 'dress']],
                ],
                'about' => [
                    'query' => 'tailor fabric fashion studio',
                    'criteria' => ['must_match_any' => ['tailor', 'fabric', 'textile', 'sewing', 'fashion']],
                ],
                'gallery' => [
                    'query' => 'clothing rack boutique fashion',
                    'criteria' => ['must_match_any' => ['clothing', 'apparel', 'boutique', 'fashion', 'rack']],
                ],
                'item_suffix' => 'apparel',
            ];
        }

        if (str_contains($cat, 'gym') || str_contains($cat, 'fitness') || str_contains($cat, 'yoga')) {
            return [
                'hero' => [
                    'query' => 'modern fitness gym interior',
                    'criteria' => ['must_match_any' => ['gym', 'fitness', 'workout', 'exercise', 'training']],
                ],
                'about' => [
                    'query' => 'fitness training weights studio',
                    'criteria' => ['must_match_any' => ['fitness', 'weights', 'dumbbell', 'gym', 'workout']],
                ],
                'gallery' => [
                    'query' => 'gym workout equipment studio',
                    'criteria' => ['must_match_any' => ['gym', 'equipment', 'fitness', 'training', 'treadmill']],
                ],
                'item_suffix' => 'fitness',
            ];
        }

        if (str_contains($cat, 'hotel') || str_contains($cat, 'resort') || str_contains($cat, 'hospitality')) {
            return [
                'hero' => [
                    'query' => 'hotel lobby lounge interior',
                    'criteria' => ['must_match_any' => ['hotel', 'lobby', 'resort', 'lounge', 'hospitality']],
                ],
                'about' => [
                    'query' => 'hotel room suite luxury',
                    'criteria' => ['must_match_any' => ['hotel', 'suite', 'bedroom', 'room', 'hospitality']],
                ],
                'gallery' => [
                    'query' => 'hotel interior dining pool',
                    'criteria' => ['must_match_any' => ['hotel', 'suite', 'resort', 'lobby', 'hospitality']],
                ],
                'item_suffix' => 'hotel',
            ];
        }

        return match ($template) {
            'restaurant' => [
                'hero' => [
                    'query' => 'restaurant dining table food',
                    'criteria' => [
                        'must_match_any' => ['restaurant', 'dining', 'cuisine', 'dish', 'food', 'bistro'],
                        'avoid_terms' => ['salon', 'software', 'gym'],
                    ],
                ],
                'about' => [
                    'query' => 'chef restaurant kitchen cooking',
                    'criteria' => ['must_match_any' => ['chef', 'kitchen', 'cooking', 'culinary', 'restaurant']],
                ],
                'gallery' => [
                    'query' => 'indian food curry biryani table',
                    'criteria' => ['must_match_any' => ['indian', 'curry', 'biryani', 'naan', 'food', 'dish', 'thali']],
                ],
                'item_suffix' => 'dish',
            ],
            'salon' => [
                'hero' => [
                    'query' => 'hair salon interior styling',
                    'criteria' => [
                        'must_match_any' => ['salon', 'hair', 'hairdressing', 'hairdresser', 'beauty', 'barber'],
                        'avoid_terms' => ['cafe', 'food', 'burger', 'software'],
                    ],
                ],
                'about' => [
                    'query' => 'hairdresser salon beauty care',
                    'criteria' => ['must_match_any' => ['salon', 'hair', 'hairdresser', 'beauty', 'stylist', 'spa']],
                ],
                'gallery' => [
                    'query' => 'hair styling beauty salon',
                    'criteria' => ['must_match_any' => ['salon', 'hair', 'styling', 'manicure', 'beauty', 'spa']],
                ],
                'item_suffix' => 'salon',
            ],
            'it_company' => [
                'hero' => [
                    'query' => 'software development workspace laptop',
                    'criteria' => [
                        'must_match_any' => ['software', 'computer', 'office', 'laptop', 'code', 'technology', 'developer'],
                        'avoid_terms' => ['restaurant', 'cafe', 'salon'],
                    ],
                ],
                'about' => [
                    'query' => 'technology team office meeting',
                    'criteria' => ['must_match_any' => ['office', 'team', 'software', 'developer', 'technology', 'meeting']],
                ],
                'gallery' => [
                    'query' => 'modern tech office workspace',
                    'criteria' => ['must_match_any' => ['office', 'workspace', 'computer', 'laptop', 'technology', 'software']],
                ],
                'item_suffix' => 'software',
            ],
            'coaching_centre' => [
                'hero' => [
                    'query' => 'classroom students lecture study',
                    'criteria' => ['must_match_any' => ['classroom', 'student', 'lecture', 'education', 'study', 'library']],
                ],
                'about' => [
                    'query' => 'teacher mentoring classroom education',
                    'criteria' => ['must_match_any' => ['teacher', 'classroom', 'student', 'education', 'tutor', 'lecture']],
                ],
                'gallery' => [
                    'query' => 'library books study students',
                    'criteria' => ['must_match_any' => ['library', 'book', 'study', 'student', 'classroom']],
                ],
                'item_suffix' => 'education',
            ],
            default => [
                'hero' => [
                    'query' => trim("{$category} interior workspace"),
                    'criteria' => ['must_match_any' => array_filter([$cat, 'office', 'business', 'studio', 'shop'])],
                ],
                'about' => [
                    'query' => trim("{$category} team service"),
                    'criteria' => ['must_match_any' => array_filter([$cat, 'team', 'service', 'work'])],
                ],
                'gallery' => [
                    'query' => trim("{$category} studio"),
                    'criteria' => ['must_match_any' => array_filter([$cat, 'studio', 'workspace', 'interior'])],
                ],
                'item_suffix' => $category,
            ],
        };
    }

    /**
     * Build purpose-specific search query and strict relevance rules for a single menu/service/course/product item.
     *
     * @return array{query: string, criteria: array<string, list<string>>}
     */
    private function buildItemQueryAndCriteria(
        string $title,
        string $sectionType,
        string $category,
        string $template,
        string $tag,
        string $description
    ): array {
        $lowerTitle = strtolower($title);
        $lowerCat = strtolower($category);

        // Dining & Hospitality service items
        if (str_contains($lowerTitle, 'dine-in') || str_contains($lowerTitle, 'dine in') || str_contains($lowerTitle, 'seating')) {
            return [
                'query' => 'restaurant cafe dining table interior',
                'criteria' => [
                    'must_match_any' => ['dining', 'table', 'restaurant', 'cafe', 'bistro', 'interior'],
                    'avoid_terms' => ['bird', 'nest', 'feeding'],
                ],
            ];
        }

        if (str_contains($lowerTitle, 'takeaway') || str_contains($lowerTitle, 'takeout') || str_contains($lowerTitle, 'take out')) {
            return [
                'query' => 'paper coffee cup cafe',
                'criteria' => [
                    'must_match_any' => ['takeaway', 'takeout', 'paper cup', 'coffee cup', 'disposable', 'packaging', 'carton'],
                    'avoid_terms' => ['road', 'holt', 'cromer'],
                ],
            ];
        }

        if (str_contains($lowerTitle, 'delivery') || str_contains($lowerTitle, 'home delivery')) {
            return [
                'query' => 'food delivery courier meal box',
                'criteria' => [
                    'must_match_any' => ['delivery', 'courier', 'takeout', 'meal box', 'food delivery', 'deliveroo', 'uber eats'],
                    'avoid_terms' => ['1915', 'advertisment', 'advertisement', 'poster'],
                ],
            ];
        }

        // Specific dish / drink categories
        if (str_contains($lowerTitle, 'burger')) {
            return [
                'query' => 'cheeseburger hamburger fries plate',
                'criteria' => [
                    'must_match_any' => ['burger', 'cheeseburger', 'hamburger', 'patty'],
                    'avoid_terms' => ['market hall', 'carousel'],
                ],
            ];
        }

        if (str_contains($lowerTitle, 'panini') || str_contains($lowerTitle, 'sandwich')) {
            return [
                'query' => 'panini grilled sandwich',
                'criteria' => [
                    'must_match_any' => ['panini', 'sandwich', 'toast', 'ciabatta', 'focaccia'],
                    'avoid_terms' => ['zwieballen', 'onion'],
                ],
            ];
        }

        if (str_contains($lowerTitle, 'indian')) {
            return [
                'query' => 'indian food curry thali dish',
                'criteria' => [
                    'must_match_any' => ['indian', 'curry', 'thali', 'biryani', 'masala', 'naan', 'tandoori', 'paneer'],
                ],
            ];
        }

        // Generic keyword-grounded query for Menu vs Services vs Courses
        $tokens = array_values(array_filter(
            preg_split('/[^a-zA-Z0-9]+/', $lowerTitle) ?: [],
            fn ($w) => strlen($w) >= 3 && ! in_array($w, ['the', 'and', 'for', 'with', 'our'], true)
        ));

        if ($template === 'salon' || str_contains($lowerCat, 'salon')) {
            return [
                'query' => trim($title . ' salon'),
                'criteria' => ['must_match_any' => array_values(array_unique(array_merge($tokens, ['salon', 'hair', 'beauty', 'spa'])))],
            ];
        }

        if ($template === 'it_company' || str_contains($lowerCat, 'tech') || str_contains($lowerCat, 'software')) {
            return [
                'query' => trim($title . ' software technology'),
                'criteria' => ['must_match_any' => array_values(array_unique(array_merge($tokens, ['software', 'technology', 'computer', 'cloud', 'code'])))],
            ];
        }

        $suffix = match ($sectionType) {
            'menu' => 'food',
            'courses' => 'education',
            default => $lowerCat !== '' ? $lowerCat : 'service',
        };

        return [
            'query' => trim($title . ' ' . $suffix),
            'criteria' => [
                'must_match_any' => $tokens !== [] ? array_values(array_unique(array_merge($tokens, [$lowerCat]))) : [$lowerCat ?: 'service'],
            ],
        ];
    }

    /**
     * @param list<string> $usedUrls
     * @param array<string, list<string>> $relevanceCriteria
     */
    private function assignStockForTarget(
        Website $website,
        WebsiteSection $section,
        string $targetType,
        string $targetKey,
        string $query,
        array &$usedUrls,
        string $description = '',
        array $relevanceCriteria = []
    ): void {
        $res = $this->stockImageService->searchImages($query, 6, $relevanceCriteria);
        $chosen = null;

        if ($res['success'] && $res['images'] !== []) {
            foreach ($res['images'] as $candidate) {
                if (! in_array($candidate['image_url'], $usedUrls, true)) {
                    $chosen = $candidate;
                    break;
                }
            }
        }

        if ($chosen === null) {
            WebsiteMedia::updateOrCreate(
                [
                    'website_id' => $website->id,
                    'target_type' => $targetType,
                    'target_key' => $targetKey,
                ],
                [
                    'business_id' => $website->business_id,
                    'website_section_id' => $section->id,
                    'source_type' => WebsiteMedia::SOURCE_STOCK,
                    'description' => $description ?: 'Fallback placeholder recorded',
                    'query_used' => $query,
                    'is_illustrative_stock' => true,
                    'retrieval_status' => WebsiteMedia::STATUS_FAILED,
                    'error_message' => $res['error'] ?? 'No unique relevant stock image available.',
                ]
            );

            return;
        }

        $usedUrls[] = $chosen['image_url'];

        WebsiteMedia::updateOrCreate(
            [
                'website_id' => $website->id,
                'target_type' => $targetType,
                'target_key' => $targetKey,
            ],
            [
                'business_id' => $website->business_id,
                'website_section_id' => $section->id,
                'source_type' => WebsiteMedia::SOURCE_STOCK,
                'image_url' => $chosen['image_url'],
                'thumbnail_url' => $chosen['thumbnail_url'],
                'alt_text' => $chosen['alt_text'],
                'description' => $description ?: $chosen['alt_text'],
                'query_used' => $query,
                'provider' => $chosen['provider'],
                'license' => $chosen['license'],
                'attribution_text' => $chosen['attribution_text'],
                'source_page_url' => $chosen['source_page_url'],
                'is_illustrative_stock' => true,
                'retrieval_status' => WebsiteMedia::STATUS_SUCCESS,
                'error_message' => null,
            ]
        );
    }

    private function extractServiceHint(Business $business, Website $website): string
    {
        $menuOrServices = $website->sections->first(fn (WebsiteSection $s) => in_array($s->section_type, ['menu', 'services', 'courses'], true));
        $firstItem = $menuOrServices?->content_json['items'][0]['title'] ?? null;

        if (is_string($firstItem) && trim($firstItem) !== '') {
            return trim($firstItem);
        }

        return match ($website->category_template) {
            'restaurant' => 'cuisine dining',
            'salon' => 'hair styling care',
            'it_company' => 'software technology office',
            'coaching_centre' => 'education classroom',
            default => 'service',
        };
    }

    private function hasCuratedLocalMenuImage(string $slug): bool
    {
        foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
            if (is_file(public_path("images/menu/{$slug}.{$ext}"))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Collect all reusable image assets already uploaded or extracted for this business.
     *
     * @return array{
     *   files: Collection<int, BusinessFile>,
     *   official_urls: list<array{image_url: string, alt_text: string, attribution_text: string, source_page_url: string}>
     * }
     */
    public function collectExistingBusinessImages(Business $business): array
    {
        $business->loadMissing(['files', 'sources']);

        $files = $business->files
            ->filter(fn (BusinessFile $f) => $f->isImage() && $f->extraction_status !== BusinessFile::EXTRACTION_FAILED)
            ->sortByDesc('id')
            ->values();

        $officialUrls = [];
        $seen = [];
        foreach ($business->sources->where('source_type', BusinessSource::TYPE_EXISTING_WEBSITE) as $source) {
            foreach ((array) ($source->retrieval_metadata['extracted_images'] ?? []) as $img) {
                $url = (string) ($img['image_url'] ?? '');
                if ($url === '' || isset($seen[$url])) {
                    continue;
                }
                $seen[$url] = true;
                $officialUrls[] = [
                    'image_url' => $url,
                    'alt_text' => (string) ($img['alt_text'] ?? $business->name),
                    'attribution_text' => (string) ($img['attribution_text'] ?? 'Official business website'),
                    'source_page_url' => (string) ($img['source_page_url'] ?? ($business->website_url ?: $url)),
                ];
            }
        }

        return [
            'files' => $files,
            'official_urls' => $officialUrls,
        ];
    }

    /**
     * Build section-specific query & relevance criteria for interactive owner search in Website Builder.
     *
     * @return array{query: string, criteria: array<string, list<string>>}
     */
    public function suggestSectionSearchPlan(Business $business, WebsiteSection $section, ?string $targetKey = null): array
    {
        $website = $section->website;
        $category = trim((string) ($business->category ?: 'business'));
        $template = (string) ($website?->category_template ?: 'general');
        $serviceHint = $website ? $this->extractServiceHint($business, $website) : '';

        if ($targetKey !== null && $targetKey !== '' && $section->section_type !== 'gallery' && $targetKey !== $section->section_key) {
            foreach ($section->content_json['items'] ?? [] as $item) {
                $title = trim((string) ($item['title'] ?? ''));
                if (Str::slug($title) === $targetKey) {
                    return $this->buildItemQueryAndCriteria(
                        $title,
                        $section->section_type,
                        $category,
                        $template,
                        (string) ($item['tag'] ?? ''),
                        (string) ($item['description'] ?? '')
                    );
                }
            }
        }

        $categoryQueries = $this->buildCategoryQueries($category, $template, $serviceHint);

        if (in_array($section->section_type, ['hero', 'about', 'gallery'], true)) {
            return $categoryQueries[$section->section_type];
        }

        if ($section->section_type === 'menu') {
            return $categoryQueries['gallery'];
        }

        if (in_array($section->section_type, ['services', 'courses', 'portfolio'], true)) {
            $firstTitle = trim((string) ($section->content_json['items'][0]['title'] ?? $section->heading));
            return $this->buildItemQueryAndCriteria($firstTitle, $section->section_type, $category, $template, '', '');
        }

        return $categoryQueries['about'];
    }

    /**
     * Search relevant licensed stock photos tailored to a specific section/item context.
     *
     * @return array{success: bool, query: string, provider: string|null, images: list<array<string, string>>, error: string|null}
     */
    public function searchRelevantStockForSection(
        Business $business,
        WebsiteSection $section,
        string $customQuery = '',
        ?string $targetKey = null,
        int $limit = 8
    ): array {
        $plan = $this->suggestSectionSearchPlan($business, $section, $targetKey);
        $cleanCustom = trim((string) preg_replace('/\s+/', ' ', $customQuery));
        $effectiveQuery = $cleanCustom !== '' ? $cleanCustom : $plan['query'];
        $criteria = $plan['criteria'];

        // If user entered a custom query, ensure custom words are also allowed in must_match_any alongside category defaults.
        if ($cleanCustom !== '') {
            $customTokens = array_values(array_filter(
                preg_split('/[^a-zA-Z0-9]+/', mb_strtolower($cleanCustom)) ?: [],
                fn ($t) => strlen($t) >= 3
            ));
            $criteria['must_match_any'] = $customTokens;
        }

        $res = $this->stockImageService->searchImages($effectiveQuery, $limit, $criteria);

        return [
            'success' => (bool) ($res['success'] ?? false),
            'query' => $effectiveQuery,
            'provider' => $res['provider'] ?? null,
            'images' => $res['images'] ?? [],
            'error' => $res['error'] ?? null,
        ];
    }

    /**
     * Assign a business-owned BusinessFile (Owner Upload or PDF Extracted) to a website section or slot.
     */
    public function assignUploadedFileToSection(
        Website $website,
        WebsiteSection $section,
        BusinessFile $file,
        string $targetType,
        string $targetKey,
        string $description = ''
    ): WebsiteMedia {
        if (! $file->approved_for_website) {
            $file->update(['approved_for_website' => true]);
        }

        $resolvedKey = $targetType === WebsiteMedia::TARGET_GALLERY && ($targetKey === 'new' || $targetKey === '')
            ? $this->nextGalleryTargetKey($website)
            : $targetKey;

        if ($targetType === WebsiteMedia::TARGET_GALLERY) {
            WebsiteMedia::where('website_id', $website->id)
                ->where('target_type', WebsiteMedia::TARGET_GALLERY)
                ->where('retrieval_status', WebsiteMedia::STATUS_REMOVED)
                ->delete();
        }

        $isPdf = $file->file_category === 'pdf_extracted_image';

        $media = WebsiteMedia::updateOrCreate(
            [
                'website_id' => $website->id,
                'target_type' => $targetType,
                'target_key' => $resolvedKey,
            ],
            [
                'business_id' => $website->business_id,
                'website_section_id' => $section->id,
                'source_type' => $isPdf ? WebsiteMedia::SOURCE_PDF_EXTRACTED : WebsiteMedia::SOURCE_UPLOADED,
                'business_file_id' => $file->id,
                'image_url' => null,
                'thumbnail_url' => null,
                'alt_text' => $file->original_filename,
                'description' => $description !== '' ? $description : "Selected by owner for {$section->heading}",
                'query_used' => null,
                'provider' => $isPdf ? 'pdf_document' : 'owner_upload',
                'license' => $isPdf ? 'Owner Document Extract' : 'Owner Uploaded Asset',
                'attribution_text' => null,
                'source_page_url' => null,
                'is_illustrative_stock' => false,
                'retrieval_status' => WebsiteMedia::STATUS_SUCCESS,
                'error_message' => null,
            ]
        );

        $this->syncSectionContentImageIds($website, $section);

        return $media;
    }

    /**
     * Assign a licensed stock photograph or official website image to a specific website section or item slot.
     *
     * @param array<string, string|null> $payload
     */
    public function assignExternalImageToSection(
        Website $website,
        WebsiteSection $section,
        array $payload,
        string $targetType,
        string $targetKey
    ): WebsiteMedia {
        $resolvedKey = $targetType === WebsiteMedia::TARGET_GALLERY && ($targetKey === 'new' || $targetKey === '')
            ? $this->nextGalleryTargetKey($website)
            : $targetKey;

        if ($targetType === WebsiteMedia::TARGET_GALLERY) {
            WebsiteMedia::where('website_id', $website->id)
                ->where('target_type', WebsiteMedia::TARGET_GALLERY)
                ->where('retrieval_status', WebsiteMedia::STATUS_REMOVED)
                ->delete();
        }

        $sourceType = ($payload['source_type'] ?? WebsiteMedia::SOURCE_STOCK) === WebsiteMedia::SOURCE_OFFICIAL_WEBSITE
            ? WebsiteMedia::SOURCE_OFFICIAL_WEBSITE
            : WebsiteMedia::SOURCE_STOCK;

        $imageUrl = (string) ($payload['image_url'] ?? '');

        $media = WebsiteMedia::updateOrCreate(
            [
                'website_id' => $website->id,
                'target_type' => $targetType,
                'target_key' => $resolvedKey,
            ],
            [
                'business_id' => $website->business_id,
                'website_section_id' => $section->id,
                'source_type' => $sourceType,
                'business_file_id' => null,
                'image_url' => $imageUrl,
                'thumbnail_url' => (string) ($payload['thumbnail_url'] ?: $imageUrl),
                'alt_text' => mb_substr((string) ($payload['alt_text'] ?? $section->heading), 0, 250),
                'description' => "Selected by owner for {$section->heading} ({$resolvedKey})",
                'query_used' => $payload['query_used'] ?? null,
                'provider' => (string) ($payload['provider'] ?? ($sourceType === WebsiteMedia::SOURCE_OFFICIAL_WEBSITE ? 'official_website' : 'wikimedia_commons')),
                'license' => $payload['license'] ?? ($sourceType === WebsiteMedia::SOURCE_OFFICIAL_WEBSITE ? 'Official Website Asset' : 'Licensed Stock'),
                'attribution_text' => $payload['attribution_text'] ?? null,
                'source_page_url' => $payload['source_page_url'] ?? null,
                'is_illustrative_stock' => $sourceType === WebsiteMedia::SOURCE_STOCK,
                'retrieval_status' => WebsiteMedia::STATUS_SUCCESS,
                'error_message' => null,
            ]
        );

        $this->syncSectionContentImageIds($website, $section);

        return $media;
    }

    /**
     * Remove an image assignment from a specific section/slot without deleting shared BusinessFile assets.
     */
    public function removeImageFromSection(
        Website $website,
        WebsiteSection $section,
        string $targetType,
        string $targetKey
    ): void {
        if ($targetType === WebsiteMedia::TARGET_GALLERY) {
            WebsiteMedia::where('website_id', $website->id)
                ->where('target_type', WebsiteMedia::TARGET_GALLERY)
                ->where('target_key', $targetKey)
                ->delete();

            $remainingActive = WebsiteMedia::where('website_id', $website->id)
                ->where('target_type', WebsiteMedia::TARGET_GALLERY)
                ->where('retrieval_status', WebsiteMedia::STATUS_SUCCESS)
                ->count();

            if ($remainingActive === 0) {
                WebsiteMedia::updateOrCreate(
                    [
                        'website_id' => $website->id,
                        'target_type' => WebsiteMedia::TARGET_GALLERY,
                        'target_key' => 'gallery-removed',
                    ],
                    [
                        'business_id' => $website->business_id,
                        'website_section_id' => $section->id,
                        'source_type' => WebsiteMedia::SOURCE_UPLOADED,
                        'business_file_id' => null,
                        'image_url' => null,
                        'thumbnail_url' => null,
                        'description' => 'Gallery images cleared by owner',
                        'is_illustrative_stock' => false,
                        'retrieval_status' => WebsiteMedia::STATUS_REMOVED,
                        'error_message' => null,
                    ]
                );
            }
        } else {
            WebsiteMedia::updateOrCreate(
                [
                    'website_id' => $website->id,
                    'target_type' => $targetType,
                    'target_key' => $targetKey,
                ],
                [
                    'business_id' => $website->business_id,
                    'website_section_id' => $section->id,
                    'source_type' => WebsiteMedia::SOURCE_UPLOADED,
                    'business_file_id' => null,
                    'image_url' => null,
                    'thumbnail_url' => null,
                    'alt_text' => null,
                    'description' => "Image removed by owner for {$section->heading} ({$targetKey})",
                    'provider' => null,
                    'license' => null,
                    'attribution_text' => null,
                    'source_page_url' => null,
                    'is_illustrative_stock' => false,
                    'retrieval_status' => WebsiteMedia::STATUS_REMOVED,
                    'error_message' => null,
                ]
            );
        }

        $this->syncSectionContentImageIds($website, $section);
    }

    public function nextGalleryTargetKey(Website $website): string
    {
        $existingKeys = WebsiteMedia::where('website_id', $website->id)
            ->where('target_type', WebsiteMedia::TARGET_GALLERY)
            ->where('retrieval_status', WebsiteMedia::STATUS_SUCCESS)
            ->pluck('target_key')
            ->all();

        $index = 1;
        while (in_array('gallery-' . $index, $existingKeys, true)) {
            $index++;
        }

        return 'gallery-' . $index;
    }

    /**
     * Sync only this section's content_json['image_ids'] from active business_file_ids without altering other content/sections.
     */
    private function syncSectionContentImageIds(Website $website, WebsiteSection $section): void
    {
        $query = WebsiteMedia::where('website_id', $website->id)
            ->where('retrieval_status', WebsiteMedia::STATUS_SUCCESS);

        if ($section->section_type === 'gallery') {
            $fileIds = $query
                ->where('target_type', WebsiteMedia::TARGET_GALLERY)
                ->whereNotNull('business_file_id')
                ->orderBy('id')
                ->pluck('business_file_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();
        } else {
            $fileIds = $query
                ->where('target_type', WebsiteMedia::TARGET_SECTION)
                ->where('target_key', $section->section_key)
                ->whereNotNull('business_file_id')
                ->pluck('business_file_id')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all();
        }

        $content = is_array($section->content_json) ? $section->content_json : [];
        $content['image_ids'] = $fileIds;
        $section->update(['content_json' => $content]);
    }
}
