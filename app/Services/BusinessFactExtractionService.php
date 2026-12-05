<?php

namespace App\Services;

use App\Models\Business;
use App\Models\BusinessSource;
use App\Models\ExtractedFact;
use Illuminate\Support\Carbon;

class BusinessFactExtractionService
{
    public function __construct(
        private readonly GeminiService $geminiService,
    ) {
    }

    /**
     * Record owner-supplied form details as a traceable manual_form source and facts.
     */
    public function syncManualFormFacts(Business $business): BusinessSource
    {
        $summaryLines = array_filter([
            'Business Name: ' . $business->name,
            'City: ' . $business->city,
            $business->category ? 'Category: ' . $business->category : null,
            $business->description ? 'Description: ' . $business->description : null,
            $business->address ? 'Address: ' . $business->address : null,
            $business->phone ? 'Phone: ' . $business->phone : null,
            $business->email ? 'Email: ' . $business->email : null,
            $business->website_url ? 'Existing Website: ' . $business->website_url : null,
        ]);

        $source = BusinessSource::updateOrCreate(
            [
                'business_id' => $business->id,
                'source_type' => BusinessSource::TYPE_MANUAL_FORM,
            ],
            [
                'source_url' => null,
                'source_label' => 'Owner Business Information Form',
                'retrieval_status' => BusinessSource::STATUS_SUCCESS,
                'retrieved_content' => implode("\n", $summaryLines),
                'retrieval_metadata' => ['source' => 'owner_form'],
                'error_message' => null,
                'retrieved_at' => Carbon::now(),
            ]
        );

        $fieldMap = [
            'business_name' => ['Business Name', $business->name],
            'city' => ['City', $business->city],
            'category' => ['Business Category', $business->category],
            'description' => ['Business Description', $business->description],
            'address' => ['Address', $business->address],
            'phone' => ['Phone Number', $business->phone],
            'email' => ['Email Address', $business->email],
            'website_url' => ['Existing Website URL', $business->website_url],
        ];

        foreach ($fieldMap as $key => [$label, $value]) {
            $clean = is_string($value) ? trim($value) : '';
            $existing = ExtractedFact::where('business_id', $business->id)
                ->where('source_id', $source->id)
                ->where('fact_key', $key)
                ->first();

            if ($clean === '') {
                if ($existing) {
                    $existing->delete();
                }
                continue;
            }

            ExtractedFact::updateOrCreate(
                [
                    'business_id' => $business->id,
                    'source_id' => $source->id,
                    'fact_key' => $key,
                ],
                [
                    'fact_label' => $label,
                    'fact_value' => $clean,
                    'structured_value' => null,
                    'confidence_level' => 'high',
                    'verification_status' => ExtractedFact::STATUS_VERIFIED,
                    'verified_at' => Carbon::now(),
                ]
            );
        }

        return $source;
    }

    /**
     * Extract structured business facts from a retrieved source (PDF, image, webpage, or search results).
     *
     * @return array{facts_created: int, identity_match: array<string, mixed>, error: string|null}
     */
    public function extractFromSource(Business $business, BusinessSource $source): array
    {
        $content = trim((string) $source->retrieved_content);
        if ($content === '') {
            return ['facts_created' => 0, 'identity_match' => ['matched' => false, 'reason' => 'No content to extract.'], 'error' => null];
        }

        // First perform deterministic extraction for obvious contact details, then enrich via Gemini when configured.
        $extractedItems = [];
        $identityMatch = ['matched' => true, 'confidence' => 'high', 'reason' => 'Owner-uploaded or direct source'];

        if (in_array($source->source_type, [BusinessSource::TYPE_WEB_SEARCH, BusinessSource::TYPE_EXISTING_WEBSITE, BusinessSource::TYPE_GOOGLE_BUSINESS, BusinessSource::TYPE_SOCIAL_LINK], true)) {
            $identityCheck = $this->geminiService->verifyBusinessIdentity($business, $source);
            $identityMatch = $identityCheck;
            if (! ($identityCheck['matched'] ?? false)) {
                $source->update([
                    'retrieval_metadata' => array_merge($source->retrieval_metadata ?? [], ['identity_match' => $identityCheck]),
                ]);

                return [
                    'facts_created' => 0,
                    'identity_match' => $identityCheck,
                    'error' => null,
                ];
            }
        }

        $aiResult = $this->geminiService->extractFactsFromText($business, $source->source_label, $content);
        if ($aiResult['success'] && ! empty($aiResult['data']['facts'])) {
            $extractedItems = $aiResult['data']['facts'];
        } else {
            $extractedItems = $this->deterministicFallbackExtract($content);
        }

        $created = 0;
        foreach ($extractedItems as $item) {
            $factKey = $this->normalizeFactKey((string) ($item['fact_key'] ?? 'other'));
            $factLabel = trim((string) ($item['fact_label'] ?? ucwords(str_replace('_', ' ', $factKey))));
            $factValue = trim((string) ($item['fact_value'] ?? ''));

            if ($factValue === '') {
                continue;
            }

            $confidence = in_array($item['confidence'] ?? 'medium', ['high', 'medium', 'low'], true)
                ? $item['confidence']
                : 'medium';

            $status = $source->source_type === BusinessSource::TYPE_UPLOADED_IMAGE
                ? ExtractedFact::STATUS_NEEDS_CONFIRMATION
                : ExtractedFact::STATUS_EXTRACTED;

            ExtractedFact::updateOrCreate(
                [
                    'business_id' => $business->id,
                    'source_id' => $source->id,
                    'fact_key' => $factKey,
                    'fact_value' => substr($factValue, 0, 5000),
                ],
                [
                    'fact_label' => substr($factLabel, 0, 150),
                    'structured_value' => $item['structured_value'] ?? null,
                    'confidence_level' => $confidence,
                    'verification_status' => $status,
                ]
            );
            $created++;
        }

        return [
            'facts_created' => $created,
            'identity_match' => $identityMatch,
            'error' => $aiResult['success'] ? null : ($aiResult['error'] ?? null),
        ];
    }

