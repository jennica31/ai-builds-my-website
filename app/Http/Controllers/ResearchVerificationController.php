<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\ExtractedFact;
use App\Models\SourceConflict;
use App\Services\FactVerificationService;
use App\Services\WebResearchService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ResearchVerificationController extends Controller
{
    public function __construct(
        private readonly WebResearchService $webResearchService,
        private readonly FactVerificationService $factVerificationService,
    ) {
    }

    public function index(Business $business): View
    {
        $this->authorize('view', $business);

        $this->factVerificationService->reconcileConflicts($business);

        $business->load([
            'sources' => fn ($q) => $q->latest('id'),
            'files' => fn ($q) => $q->latest('id'),
            'facts' => fn ($q) => $q->with('source')->orderBy('fact_key')->orderByDesc('id'),
            'conflicts' => fn ($q) => $q->latest('id'),
        ]);

        $statusReport = $this->factVerificationService->getMissingAndStatusReport($business);

        return view('businesses.verification', [
            'business' => $business,
            'statusReport' => $statusReport,
            'unresolvedConflicts' => $business->conflicts->where('resolution_status', SourceConflict::STATUS_UNRESOLVED),
            'resolvedConflicts' => $business->conflicts->where('resolution_status', SourceConflict::STATUS_RESOLVED),
        ]);
    }

    public function runResearch(Business $business): RedirectResponse
    {
        $this->authorize('update', $business);

        $summary = $this->webResearchService->researchBusiness($business);

        $message = "Web research completed across {$summary['sources_processed']} source(s); extracted {$summary['facts_extracted']} candidate fact(s).";

        $redirect = redirect()->route('businesses.verification', $business)->with('status', $message);

        if ($summary['blocked_sources'] !== []) {
            $redirect->with(
                'warning',
                'Some sources blocked automated access (' . implode(', ', $summary['blocked_sources']) . '). Please enter missing info manually or upload PDFs/screenshots.'
            );
        } elseif ($summary['errors'] !== []) {
            $redirect->with('warning', implode(' | ', array_unique($summary['errors'])));
        }

        return $redirect;
    }

    public function updateFact(Request $request, Business $business, ExtractedFact $fact): RedirectResponse
    {
        $this->authorize('update', $business);
        abort_unless($fact->business_id === $business->id, 404);

        $validated = $request->validate([
            'decision' => ['required', 'in:confirm,reject'],
            'fact_value' => ['nullable', 'string', 'max:5000'],
        ]);

        if ($validated['decision'] === 'confirm') {
            $this->factVerificationService->confirmFact($fact, $validated['fact_value'] ?? null);
            $this->factVerificationService->reconcileConflicts($business);

            return back()->with('status', "{$fact->fact_label} verified.");
        }

        $this->factVerificationService->rejectFact($fact);

        return back()->with('status', "{$fact->fact_label} marked rejected and excluded from website generation.");
    }

    public function addMissingFact(Request $request, Business $business): RedirectResponse
    {
        $this->authorize('update', $business);

        $validated = $request->validate([
            'fact_key' => ['required', 'string', 'max:100'],
            'fact_value' => ['required', 'string', 'max:5000'],
        ]);

        $this->factVerificationService->addOwnerClarificationFact(
            $business,
            $validated['fact_key'],
            $validated['fact_value']
        );
        $this->factVerificationService->reconcileConflicts($business);

        return back()->with('status', 'Verified information saved.');
    }

    public function resolveConflict(Request $request, Business $business, SourceConflict $conflict): RedirectResponse
    {
        $this->authorize('update', $business);
        abort_unless($conflict->business_id === $business->id, 404);

        $validated = $request->validate([
            'chosen_fact_id' => ['nullable', 'integer'],
            'custom_value' => ['nullable', 'string', 'max:5000'],
        ]);

        try {
            $this->factVerificationService->resolveConflict(
                $conflict,
                $request->user(),
                isset($validated['chosen_fact_id']) ? (int) $validated['chosen_fact_id'] : null,
                $validated['custom_value'] ?? null
            );
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['conflict' => $e->getMessage()]);
        }

        return back()->with('status', "Conflict resolved for {$conflict->fact_label}.");
    }
}

