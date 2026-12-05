<?php

namespace App\Services;

use App\Models\User;
use App\Models\WebsiteSection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SectionRegenerationService
{
    public function __construct(
        private readonly GeminiService $geminiService,
        private readonly FactVerificationService $factVerificationService,
        private readonly WebsiteGenerationService $websiteGenerationService,
        private readonly WebsitePublishingService $websitePublishingService,
    ) {
    }

    /**
     * Generate a candidate replacement for a single section without modifying other sections.
     *
     * @return array{success: bool, requires_verification: bool, message: string|null, section: WebsiteSection}
     */
    public function regenerate(WebsiteSection $section, string $instruction = ''): array
    {
        $website = $section->website()->with('business')->firstOrFail();
        $business = $website->business;

        $verifiedPayload = $this->factVerificationService->getVerifiedPayloadForWebsite($business);
        $currentSection = [
            'section_key' => $section->section_key,
            'section_type' => $section->section_type,
            'heading' => $section->heading,
            'content' => $section->content_json,
        ];

        $effectiveInstruction = trim($instruction) !== ''
            ? trim($instruction)
            : 'Improve clarity, tone, and structure while staying strictly grounded in verified business facts.';

        $aiResult = $this->geminiService->regenerateSection(
            $business,
            $verifiedPayload,
            $currentSection,
            $effectiveInstruction
        );

        if (! $aiResult['success'] || ! is_array($aiResult['data'])) {
            return [
                'success' => false,
                'requires_verification' => false,
                'message' => $aiResult['error'] ?? 'Could not regenerate section.',
                'section' => $section,
            ];
        }

        $data = $aiResult['data'];
        $requiresVerification = (bool) ($data['requires_verification'] ?? false);
        $verificationMessage = trim((string) ($data['verification_message'] ?? ''));

        if ($requiresVerification) {
            return [
                'success' => false,
                'requires_verification' => true,
                'message' => $verificationMessage !== ''
                    ? $verificationMessage
                    : 'Your instruction requests details that are not yet verified. Please add and verify those facts first.',
                'section' => $section,
            ];
        }

        $candidateRaw = is_array($data['section'] ?? null) ? $data['section'] : [];
        $approvedImageIds = collect($verifiedPayload['approved_images'])->pluck('id')->all();

        $candidate = [
            'heading' => trim(strip_tags((string) ($candidateRaw['heading'] ?? $section->heading))) ?: $section->heading,
            'content' => $this->websiteGenerationService->sanitizeSectionContent(
                is_array($candidateRaw['content'] ?? null) ? $candidateRaw['content'] : [],
                $approvedImageIds
            ),
        ];

        $section->update([
            'pending_regeneration_json' => $candidate,
            'pending_instruction' => $effectiveInstruction,
            'last_regenerated_at' => Carbon::now(),
        ]);

        return [
            'success' => true,
            'requires_verification' => false,
            'message' => 'New draft generated for "' . $section->heading . '". Preview it and Accept or Reject.',
            'section' => $section->fresh(),
        ];
    }

    public function accept(WebsiteSection $section, User $user): WebsiteSection
    {
        $pending = $section->pending_regeneration_json;
        if (! is_array($pending)) {
            throw new \RuntimeException('No pending regeneration draft to accept.');
        }

        return DB::transaction(function () use ($section, $user, $pending) {
            $website = $section->website;

            // Save the previous content into version history BEFORE replacing it.
            $this->websitePublishingService->saveVersionSnapshot(
                $website,
                $user,
                'section_regeneration',
                'Saved prior version before accepting AI regeneration of ' . $section->heading
            );

            $oldContent = is_array($section->content_json) ? $section->content_json : [];
            $newContent = is_array($pending['content'] ?? null) ? $pending['content'] : $oldContent;

            if (! empty($oldContent['image_ids']) && is_array($oldContent['image_ids'])) {
                $newContent['image_ids'] = $oldContent['image_ids'];
            }

            $section->update([
                'heading' => (string) ($pending['heading'] ?? $section->heading),
                'content_json' => $newContent,
                'pending_regeneration_json' => null,
                'pending_instruction' => null,
            ]);

            return $section->fresh();
        });
    }

    public function reject(WebsiteSection $section): WebsiteSection
    {
        $section->update([
            'pending_regeneration_json' => null,
            'pending_instruction' => null,
        ]);

        return $section->fresh();
    }
}

