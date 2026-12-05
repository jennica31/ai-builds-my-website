<?php

namespace App\Http\Controllers;

use App\Models\BusinessFile;
use App\Models\Website;
use App\Models\WebsiteMedia;
use App\Models\WebsiteSection;
use App\Services\ImageAnalysisService;
use App\Services\ImageProcessingService;
use App\Services\UrlSafetyService;
use App\Services\WebsiteMediaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SectionImageController extends Controller
{
    public function __construct(
        private readonly WebsiteMediaService $mediaService,
        private readonly ImageAnalysisService $imageAnalysisService,
        private readonly ImageProcessingService $imageProcessingService,
        private readonly UrlSafetyService $urlSafetyService,
    ) {
    }

    public function show(Request $request, Website $website, WebsiteSection $section): View
    {
        $this->authorize('update', $website);
        abort_unless($section->website_id === $website->id, 404);

        $website->load(['business.files', 'business.sources', 'sections', 'media']);

        $activeTargetType = (string) $request->query('target_type', '');
        $activeTargetKey = (string) $request->query('target_key', '');

        if (! in_array($activeTargetType, [WebsiteMedia::TARGET_SECTION, WebsiteMedia::TARGET_GALLERY, WebsiteMedia::TARGET_ITEM], true)) {
            if ($section->section_type === 'gallery') {
                $activeTargetType = WebsiteMedia::TARGET_GALLERY;
                $activeTargetKey = 'new';
            } else {
                $activeTargetType = WebsiteMedia::TARGET_SECTION;
                $activeTargetKey = $section->section_key;
            }
        }

        $sectionMediaRows = $website->media
            ->filter(function (WebsiteMedia $m) use ($section) {
                if ($section->section_type === 'gallery') {
                    return $m->target_type === WebsiteMedia::TARGET_GALLERY;
                }
                return ($m->target_type === WebsiteMedia::TARGET_SECTION && $m->target_key === $section->section_key)
                    || $m->website_section_id === $section->id;
            })
            ->values();

        $renderMap = $this->mediaService->resolveRenderMedia($website);
        $sectionItems = $this->buildItemSlots($website, $section, $renderMap);

        $currentSectionMedia = $renderMap['sections'][$section->section_key] ?? null;
        $isSectionRemoved = ! empty($renderMap['removed_sections'][$section->section_key]);

        $gallerySlots = $section->section_type === 'gallery'
            ? $renderMap['gallery']
            : [];

        $existingLibrary = $this->mediaService->collectExistingBusinessImages($website->business);
        $searchPlan = $this->mediaService->suggestSectionSearchPlan(
            $website->business,
            $section,
            $activeTargetType === WebsiteMedia::TARGET_ITEM ? $activeTargetKey : null
        );

        $editMediaId = (int) $request->query('edit_media', 0);
        $editingMedia = $editMediaId > 0
            ? $website->media->where('id', $editMediaId)->where('retrieval_status', WebsiteMedia::STATUS_SUCCESS)->first()
            : null;
        $defaultAspectRatio = $this->imageProcessingService->defaultAspectRatioForSection($section->section_type);

        return view('websites.section-images', [
            'website' => $website,
            'section' => $section,
            'activeTargetType' => $activeTargetType,
            'activeTargetKey' => $activeTargetKey,
            'currentSectionMedia' => $currentSectionMedia,
            'isSectionRemoved' => $isSectionRemoved,
            'gallerySlots' => $gallerySlots,
            'sectionItems' => $sectionItems,
            'existingFiles' => $existingLibrary['files'],
            'existingOfficialUrls' => $existingLibrary['official_urls'],
            'defaultSearchQuery' => $searchPlan['query'],
            'sectionMediaRows' => $sectionMediaRows,
            'editingMedia' => $editingMedia,
            'defaultAspectRatio' => $defaultAspectRatio,
        ]);
    }

    public function upload(Request $request, Website $website, WebsiteSection $section): RedirectResponse
    {
        $this->authorize('update', $website);
        abort_unless($section->website_id === $website->id, 404);

        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'target_type' => ['required', 'in:section,gallery,menu_item'],
            'target_key' => ['required', 'string', 'max:120'],
            'alt_text' => ['nullable', 'string', 'max:250'],
        ]);

        [$targetType, $targetKey] = $this->resolveAndAuthorizeTarget($section, $validated['target_type'], $validated['target_key']);

        try {
            $file = $this->imageAnalysisService->handleDirectBuilderUpload(
                $website->business,
                $request->file('file'),
                $section->section_type === 'menu' ? 'product_image' : 'image'
            );
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }

        $description = trim((string) ($validated['alt_text'] ?? ''));
        $media = $this->mediaService->assignUploadedFileToSection(
            $website,
            $section,
            $file,
            $targetType,
            $targetKey,
            $description !== '' ? $description : "Owner uploaded image for {$section->heading}"
        );

        return redirect()
            ->route('websites.sections.images', [
                'website' => $website,
                'section' => $section,
                'target_type' => $media->target_type,
                'target_key' => $media->target_key,
                'edit_media' => $media->id,
            ])
            ->with('status', "Uploaded \"{$file->original_filename}\". You can now crop, zoom, adjust focal point, rotate, or click Apply / Save.");
    }

    public function selectExisting(Request $request, Website $website, WebsiteSection $section): RedirectResponse
    {
        $this->authorize('update', $website);
        abort_unless($section->website_id === $website->id, 404);

        $validated = $request->validate([
            'target_type' => ['required', 'in:section,gallery,menu_item'],
            'target_key' => ['required', 'string', 'max:120'],
            'business_file_id' => ['nullable', 'integer'],
            'official_image_url' => ['nullable', 'url', 'max:1000'],
        ]);

        [$targetType, $targetKey] = $this->resolveAndAuthorizeTarget($section, $validated['target_type'], $validated['target_key']);

        if (! empty($validated['business_file_id'])) {
            $file = BusinessFile::where('business_id', $website->business_id)
                ->where('id', (int) $validated['business_file_id'])
                ->first();

            if (! $file || ! $file->isImage()) {
                return back()->withErrors(['business_file_id' => 'Selected image does not belong to this business or is not an image.']);
            }

            $this->mediaService->assignUploadedFileToSection($website, $section, $file, $targetType, $targetKey);

            return redirect()
                ->route('websites.sections.images', [
                    'website' => $website,
                    'section' => $section,
                    'target_type' => $targetType,
                    'target_key' => $targetType === WebsiteMedia::TARGET_GALLERY ? 'new' : $targetKey,
                ])
                ->with('status', "Selected \"{$file->original_filename}\" for {$section->heading}.");
        }

        $officialUrl = (string) ($validated['official_image_url'] ?? '');
        if ($officialUrl !== '') {
            $library = $this->mediaService->collectExistingBusinessImages($website->business);
            $matched = collect($library['official_urls'])->firstWhere('image_url', $officialUrl);
            if (! $matched) {
                return back()->withErrors(['official_image_url' => 'Selected website image is not listed in this business\'s verified library.']);
            }

            $this->mediaService->assignExternalImageToSection($website, $section, [
                'source_type' => WebsiteMedia::SOURCE_OFFICIAL_WEBSITE,
                'image_url' => $matched['image_url'],
                'thumbnail_url' => $matched['image_url'],
                'alt_text' => $matched['alt_text'],
                'provider' => 'official_website',
                'license' => 'Official Website Asset',
                'attribution_text' => $matched['attribution_text'],
                'source_page_url' => $matched['source_page_url'],
            ], $targetType, $targetKey);

            return redirect()
                ->route('websites.sections.images', [
                    'website' => $website,
                    'section' => $section,
                    'target_type' => $targetType,
                    'target_key' => $targetType === WebsiteMedia::TARGET_GALLERY ? 'new' : $targetKey,
                ])
                ->with('status', "Assigned official website image to {$section->heading}.");
        }

        return back()->withErrors(['business_file_id' => 'Please choose an existing image before saving.']);
    }

    public function searchStock(Request $request, Website $website, WebsiteSection $section): JsonResponse
    {
        $this->authorize('update', $website);
        abort_unless($section->website_id === $website->id, 404);

        $query = trim((string) $request->query('query', ''));
        $targetKey = trim((string) $request->query('target_key', ''));

        $result = $this->mediaService->searchRelevantStockForSection(
            $website->business,
            $section,
            $query,
            $targetKey !== '' ? $targetKey : null,
            8
        );

        return response()->json([
            'success' => $result['success'],
            'query' => $result['query'],
            'provider' => $result['provider'],
            'images' => $result['images'],
            'error' => $result['error'],
        ]);
    }

    public function selectStock(Request $request, Website $website, WebsiteSection $section): RedirectResponse
    {
        $this->authorize('update', $website);
        abort_unless($section->website_id === $website->id, 404);

        $validated = $request->validate([
            'target_type' => ['required', 'in:section,gallery,menu_item'],
            'target_key' => ['required', 'string', 'max:120'],
            'image_url' => ['required', 'url', 'max:1000'],
            'thumbnail_url' => ['nullable', 'url', 'max:1000'],
            'alt_text' => ['nullable', 'string', 'max:250'],
            'provider' => ['nullable', 'string', 'max:60'],
            'license' => ['nullable', 'string', 'max:150'],
            'attribution_text' => ['nullable', 'string', 'max:500'],
            'source_page_url' => ['nullable', 'url', 'max:1000'],
            'query_used' => ['nullable', 'string', 'max:255'],
        ]);

        $safety = $this->urlSafetyService->validatePublicUrl(
            $validated['image_url'],
            resolveDns: ! app()->runningUnitTests()
        );
        if (! ($safety['safe'] ?? false)) {
            return back()->withErrors(['image_url' => $safety['reason'] ?? 'Invalid or restricted image URL.']);
        }

        [$targetType, $targetKey] = $this->resolveAndAuthorizeTarget($section, $validated['target_type'], $validated['target_key']);

        $this->mediaService->assignExternalImageToSection($website, $section, [
            'source_type' => WebsiteMedia::SOURCE_STOCK,
            'image_url' => $validated['image_url'],
            'thumbnail_url' => $validated['thumbnail_url'] ?? $validated['image_url'],
            'alt_text' => $validated['alt_text'] ?? $section->heading,
            'provider' => $validated['provider'] ?? 'wikimedia_commons',
            'license' => $validated['license'] ?? 'Licensed Stock',
            'attribution_text' => $validated['attribution_text'] ?? null,
            'source_page_url' => $validated['source_page_url'] ?? null,
            'query_used' => $validated['query_used'] ?? null,
        ], $targetType, $targetKey);

        return redirect()
            ->route('websites.sections.images', [
                'website' => $website,
                'section' => $section,
                'target_type' => $targetType,
                'target_key' => $targetType === WebsiteMedia::TARGET_GALLERY ? 'new' : $targetKey,
            ])
            ->with('status', "Updated {$section->heading} with the selected licensed stock image.");
    }

    public function remove(Request $request, Website $website, WebsiteSection $section): RedirectResponse
    {
        $this->authorize('update', $website);
        abort_unless($section->website_id === $website->id, 404);

        $validated = $request->validate([
            'target_type' => ['required', 'in:section,gallery,menu_item'],
            'target_key' => ['required', 'string', 'max:120'],
        ]);

        [$targetType, $targetKey] = $this->resolveAndAuthorizeTarget($section, $validated['target_type'], $validated['target_key']);

        $this->mediaService->removeImageFromSection($website, $section, $targetType, $targetKey);

        return redirect()
            ->route('websites.sections.images', [
                'website' => $website,
                'section' => $section,
                'target_type' => $targetType,
                'target_key' => $targetType === WebsiteMedia::TARGET_GALLERY ? 'new' : $targetKey,
            ])
            ->with('status', "Removed the image from {$section->heading}. Original business files remain preserved.");
    }

    public function adjust(Request $request, Website $website, WebsiteSection $section, WebsiteMedia $media): RedirectResponse
    {
        $this->authorize('update', $website);
        abort_unless($section->website_id === $website->id && $media->website_id === $website->id, 404);

        $validated = $request->validate([
            'aspect_ratio' => ['required', 'in:16:9,4:3,1:1,3:2,custom'],
            'zoom' => ['required', 'numeric', 'min:1', 'max:3'],
            'offset_x' => ['required', 'numeric', 'min:-1', 'max:1'],
            'offset_y' => ['required', 'numeric', 'min:-1', 'max:1'],
            'focal_x' => ['required', 'numeric', 'min:0', 'max:100'],
            'focal_y' => ['required', 'numeric', 'min:0', 'max:100'],
            'rotation' => ['required', 'integer', 'in:0,90,180,270'],
            'target_width' => ['nullable', 'integer', 'min:200', 'max:2400'],
            'target_height' => ['nullable', 'integer', 'min:200', 'max:2400'],
        ]);

        $media->loadMissing(['businessFile', 'section']);
        $this->imageProcessingService->applyEditsToMedia($media, $validated);

        return redirect()
            ->route('websites.sections.images', [
                'website' => $website,
                'section' => $section,
                'target_type' => $media->target_type,
                'target_key' => $media->target_key,
            ])
            ->with('status', 'Image crop, zoom, focal point, and sizing saved for this section. Preview & published site updated.');
    }

    public function resetAdjustments(Website $website, WebsiteSection $section, WebsiteMedia $media): RedirectResponse
    {
        $this->authorize('update', $website);
        abort_unless($section->website_id === $website->id && $media->website_id === $website->id, 404);

        $this->imageProcessingService->resetEditsForMedia($media);

        return redirect()
            ->route('websites.sections.images', [
                'website' => $website,
                'section' => $section,
                'target_type' => $media->target_type,
                'target_key' => $media->target_key,
                'edit_media' => $media->id,
            ])
            ->with('status', 'Image adjustments reset to the original untouched upload.');
    }

    /**
     * Validate that the requested target_type / target_key maps strictly to this section.
     *
     * @return array{0: string, 1: string}
     */
    private function resolveAndAuthorizeTarget(WebsiteSection $section, string $targetType, string $targetKey): array
    {
        if ($targetType === WebsiteMedia::TARGET_GALLERY) {
            abort_unless($section->section_type === 'gallery', 403);
            if ($targetKey !== 'new') {
                abort_unless((bool) preg_match('/^gallery-\d+$/', $targetKey), 422);
            }

            return [WebsiteMedia::TARGET_GALLERY, $targetKey];
        }

        if ($targetType === WebsiteMedia::TARGET_ITEM) {
            $validSlugs = collect($section->content_json['items'] ?? [])
                ->map(fn ($item) => Str::slug((string) ($item['title'] ?? '')))
                ->filter()
                ->all();
            abort_unless(in_array($targetKey, $validSlugs, true), 422);

            return [WebsiteMedia::TARGET_ITEM, $targetKey];
        }

        return [WebsiteMedia::TARGET_SECTION, $section->section_key];
    }

    /**
     * @param array<string, mixed> $renderMap
     * @return list<array<string, mixed>>
     */
    private function buildItemSlots(Website $website, WebsiteSection $section, array $renderMap): array
    {
        $slots = [];
        foreach ($section->content_json['items'] ?? [] as $item) {
            $title = trim((string) ($item['title'] ?? ''));
            $slug = Str::slug($title);
            if ($slug === '') {
                continue;
            }

            $media = $renderMap['items'][$slug] ?? null;
            $isRemoved = ! empty($renderMap['removed_items'][$slug]);

            $curatedRelative = null;
            if (! $media && ! $isRemoved && $section->section_type === 'menu') {
                foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
                    $rel = "images/menu/{$slug}.{$ext}";
                    if (is_file(public_path($rel))) {
                        $curatedRelative = $rel;
                        break;
                    }
                }
            }

            $previewUrl = null;
            $sourceLabel = 'Placeholder';
            if ($media && ! $isRemoved) {
                $previewUrl = $media->business_file_id
                    ? route('businesses.files.preview', [$website->business, $media->business_file_id])
                    : $media->image_url;
                $sourceLabel = match ($media->source_type) {
                    WebsiteMedia::SOURCE_UPLOADED => 'Owner Upload',
                    WebsiteMedia::SOURCE_PDF_EXTRACTED => 'PDF Document',
                    WebsiteMedia::SOURCE_OFFICIAL_WEBSITE => 'Official Website',
                    default => 'Licensed Stock',
                };
            } elseif ($curatedRelative !== null) {
                $previewUrl = asset($curatedRelative);
                $sourceLabel = 'Curated Dish Asset';
            }

            $slots[] = [
                'title' => $title,
                'slug' => $slug,
                'tag' => (string) ($item['tag'] ?? ''),
                'media' => $media,
                'is_removed' => $isRemoved,
                'preview_url' => $previewUrl,
                'source_label' => $sourceLabel,
            ];
        }

        return $slots;
    }
}
