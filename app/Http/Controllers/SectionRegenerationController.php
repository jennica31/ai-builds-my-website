<?php

namespace App\Http\Controllers;

use App\Models\Website;
use App\Models\WebsiteSection;
use App\Services\SectionRegenerationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SectionRegenerationController extends Controller
{
    public function __construct(
        private readonly SectionRegenerationService $regenerationService,
    ) {
    }

    public function regenerate(Request $request, Website $website, WebsiteSection $section): RedirectResponse
    {
        $this->authorize('update', $website);
        abort_unless($section->website_id === $website->id, 404);

        $validated = $request->validate([
            'instruction' => ['nullable', 'string', 'max:600'],
        ]);

        $result = $this->regenerationService->regenerate($section, (string) ($validated['instruction'] ?? ''));

        if ($result['requires_verification']) {
            return back()->with('warning', $result['message']);
        }

        if (! $result['success']) {
            return back()->withErrors(['regeneration' => $result['message'] ?? 'Section regeneration failed.']);
        }

        return back()->with('status', $result['message']);
    }

    public function accept(Request $request, Website $website, WebsiteSection $section): RedirectResponse
    {
        $this->authorize('update', $website);
        abort_unless($section->website_id === $website->id, 404);

        try {
            $this->regenerationService->accept($section, $request->user());
        } catch (\RuntimeException $e) {
            return back()->withErrors(['regeneration' => $e->getMessage()]);
        }

        return back()->with('status', 'Regenerated section accepted and previous content saved to version history.');
    }

    public function reject(Website $website, WebsiteSection $section): RedirectResponse
    {
        $this->authorize('update', $website);
        abort_unless($section->website_id === $website->id, 404);

        $this->regenerationService->reject($section);

        return back()->with('status', 'Regenerated draft discarded. Original section preserved.');
    }
}

