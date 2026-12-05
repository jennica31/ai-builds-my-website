<?php

namespace App\Services;

use App\Models\Business;
use App\Models\BusinessSource;
use App\Models\ExtractedFact;
use App\Models\SourceConflict;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class FactVerificationService
{
    public const TRACKED_PROFILE_FIELDS = [
        'business_name' => ['label' => 'Business Name', 'required' => true],
        'city' => ['label' => 'City', 'required' => true],
        'category' => ['label' => 'Business Category', 'required' => false],
        'description' => ['label' => 'Business Description', 'required' => false],
        'phone' => ['label' => 'Phone Number', 'required' => false],
        'email' => ['label' => 'Email Address', 'required' => false],
        'address' => ['label' => 'Street Address', 'required' => false],
        'opening_hours' => ['label' => 'Opening Hours', 'required' => false],
        'services' => ['label' => 'Products / Services', 'required' => false],
        'prices' => ['label' => 'Pricing / Menu Rates', 'required' => false],
    ];

    /**
     * Compare extracted facts across sources and create unresolved SourceConflict records when sources disagree.
     */
    public function reconcileConflicts(Business $business): void
    {
        $conflictKeys = ['phone', 'email', 'address', 'opening_hours', 'prices', 'business_name'];

        $facts = $business->facts()
            ->with('source')
            ->whereIn('fact_key', $conflictKeys)
            ->whereNotIn('verification_status', [ExtractedFact::STATUS_REJECTED, ExtractedFact::STATUS_UNAVAILABLE])
            ->get()
            ->groupBy('fact_key');

        foreach ($conflictKeys as $factKey) {
            /** @var Collection<int, ExtractedFact> $group */
            $group = $facts->get($factKey, collect());
            if ($group->count() < 2) {
                continue;
            }

            // Group by normalized value so identical formatting differences (e.g. "+91 98765 43210" vs "9876543210") don't false-trigger.
            $uniqueNormalized = [];
            foreach ($group as $fact) {
                $norm = $this->normalizeForComparison($factKey, (string) $fact->fact_value);
                if ($norm === '') {
                    continue;
                }
                if (! isset($uniqueNormalized[$norm])) {
                    $uniqueNormalized[$norm] = $fact;
                }
            }

            if (count($uniqueNormalized) < 2) {
                continue;
            }

            $candidates = [];
            $candidateIds = [];
            foreach ($group as $fact) {
                $candidateIds[] = $fact->id;
                $candidates[] = [
                    'fact_id' => $fact->id,
                    'source_id' => $fact->source_id,
                    'source_label' => $fact->source?->source_label ?? 'Unknown Source',
                    'source_url' => $fact->source?->source_url,
                    'value' => $fact->fact_value,
                ];
            }
            sort($candidateIds);

            $existingResolved = SourceConflict::where('business_id', $business->id)
                ->where('fact_key', $factKey)
                ->where('resolution_status', SourceConflict::STATUS_RESOLVED)
                ->latest('id')
                ->first();

            if ($existingResolved) {
                $resolvedCandidateIds = collect($existingResolved->candidate_facts)->pluck('fact_id')->sort()->values()->all();
                if ($resolvedCandidateIds === $candidateIds) {
                    continue;
                }
            }

            $conflict = SourceConflict::where('business_id', $business->id)
                ->where('fact_key', $factKey)
                ->where('resolution_status', SourceConflict::STATUS_UNRESOLVED)
                ->first();

            if ($conflict) {
                $conflict->update([
                    'candidate_facts' => $candidates,
                ]);
            } else {
                SourceConflict::create([
                    'business_id' => $business->id,
                    'fact_key' => $factKey,
                    'fact_label' => self::TRACKED_PROFILE_FIELDS[$factKey]['label'] ?? ucwords(str_replace('_', ' ', $factKey)),
                    'candidate_facts' => $candidates,
                    'resolution_status' => SourceConflict::STATUS_UNRESOLVED,
                ]);
            }

            ExtractedFact::whereIn('id', $candidateIds)->update([
                'verification_status' => ExtractedFact::STATUS_CONFLICTING,
            ]);
        }
    }

    /**
     * Build a structured Missing / Uncertain / Conflicting / Available report for the business owner.
     *
     * @return array<string, array{key: string, label: string, required: bool, status: string, value: string|null}>
     */
    public function getMissingAndStatusReport(Business $business): array
    {
        $factsByKey = $business->facts()->get()->groupBy('fact_key');
        $unresolvedKeys = $business->conflicts()
            ->where('resolution_status', SourceConflict::STATUS_UNRESOLVED)
            ->pluck('fact_key')
            ->all();

        $report = [];
        foreach (self::TRACKED_PROFILE_FIELDS as $key => $meta) {
            /** @var Collection<int, ExtractedFact> $items */
            $items = $factsByKey->get($key, collect())
                ->whereNotIn('verification_status', [ExtractedFact::STATUS_REJECTED, ExtractedFact::STATUS_UNAVAILABLE]);

            $verified = $items->firstWhere('verification_status', ExtractedFact::STATUS_VERIFIED);

            if (in_array($key, $unresolvedKeys, true)) {
                $status = 'conflicting';
                $value = null;
            } elseif ($verified) {
                $status = 'available';
                $value = $verified->fact_value;
            } elseif ($items->isNotEmpty()) {
                $status = 'uncertain';
                $value = $items->first()->fact_value;
            } else {
                $status = 'missing';
                $value = null;
            }

            $report[$key] = [
                'key' => $key,
                'label' => $meta['label'],
                'required' => $meta['required'],
                'status' => $status,
                'value' => $value,
            ];
        }

        return $report;
    }

    public function confirmFact(ExtractedFact $fact, ?string $editedValue = null): ExtractedFact
    {
        $updates = [
            'verification_status' => ExtractedFact::STATUS_VERIFIED,
            'verified_at' => Carbon::now(),
        ];

        if ($editedValue !== null && trim($editedValue) !== '') {
            $updates['fact_value'] = trim($editedValue);
        }

        $fact->update($updates);

        return $fact->fresh();
    }

    public function rejectFact(ExtractedFact $fact): ExtractedFact
    {
        $fact->update([
            'verification_status' => ExtractedFact::STATUS_REJECTED,
        ]);

        return $fact->fresh();
    }

    public function addOwnerClarificationFact(Business $business, string $factKey, string $factValue): ExtractedFact
    {
        $source = BusinessSource::firstOrCreate(
            [
                'business_id' => $business->id,
                'source_type' => BusinessSource::TYPE_OWNER_CLARIFICATION,
            ],
            [
                'source_label' => 'Owner Verification & Clarification',
                'retrieval_status' => BusinessSource::STATUS_SUCCESS,
                'retrieved_at' => Carbon::now(),
            ]
        );

        $label = self::TRACKED_PROFILE_FIELDS[$factKey]['label'] ?? ucwords(str_replace('_', ' ', $factKey));

        $fact = ExtractedFact::updateOrCreate(
            [
                'business_id' => $business->id,
                'source_id' => $source->id,
                'fact_key' => $factKey,
            ],
            [
                'fact_label' => $label,
                'fact_value' => trim($factValue),
                'confidence_level' => 'high',
                'verification_status' => ExtractedFact::STATUS_VERIFIED,
                'verified_at' => Carbon::now(),
            ]
        );

        $this->syncBackToBusinessColumn($business, $factKey, trim($factValue));

        return $fact;
    }

    public function resolveConflict(
        SourceConflict $conflict,
        User $user,
        ?int $chosenFactId = null,
        ?string $customValue = null
    ): SourceConflict {
        $business = $conflict->business;
        $candidateIds = collect($conflict->candidate_facts)->pluck('fact_id')->filter()->all();

        $chosenFact = null;
        if ($chosenFactId && in_array($chosenFactId, $candidateIds, true)) {
            $chosenFact = ExtractedFact::where('business_id', $business->id)->find($chosenFactId);
        }

        if ($chosenFact) {
            ExtractedFact::whereIn('id', $candidateIds)
                ->where('id', '!=', $chosenFact->id)
                ->update(['verification_status' => ExtractedFact::STATUS_REJECTED]);

            $chosenFact->update([
                'verification_status' => ExtractedFact::STATUS_VERIFIED,
                'verified_at' => Carbon::now(),
            ]);

            $resolvedValue = (string) $chosenFact->fact_value;
        } elseif ($customValue !== null && trim($customValue) !== '') {
            ExtractedFact::whereIn('id', $candidateIds)
                ->update(['verification_status' => ExtractedFact::STATUS_REJECTED]);

            $chosenFact = $this->addOwnerClarificationFact($business, $conflict->fact_key, trim($customValue));
            $resolvedValue = trim($customValue);
        } else {
            throw new \InvalidArgumentException('Select one of the conflicting sources or provide the verified value.');
        }

        $conflict->update([
            'resolution_status' => SourceConflict::STATUS_RESOLVED,
            'resolved_fact_id' => $chosenFact->id,
            'resolved_value' => $resolvedValue,
            'resolved_by' => $user->id,
            'resolved_at' => Carbon::now(),
        ]);

        $this->syncBackToBusinessColumn($business, $conflict->fact_key, $resolvedValue);

        return $conflict->fresh();
    }

    /**
     * Collect all verified facts grouped cleanly for AI generation & publishing checks.
     *
     * @return array<string, mixed>
     */
    public function getVerifiedPayloadForWebsite(Business $business): array
    {
        $verifiedFacts = $business->facts()
            ->with('source')
            ->where('verification_status', ExtractedFact::STATUS_VERIFIED)
            ->get();

        $factsMap = [];
        foreach ($verifiedFacts as $fact) {
            $factsMap[$fact->fact_key][] = [
                'id' => $fact->id,
                'label' => $fact->fact_label,
                'value' => $fact->fact_value,
                'source' => $fact->source?->source_label ?? 'Owner',
            ];
        }

        $approvedImages = $business->files()
            ->where('approved_for_website', true)
            ->get()
            ->filter(fn ($file) => $file->isImage())
            ->map(fn ($file) => [
                'id' => $file->id,
                'filename' => $file->original_filename,
                'category' => $file->file_category,
                'observation' => data_get($file->ai_observations, 'visual_summary'),
            ])
            ->values()
            ->all();

        return [
            'business_name' => $business->name,
            'city' => $business->city,
            'category' => $business->category,
            'verified_facts' => $factsMap,
            'approved_images' => $approvedImages,
        ];
    }

    private function normalizeForComparison(string $factKey, string $value): string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return '';
        }

        return match ($factKey) {
            'phone' => substr(preg_replace('/\D+/', '', $trimmed), -10),
            'email' => strtolower($trimmed),
            default => strtolower((string) preg_replace('/\s+/', ' ', $trimmed)),
        };
    }

    private function syncBackToBusinessColumn(Business $business, string $factKey, string $value): void
    {
        $columnMap = [
            'business_name' => 'name',
            'city' => 'city',
            'category' => 'category',
            'description' => 'description',
            'address' => 'address',
            'phone' => 'phone',
            'email' => 'email',
            'website_url' => 'website_url',
        ];

        if (isset($columnMap[$factKey])) {
            $business->update([$columnMap[$factKey] => $value]);
        }
    }
}

