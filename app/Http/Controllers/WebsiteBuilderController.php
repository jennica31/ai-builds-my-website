<?php

namespace App\Http\Controllers;

use App\Models\Website;
use App\Models\WebsiteSection;
use App\Services\FactVerificationService;
use App\Services\ThemeGenerationService;
use App\Services\WebsiteGenerationService;
use App\Services\WebsiteMediaService;
use App\Services\WebsitePublishingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class WebsiteBuilderController extends Controller
{
    public function __construct(
        private readonly WebsiteGenerationService $generationService,
        private readonly WebsitePublishingService $publishingService,
        private readonly FactVerificationService $verificationService,
        private readonly WebsiteMediaService $mediaService,
        private readonly ThemeGenerationService $themeGenerationService,
    ) {
    }

    public function index(Request $request): View
    {
        $websites = $request->user()
            ->websites()
            ->with(['business'])
            ->withCount('sections')
            ->latest('updated_at')
            ->paginate(12);

        return view('websites.index', compact('websites'));
    }

    public function edit(Website $website): View
    {
        $this->authorize('update', $website);

        $website->load(['business.files', 'sections', 'versions', 'media']);
        $approvedImages = $website->business->files
            ->filter(fn ($f) => $f->isImage() && $f->approved_for_website)
            ->keyBy('id');

        $statusReport = $this->verificationService->getMissingAndStatusReport($website->business);
        $missingFields = collect($statusReport)->where('status', 'missing')->pluck('label')->values()->all();
        $conflictingFields = collect($statusReport)->where('status', 'conflicting')->pluck('label')->values()->all();

        return view('websites.builder', [
            'website' => $website,
            'approvedImages' => $approvedImages,
            'missingFields' => $missingFields,
            'conflictingFields' => $conflictingFields,
            'normalizedTheme' => $this->themeGenerationService->normalizeTheme(
                $website->theme_config ?? [],
                $website->category_template,
                $website->business?->category
            ),
        ]);
    }

    public function editSection(Website $website, WebsiteSection $section): View
    {
        $this->authorize('update', $website);
        abort_unless($section->website_id === $website->id, 404);

        $website->load(['business.files', 'sections']);
        $approvedImages = $website->business->files
            ->filter(fn ($f) => $f->isImage() && $f->approved_for_website)
            ->values();

        return view('websites.section-editor', [
            'website' => $website,
            'section' => $section,
            'approvedImages' => $approvedImages,
        ]);
    }

    public function updateTheme(Request $request, Website $website): RedirectResponse
    {
        $this->authorize('update', $website);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:300'],
            'primary_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'secondary_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'accent_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'background_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'surface_style' => ['required', 'in:light,warm,slate'],
            'font_family' => ['required', 'in:sans,serif'],
            'border_radius' => ['nullable', 'in:rounded-lg,rounded-xl,rounded-2xl'],
            'button_style' => ['nullable', 'in:solid,pill,outline'],
            'card_style' => ['nullable', 'in:elevated,bordered,soft'],
        ]);

        $mergedTheme = $this->themeGenerationService->normalizeTheme(array_merge($website->theme_config ?? [], [
            'primary_color' => strtoupper($validated['primary_color']),
            'secondary_color' => ! empty($validated['secondary_color']) ? strtoupper($validated['secondary_color']) : ($website->theme_config['secondary_color'] ?? null),
            'accent_color' => strtoupper($validated['accent_color']),
            'background_color' => ! empty($validated['background_color']) ? strtoupper($validated['background_color']) : null,
            'surface_style' => $validated['surface_style'],
            'font_family' => $validated['font_family'],
            'heading_font' => $validated['font_family'],
            'border_radius' => $validated['border_radius'] ?? ($website->theme_config['border_radius'] ?? 'rounded-2xl'),
            'button_style' => $validated['button_style'] ?? ($website->theme_config['button_style'] ?? 'solid'),
            'card_style' => $validated['card_style'] ?? ($website->theme_config['card_style'] ?? 'elevated'),
            'theme_source' => 'owner_customized',
        ]), $website->category_template, $website->business?->category);

        DB::transaction(function () use ($request, $website, $validated, $mergedTheme) {
            $website->update([
                'title' => trim($validated['title']),
                'meta_description' => $validated['meta_description'] ? trim($validated['meta_description']) : null,
                'theme_config' => $mergedTheme,
            ]);

            $this->publishingService->saveVersionSnapshot(
                $website,
                $request->user(),
                'theme_update',
                'Updated website title, metadata, or theme configuration'
            );
        });

        return back()->with('status', 'Website theme and settings saved.');
    }

    public function updateSection(Request $request, Website $website, WebsiteSection $section): RedirectResponse
    {
        $this->authorize('update', $website);
        abort_unless($section->website_id === $website->id, 404);

        $validated = $request->validate([
            'heading' => ['required', 'string', 'max:255'],
            'is_visible' => ['nullable', 'boolean'],
            'eyebrow' => ['nullable', 'string', 'max:100'],
            'subheading' => ['nullable', 'string', 'max:400'],
            'body' => ['nullable', 'string', 'max:3000'],
            'cta_text' => ['nullable', 'string', 'max:80'],
            'cta_anchor' => ['nullable', 'string', 'max:60'],
            'items' => ['nullable', 'array', 'max:30'],
            'items.*.title' => ['nullable', 'string', 'max:180'],
            'items.*.description' => ['nullable', 'string', 'max:600'],
            'items.*.price' => ['nullable', 'string', 'max:80'],
            'items.*.tag' => ['nullable', 'string', 'max:60'],
            'contact_phone' => ['nullable', 'string', 'max:80'],
            'contact_email' => ['nullable', 'string', 'max:191'],
            'contact_address' => ['nullable', 'string', 'max:500'],
            'contact_opening_hours' => ['nullable', 'string', 'max:255'],
            'image_ids' => ['nullable', 'array'],
            'image_ids.*' => ['integer'],
        ]);

        $approvedImageIds = $website->business->files()
            ->where('approved_for_website', true)
            ->pluck('id')
            ->all();

        $rawContent = [
            'eyebrow' => $validated['eyebrow'] ?? '',
            'subheading' => $validated['subheading'] ?? '',
            'body' => $validated['body'] ?? '',
            'cta_text' => $validated['cta_text'] ?? '',
            'cta_anchor' => $validated['cta_anchor'] ?? 'contact',
            'items' => $validated['items'] ?? [],
            'contact' => [
                'phone' => $validated['contact_phone'] ?? '',
                'email' => $validated['contact_email'] ?? '',
                'address' => $validated['contact_address'] ?? '',
                'opening_hours' => $validated['contact_opening_hours'] ?? '',
            ],
            'image_ids' => $validated['image_ids'] ?? [],
        ];

        $sanitized = $this->generationService->sanitizeSectionContent($rawContent, $approvedImageIds);

        DB::transaction(function () use ($request, $website, $section, $validated, $sanitized) {
            $section->update([
                'heading' => trim(strip_tags($validated['heading'])),
                'is_visible' => $request->boolean('is_visible'),
                'content_json' => $sanitized,
            ]);

            $this->publishingService->saveVersionSnapshot(
                $website,
                $request->user(),
                'manual_edit',
                'Edited section: ' . $section->heading
            );
        });

        return back()->with('status', 'Section "' . $section->heading . '" saved to MySQL.');
    }

    public function toggleVisibility(Request $request, Website $website, WebsiteSection $section): RedirectResponse
    {
        $this->authorize('update', $website);
        abort_unless($section->website_id === $website->id, 404);

        DB::transaction(function () use ($request, $website, $section) {
            $section->update(['is_visible' => ! $section->is_visible]);
            $this->publishingService->saveVersionSnapshot(
                $website,
                $request->user(),
                'visibility_toggle',
                ($section->is_visible ? 'Shown' : 'Hidden') . ' section: ' . $section->heading
            );
        });

        return back()->with('status', 'Section visibility updated.');
    }

    public function preview(Website $website): View
    {
        $this->authorize('view', $website);
        $website->load(['business', 'sections']);

        return view('websites.preview', compact('website'));
    }

    public function previewFrame(Website $website): View
    {
        $this->authorize('view', $website);
        $website->load(['business.files', 'sections', 'media']);

        $approvedImages = $website->business->files
            ->filter(fn ($f) => $f->isImage() && $f->approved_for_website)
            ->keyBy('id');

        $theme = $this->themeGenerationService->normalizeTheme(
            $website->theme_config ?? [],
            $website->category_template,
            $website->business?->category
        );

        return view('sites.show', [
            'website' => $website,
            'sections' => $website->sections->where('is_visible', true),
            'approvedImages' => $approvedImages,
            'stockMedia' => $this->mediaService->resolveRenderMedia($website),
            'theme' => $theme,
            'isPreview' => true,
        ]);
    }

    public function refreshMedia(Website $website): RedirectResponse
    {
        $this->authorize('update', $website);
        $this->mediaService->refreshForWebsite($website);

        return back()->with('status', 'Website images refreshed according to the 5-tier priority rules.');
    }
}

