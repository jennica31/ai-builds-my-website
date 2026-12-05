<?php

namespace App\Http\Controllers;

use App\Models\Website;
use App\Models\WebsiteVersion;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $totalBusinesses = $user->businesses()->count();
        $totalWebsites = $user->websites()->count();
        $publishedWebsites = $user->websites()->where('status', Website::STATUS_PUBLISHED)->count();
        $draftWebsites = $user->websites()->whereIn('status', [Website::STATUS_DRAFT, Website::STATUS_UNPUBLISHED])->count();

        $recentWebsites = $user->websites()
            ->with(['business'])
            ->withCount('sections')
            ->latest('updated_at')
            ->take(6)
            ->get();

        $businessesWithoutWebsite = $user->businesses()
            ->whereDoesntHave('websites')
            ->with(['files'])
            ->withCount([
                'conflicts as unresolved_conflicts_count' => fn ($q) => $q->where('resolution_status', 'unresolved'),
                'facts as verified_facts_count' => fn ($q) => $q->where('verification_status', 'verified_by_owner'),
            ])
            ->latest('updated_at')
            ->take(4)
            ->get();

        $primaryBusiness = $user->businesses()->latest('updated_at')->first();
        $primaryWebsite = $user->websites()->latest('updated_at')->first();

        $totalFilesCount = $user->businesses()->withCount('files')->get()->sum('files_count');
        $hasLinks = $user->businesses()->where(function ($q) {
            $q->whereNotNull('website_url')
                ->orWhereNotNull('instagram_url')
                ->orWhereNotNull('facebook_url')
                ->orWhereNotNull('linkedin_url')
                ->orWhereNotNull('google_business_url');
        })->exists();

        $totalVerifiedFacts = $user->businesses()
            ->withCount(['facts as verified_count' => fn ($q) => $q->where('verification_status', 'verified_by_owner')])
            ->get()
            ->sum('verified_count');

        $unresolvedConflictsTotal = $user->businesses()
            ->withCount(['conflicts as unresolved_count' => fn ($q) => $q->where('resolution_status', 'unresolved')])
            ->get()
            ->sum('unresolved_count');

        $recentActivity = WebsiteVersion::whereHas('website', fn ($q) => $q->where('user_id', $user->id))
            ->where('change_type', '!=', 'restore_backup')
            ->with(['website.business'])
            ->latest('created_at')
            ->take(8)
            ->get()
            ->map(function (WebsiteVersion $version) {
                $label = match ($version->change_type) {
                    'initial_generation' => 'Website generated',
                    'manual_edit' => 'Section edited',
                    'section_regeneration' => 'AI section regenerated',
                    'theme_update' => 'Theme updated',
                    'visibility_toggle' => 'Section visibility changed',
                    'publish' => 'Website published',
                    'unpublish' => 'Website unpublished',
                    'restore' => 'Version restored',
                    default => ucwords(str_replace('_', ' ', $version->change_type)),
                };

                return [
                    'event_label' => $label,
                    'summary' => $version->change_summary,
                    'version_number' => $version->version_number,
                    'website' => $version->website,
                    'occurred_at' => $version->created_at,
                    'change_type' => $version->change_type,
                ];
            });

        $workflowSteps = [
            [
                'number' => 1,
                'title' => 'Add Business Details',
                'description' => 'Create a business profile with core contact and location info.',
                'status' => $totalBusinesses > 0 ? 'completed' : 'pending',
                'url' => $primaryBusiness ? route('businesses.edit', ['business' => $primaryBusiness, 'step' => 1]) : route('businesses.create'),
            ],
            [
                'number' => 2,
                'title' => 'Upload Files and Add Links',
                'description' => 'Attach menus, brochures, photos, and public online links.',
                'status' => ($totalFilesCount > 0 || $hasLinks) ? 'completed' : ($totalBusinesses > 0 ? 'in_progress' : 'pending'),
                'url' => $primaryBusiness ? route('businesses.edit', ['business' => $primaryBusiness, 'step' => 3]) : route('businesses.create'),
            ],
            [
                'number' => 3,
                'title' => 'Verify Business Information',
                'description' => 'Resolve any conflicts and confirm extracted facts.',
                'status' => ($totalVerifiedFacts > 0 && $unresolvedConflictsTotal === 0)
                    ? 'completed'
                    : ($totalBusinesses > 0 ? 'in_progress' : 'pending'),
                'url' => $primaryBusiness ? route('businesses.verification', $primaryBusiness) : route('businesses.create'),
            ],
            [
                'number' => 4,
                'title' => 'Generate Website',
                'description' => 'Let Gemini build a category-tailored draft from verified facts.',
                'status' => $totalWebsites > 0 ? 'completed' : ($totalVerifiedFacts > 0 ? 'in_progress' : 'pending'),
                'url' => $primaryBusiness ? route('businesses.generate.show', $primaryBusiness) : route('businesses.create'),
            ],
            [
                'number' => 5,
                'title' => 'Edit and Publish',
                'description' => 'Refine sections, preview across devices, and publish live.',
                'status' => $publishedWebsites > 0 ? 'completed' : ($totalWebsites > 0 ? 'in_progress' : 'pending'),
                'url' => $primaryWebsite ? route('websites.publish.show', $primaryWebsite) : ($primaryBusiness ? route('businesses.generate.show', $primaryBusiness) : route('businesses.create')),
            ],
        ];

        return view('dashboard', [
            'user' => $user,
            'stats' => [
                'total_businesses' => $totalBusinesses,
                'total_websites' => $totalWebsites,
                'published_websites' => $publishedWebsites,
                'draft_websites' => $draftWebsites,
                'verified_facts' => $totalVerifiedFacts,
                'unresolved_conflicts' => $unresolvedConflictsTotal,
            ],
            'primaryBusiness' => $primaryBusiness,
            'recentWebsites' => $recentWebsites,
            'businessesWithoutWebsite' => $businessesWithoutWebsite,
            'recentActivity' => $recentActivity,
            'workflowSteps' => $workflowSteps,
        ]);
    }
}
