<?php

namespace App\Http\Controllers;

use App\Http\Requests\Business\SaveBusinessRequest;
use App\Models\Business;
use App\Services\BusinessFactExtractionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class BusinessController extends Controller
{
    public function __construct(
        private readonly BusinessFactExtractionService $factExtractionService,
    ) {
    }

    public function index(Request $request): View
    {
        $businesses = $request->user()
            ->businesses()
            ->with(['latestWebsite'])
            ->withCount([
                'files',
                'sources',
                'facts as verified_facts_count' => fn ($q) => $q->where('verification_status', 'verified_by_owner'),
                'conflicts as unresolved_conflicts_count' => fn ($q) => $q->where('resolution_status', 'unresolved'),
            ])
            ->latest('updated_at')
            ->paginate(10);

        return view('businesses.index', compact('businesses'));
    }

    public function create(Request $request): View
    {
        $step = max(1, min(3, (int) $request->query('step', 1)));

        return view('businesses.create', [
            'business' => new Business(['onboarding_step' => 1]),
            'step' => $step,
        ]);
    }

    public function store(SaveBusinessRequest $request): RedirectResponse
    {
        $action = $request->input('action', 'next');
        $currentStep = (int) $request->input('step', 1);
        $nextStep = $action === 'save_draft' ? $currentStep : min(3, $currentStep + 1);

        $business = DB::transaction(function () use ($request, $nextStep) {
            $data = $this->extractBusinessAttributes($request);
            $data['user_id'] = $request->user()->id;
            $data['onboarding_step'] = $nextStep;

            $business = Business::create($data);
            $this->factExtractionService->syncManualFormFacts($business);

            return $business;
        });

        if ($action === 'save_draft') {
            return redirect()->route('businesses.edit', ['business' => $business, 'step' => $currentStep])
                ->with('status', 'Business draft saved. You can continue anytime.');
        }

        return redirect()->route('businesses.edit', ['business' => $business, 'step' => $nextStep])
            ->with('status', 'Basic details saved. Continue with online presence and files.');
    }

    public function show(Business $business): View
    {
        $this->authorize('view', $business);

        $business->load([
            'files' => fn ($q) => $q->latest('id'),
            'sources' => fn ($q) => $q->latest('id'),
            'facts' => fn ($q) => $q->with('source')->orderBy('fact_key'),
            'conflicts' => fn ($q) => $q->latest('id'),
            'websites' => fn ($q) => $q->latest('updated_at'),
        ]);

        return view('businesses.show', compact('business'));
    }

    public function edit(Request $request, Business $business): View
    {
        $this->authorize('update', $business);

        $step = max(1, min(3, (int) $request->query('step', $business->onboarding_step ?: 1)));
        $business->load('files', 'sources');

        return view('businesses.edit', compact('business', 'step'));
    }

    public function update(SaveBusinessRequest $request, Business $business): RedirectResponse
    {
        $this->authorize('update', $business);

        $action = $request->input('action', 'next');
        $currentStep = (int) $request->input('step', 1);
        $nextStep = match ($action) {
            'save_draft' => $currentStep,
            'finish' => 3,
            default => min(3, $currentStep + 1),
        };

        DB::transaction(function () use ($request, $business, $nextStep) {
            $data = $this->extractBusinessAttributes($request, $business);
            $data['onboarding_step'] = max($business->onboarding_step, $nextStep);
            $business->update($data);
            $this->factExtractionService->syncManualFormFacts($business->fresh());
        });

        if ($action === 'save_draft') {
            return redirect()->route('businesses.edit', ['business' => $business, 'step' => $currentStep])
                ->with('status', 'Progress saved. You can resume later from your dashboard.');
        }

        if ($currentStep >= 3 || $action === 'finish') {
            return redirect()->route('businesses.verification', $business)
                ->with('status', 'Business profile saved. Review files, run web research, and verify facts.');
        }

        return redirect()->route('businesses.edit', ['business' => $business, 'step' => $nextStep])
            ->with('status', 'Step ' . $currentStep . ' saved.');
    }

    public function destroy(Business $business): RedirectResponse
    {
        $this->authorize('delete', $business);

        foreach ($business->files as $file) {
            Storage::disk($file->storage_disk ?: 'local')->delete($file->stored_path);
        }

        $business->delete();

        return redirect()->route('dashboard')
            ->with('status', 'Business project deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function extractBusinessAttributes(SaveBusinessRequest $request, ?Business $existing = null): array
    {
        $step = (int) $request->input('step', 1);
        $data = [];

        $step1Fields = ['name', 'city', 'category', 'description', 'address', 'phone', 'email', 'website_url'];
        $step2Fields = ['instagram_url', 'facebook_url', 'linkedin_url', 'google_business_url'];

        if ($existing === null || $step === 1 || $request->hasAny($step1Fields)) {
            foreach ($step1Fields as $field) {
                if ($request->exists($field) || $existing === null) {
                    $val = $request->input($field);
                    $data[$field] = is_string($val) && trim($val) !== '' ? trim($val) : null;
                }
            }
        }

        if ($existing === null || $step === 2 || $request->hasAny(array_merge($step2Fields, ['other_social_links', 'other_social_links_text']))) {
            foreach ($step2Fields as $field) {
                if ($request->exists($field) || $existing === null) {
                    $val = $request->input($field);
                    $data[$field] = is_string($val) && trim($val) !== '' ? trim($val) : null;
                }
            }

            if ($request->exists('other_social_links') || $request->exists('other_social_links_text') || $existing === null) {
                $otherLinks = $request->normalizedOtherSocialLinks();
                $data['other_social_links'] = $otherLinks !== [] ? $otherLinks : null;
            }
        }

        return $data;
    }
}

