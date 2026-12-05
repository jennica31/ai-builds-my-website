<?php

namespace App\Services;

use App\Models\Publication;
use App\Models\SourceConflict;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteVersion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WebsitePublishingService
{
    public function __construct(
        private readonly FactVerificationService $factVerificationService,
    ) {
    }

    /**
     * Validate that a website meets all safety & factual checks prior to publishing.
     *
     * @return array{can_publish: bool, blockers: list<string>, warnings: list<string>}
     */
    public function validateForPublishing(Website $website): array
    {
        $website->loadMissing(['business', 'sections']);
        $business = $website->business;

        $blockers = [];
        $warnings = [];

        $unresolvedConflicts = $business->conflicts()
            ->where('resolution_status', SourceConflict::STATUS_UNRESOLVED)
            ->count();

        if ($unresolvedConflicts > 0) {
            $blockers[] = "There are {$unresolvedConflicts} unresolved factual conflict(s). Resolve all conflicts before publishing.";
        }

        $report = $this->factVerificationService->getMissingAndStatusReport($business);
        if ($report['business_name']['status'] !== 'available' || $report['city']['status'] !== 'available') {
            $blockers[] = 'Verified business name and city are required before publishing.';
        }

        $visibleWithContent = $website->sections->filter(function ($section) {
            if (! $section->is_visible) {
                return false;
            }
            $c = $section->content_json ?? [];
            $hasText = trim((string) ($c['body'] ?? '')) !== '' || trim((string) ($c['subheading'] ?? '')) !== '';
            $hasItems = ! empty($c['items']);
            $hasContact = collect($c['contact'] ?? [])->filter()->isNotEmpty();

            return $hasText || $hasItems || $hasContact;
        });

        if ($visibleWithContent->count() < 2) {
            $blockers[] = 'The website must have at least 2 visible sections with usable content before publishing.';
        }

        foreach (['phone', 'email', 'address', 'opening_hours', 'description'] as $optionalKey) {
            if (($report[$optionalKey]['status'] ?? 'missing') !== 'available') {
                $warnings[] = $report[$optionalKey]['label'] . ' is missing or unverified.';
            }
        }

        if ($business->files()->where('approved_for_website', true)->count() === 0) {
            $warnings[] = 'No approved business photos selected; placeholder visuals are displayed.';
        }

        return [
            'can_publish' => $blockers === [],
            'blockers' => $blockers,
            'warnings' => $warnings,
        ];
    }

    /**
     * @return array{success: bool, website: Website, warnings: list<string>, blockers: list<string>}
     */
    public function publish(Website $website, User $user, ?string $customSlug = null): array
    {
        $validation = $this->validateForPublishing($website);
        if (! $validation['can_publish']) {
            return [
                'success' => false,
                'website' => $website,
                'warnings' => $validation['warnings'],
                'blockers' => $validation['blockers'],
            ];
        }

        $desiredSlug = $customSlug !== null && trim($customSlug) !== ''
            ? Str::slug($customSlug)
            : $website->slug;

        if ($desiredSlug === '') {
            $desiredSlug = Str::slug($website->business->name) ?: 'site-' . $website->id;
        }

        if (Website::where('slug', $desiredSlug)->where('id', '!=', $website->id)->exists()) {
            return [
                'success' => false,
                'website' => $website,
                'warnings' => $validation['warnings'],
                'blockers' => ["The URL slug \"{$desiredSlug}\" is already in use. Please choose another slug."],
            ];
        }

        $updated = DB::transaction(function () use ($website, $user, $desiredSlug, $validation) {
            $website->update([
                'slug' => $desiredSlug,
                'status' => Website::STATUS_PUBLISHED,
                'published_at' => Carbon::now(),
            ]);

            $version = $this->saveVersionSnapshot(
                $website,
                $user,
                'publish',
                'Published website at /sites/' . $desiredSlug
            );

            Publication::create([
                'website_id' => $website->id,
                'slug' => $desiredSlug,
                'action' => 'published',
                'version_number' => $version->version_number,
                'validation_warnings' => $validation['warnings'],
                'acted_by' => $user->id,
                'acted_at' => Carbon::now(),
            ]);

            return $website->fresh();
        });

        return [
            'success' => true,
            'website' => $updated,
            'warnings' => $validation['warnings'],
            'blockers' => [],
        ];
    }

    public function unpublish(Website $website, User $user): Website
    {
        return DB::transaction(function () use ($website, $user) {
            $website->update([
                'status' => Website::STATUS_UNPUBLISHED,
            ]);

            $version = $this->saveVersionSnapshot(
                $website,
                $user,
                'unpublish',
                'Unpublished website from /sites/' . $website->slug
            );

            Publication::create([
                'website_id' => $website->id,
                'slug' => $website->slug,
                'action' => 'unpublished',
                'version_number' => $version->version_number,
                'validation_warnings' => null,
                'acted_by' => $user->id,
                'acted_at' => Carbon::now(),
            ]);

            return $website->fresh();
        });
    }

    public function saveVersionSnapshot(Website $website, User $user, string $changeType, string $summary): WebsiteVersion
    {
        $website->load('sections');

        $nextVersion = ((int) WebsiteVersion::where('website_id', $website->id)->max('version_number')) + 1;

        $snapshot = $website->sections->map(fn ($s) => [
            'section_key' => $s->section_key,
            'section_type' => $s->section_type,
            'heading' => $s->heading,
            'sort_order' => $s->sort_order,
            'is_visible' => $s->is_visible,
            'content_json' => $s->content_json,
        ])->values()->all();

        $version = WebsiteVersion::create([
            'website_id' => $website->id,
            'version_number' => $nextVersion,
            'change_type' => $changeType,
            'change_summary' => substr($summary, 0, 255),
            'sections_snapshot' => $snapshot,
            'theme_snapshot' => $website->theme_config ?? [],
            'created_by' => $user->id,
        ]);

        $website->update(['current_version_number' => $nextVersion]);

        return $version;
    }

    public function restoreVersion(Website $website, WebsiteVersion $version, User $user): Website
    {
        return DB::transaction(function () use ($website, $version, $user) {
            $this->saveVersionSnapshot(
                $website,
                $user,
                'restore_backup',
                "Backup before restoring version #{$version->version_number}"
            );

            $website->update([
                'theme_config' => $version->theme_snapshot,
            ]);

            $snapshotByKey = collect($version->sections_snapshot)->keyBy('section_key');
            foreach ($website->sections as $section) {
                $saved = $snapshotByKey->get($section->section_key);
                if (is_array($saved)) {
                    $section->update([
                        'heading' => $saved['heading'] ?? $section->heading,
                        'sort_order' => $saved['sort_order'] ?? $section->sort_order,
                        'is_visible' => $saved['is_visible'] ?? $section->is_visible,
                        'content_json' => $saved['content_json'] ?? $section->content_json,
                        'pending_regeneration_json' => null,
                        'pending_instruction' => null,
                    ]);
                }
            }

            $this->saveVersionSnapshot(
                $website->fresh(),
                $user,
                'restore',
                "Restored content from version #{$version->version_number}"
            );

            return $website->fresh(['sections']);
        });
    }
}

