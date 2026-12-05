<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Services\FactVerificationService;
use App\Services\GeminiService;
use App\Services\WebsiteGenerationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WebsiteGenerationController extends Controller
{
    public function __construct(
        private readonly WebsiteGenerationService $generationService,
        private readonly FactVerificationService $verificationService,
        private readonly GeminiService $geminiService,
    ) {
    }

    public function show(Business $business): View
    {
        $this->authorize('view', $business);

        $business->load(['files', 'websites' => fn ($q) => $q->latest('updated_at')]);
        $readiness = $this->generationService->checkReadiness($business);
        $recommendedTemplate = $this->generationService->resolveCategoryTemplate($business->category);
        $blueprint = $this->generationService->getSectionBlueprint($recommendedTemplate);
        $verifiedPayload = $this->verificationService->getVerifiedPayloadForWebsite($business);

        return view('websites.generate', [
            'business' => $business,
            'readiness' => $readiness,
            'recommendedTemplate' => $recommendedTemplate,
            'blueprint' => $blueprint,
            'verifiedPayload' => $verifiedPayload,
            'geminiConfigured' => $this->geminiService->isConfigured(),
        ]);
    }

    public function store(Request $request, Business $business): RedirectResponse
    {
        $this->authorize('update', $business);

        $validated = $request->validate([
            'category_template' => ['nullable', 'in:restaurant,salon,it_company,coaching_centre,general'],
        ]);

        $result = $this->generationService->generate(
            $business,
            $request->user(),
            $validated['category_template'] ?? null
        );

        if (! $result['success'] || ! $result['website']) {
            return back()->withErrors(['generation' => $result['error'] ?? 'Website generation failed.']);
        }

        return redirect()->route('websites.builder', $result['website'])
            ->with('status', 'Draft website generated from your verified business facts.');
    }
}