    /**
     * Deterministic regex extraction fallback when Gemini API key is not configured or unavailable.
     *
     * @return list<array<string, mixed>>
     */
    public function deterministicFallbackExtract(string $text): array
    {
        $facts = [];

        if (preg_match_all('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $text, $emailMatches)) {
            foreach (array_unique(array_slice($emailMatches[0], 0, 3)) as $email) {
                $facts[] = [
                    'fact_key' => 'email',
                    'fact_label' => 'Email Address',
                    'fact_value' => trim($email),
                    'confidence' => 'medium',
                ];
            }
        }

        if (preg_match_all('/(?:\+?\d[\d\s\-().]{7,18}\d)/', $text, $phoneMatches)) {
            $seenDigits = [];
            foreach ($phoneMatches[0] as $rawPhone) {
                $digits = preg_replace('/\D+/', '', $rawPhone);
                if (strlen($digits) >= 8 && strlen($digits) <= 15 && ! isset($seenDigits[$digits])) {
                    $seenDigits[$digits] = true;
                    $facts[] = [
                        'fact_key' => 'phone',
                        'fact_label' => 'Phone Number',
                        'fact_value' => trim($rawPhone),
                        'confidence' => 'medium',
                    ];
                    if (count($seenDigits) >= 3) {
                        break;
                    }
                }
            }
        }

        $priceLines = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) as $line) {
            $line = trim($line);
            if ($line !== '' && preg_match('/(?:₹|Rs\.?|INR|\$|USD|EUR|£)\s*\d+(?:[.,]\d{1,2})?/i', $line)) {
                $priceLines[] = $line;
                if (count($priceLines) >= 15) {
                    break;
                }
            }
        }
        if ($priceLines !== []) {
            $facts[] = [
                'fact_key' => 'prices',
                'fact_label' => 'Services & Prices',
                'fact_value' => implode("\n", $priceLines),
                'structured_value' => ['items' => $priceLines],
                'confidence' => 'medium',
            ];
        }

        if (preg_match('/(?:open|hours|timings?)[:\s\-]+([^\r\n]{5,120})/i', $text, $hoursMatch)) {
            $facts[] = [
                'fact_key' => 'opening_hours',
                'fact_label' => 'Opening Hours',
                'fact_value' => trim($hoursMatch[1]),
                'confidence' => 'low',
            ];
        }

        return $facts;
    }

    private function normalizeFactKey(string $key): string
    {
        $normalized = strtolower(trim(preg_replace('/[^a-zA-Z0-9_]+/', '_', $key), '_'));

        return match ($normalized) {
            'name', 'title' => 'business_name',
            'phone_number', 'telephone', 'mobile', 'contact_number' => 'phone',
            'email_address' => 'email',
            'location', 'street_address' => 'address',
            'hours', 'timings', 'business_hours' => 'opening_hours',
            'menu', 'products', 'courses', 'offerings' => 'services',
            'pricing', 'price_list', 'rates' => 'prices',
            'about', 'summary' => 'description',
            default => $normalized !== '' ? substr($normalized, 0, 100) : 'other',
        };
    }
}

