<?php

namespace App\Http\Controllers;

use App\Models\BusinessFile;
use App\Models\Website;
use App\Services\ThemeGenerationService;
use App\Services\WebsiteMediaService;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PublicSiteController extends Controller
{
    public function __construct(
        private readonly WebsiteMediaService $mediaService,
        private readonly ThemeGenerationService $themeGenerationService,
    ) {
    }

    public function show(string $slug): View
    {
        $website = Website::where('slug', $slug)
            ->where('status', Website::STATUS_PUBLISHED)
            ->with(['business.files', 'sections', 'media'])
            ->firstOrFail();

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
            'isPreview' => false,
        ]);
    }

    public function media(\Illuminate\Http\Request $request, string $slug, BusinessFile $file): StreamedResponse
    {
        $website = Website::where('slug', $slug)
            ->where('status', Website::STATUS_PUBLISHED)
            ->firstOrFail();

        abort_unless(
            $file->business_id === $website->business_id
            && $file->approved_for_website
            && $file->isImage(),
            404
        );

        $mediaId = (int) $request->query('media', 0);
        if ($mediaId > 0) {
            $wm = \App\Models\WebsiteMedia::where('id', $mediaId)
                ->where('website_id', $website->id)
                ->where('business_file_id', $file->id)
                ->first();

            if ($wm && $wm->edited_file_path && Storage::disk('local')->exists($wm->edited_file_path)) {
                return Storage::disk('local')->response($wm->edited_file_path, $file->original_filename, [
                    'Content-Type' => $wm->edited_mime_type ?: $file->mime_type,
                ]);
            }
        }

        $disk = $file->storage_disk ?: 'local';
        abort_unless(Storage::disk($disk)->exists($file->stored_path), 404);

        return Storage::disk($disk)->response($file->stored_path, $file->original_filename, [
            'Content-Type' => $file->mime_type,
        ]);
    }
}
