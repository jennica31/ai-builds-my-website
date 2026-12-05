<?php

namespace App\Http\Controllers;

use App\Models\Website;
use App\Models\WebsiteVersion;
use App\Services\WebsitePublishingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WebsiteVersionController extends Controller
{
    public function __construct(
        private readonly WebsitePublishingService $publishingService,
    ) {
    }

    public function index(Website $website): View
    {
        $this->authorize('view', $website);
        $website->load(['business', 'versions.author']);

        return view('websites.versions', compact('website'));
    }

    public function restore(Request $request, Website $website, WebsiteVersion $version): RedirectResponse
    {
        $this->authorize('update', $website);
        abort_unless($version->website_id === $website->id, 404);

        $this->publishingService->restoreVersion($website, $version, $request->user());

        return redirect()->route('websites.builder', $website)
            ->with('status', "Restored website content from version #{$version->version_number}.");
    }
}

