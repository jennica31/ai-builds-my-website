<?php

namespace App\Http\Controllers;

use App\Models\Website;
use App\Services\WebsitePublishingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WebsitePublishController extends Controller
{
    public function __construct(
        private readonly WebsitePublishingService $publishingService,
    ) {
    }

    public function show(Website $website): View
    {
        $this->authorize('view', $website);
        $website->load(['business', 'sections', 'publications.actor', 'versions']);
        $validation = $this->publishingService->validateForPublishing($website);

        return view('websites.publish', [
            'website' => $website,
            'validation' => $validation,
        ]);
    }

    public function publish(Request $request, Website $website): RedirectResponse
    {
        $this->authorize('update', $website);

        $validated = $request->validate([
            'slug' => ['nullable', 'string', 'max:191', 'alpha_dash'],
        ]);

        $result = $this->publishingService->publish(
            $website,
            $request->user(),
            $validated['slug'] ?? null
        );

        if (! $result['success']) {
            return back()->withErrors(['publish' => $result['blockers']]);
        }

        $redirect = redirect()->route('websites.publish.show', $result['website'])
            ->with('status', 'Website published at /sites/' . $result['website']->slug);

        if ($result['warnings'] !== []) {
            $redirect->with('warning', 'Published with notes: ' . implode(' ', $result['warnings']));
        }

        return $redirect;
    }

    public function unpublish(Request $request, Website $website): RedirectResponse
    {
        $this->authorize('update', $website);

        $this->publishingService->unpublish($website, $request->user());

        return back()->with('status', 'Website unpublished and removed from public access.');
    }
}

