<?php

namespace App\Services;

use App\Models\Business;
use App\Models\BusinessSource;
use Illuminate\Support\Carbon;

class WebResearchService
{
    public function __construct(
        private readonly UrlSafetyService $urlSafetyService,
        private readonly GeminiService $geminiService,
        private readonly TavilySearchService $tavilySearchService,
        private readonly BusinessFactExtractionService $factExtractionService,
        private readonly FactVerificationService $factVerificationService,
    ) {
    }

    /**
     * Execute full traceable research across website link, social links, Google Business, and live web search.
     *
     * @return array{sources_processed: int, facts_extracted: int, blocked_sources: list<string>, errors: list<string>}
     */
    public function researchBusiness(Business $business): array
    {
        $sourcesProcessed = 0;
        $factsExtracted = 0;
        $blockedSources = [];
        $errors = [];

        if ($business->website_url) {
            $res = $this->fetchPublicUrlSource($business, $business->website_url, BusinessSource::TYPE_EXISTING_WEBSITE, 'Existing Website');
            $sourcesProcessed++;
            $factsExtracted += $res['facts_created'];
            if ($res['blocked']) {
                $blockedSources[] = $res['label'];
            }
            if ($res['error']) {
                $errors[] = $res['error'];
            }
        }

        $socialLinks = array_filter([
            'Instagram' => $business->instagram_url,
            'Facebook' => $business->facebook_url,
            'LinkedIn' => $business->linkedin_url,
        ]);

        foreach ($business->other_social_links ?? [] as $idx => $link) {
            if (is_string($link) && trim($link) !== '') {
                $socialLinks['Social Link #' . ($idx + 1)] = trim($link);
            }
        }

        foreach ($socialLinks as $label => $url) {
            $res = $this->fetchPublicUrlSource($business, $url, BusinessSource::TYPE_SOCIAL_LINK, $label, isSocial: true);
            $sourcesProcessed++;
            $factsExtracted += $res['facts_created'];
            if ($res['blocked']) {
                $blockedSources[] = "{$label} ({$url})";
            }
            if ($res['error']) {
                $errors[] = $res['error'];
            }
        }

        if ($business->google_business_url) {
            $res = $this->processGoogleBusinessUrl($business, $business->google_business_url);
            $sourcesProcessed++;
            $factsExtracted += $res['facts_created'];
            if ($res['blocked']) {
                $blockedSources[] = 'Google Business Listing';
            }
            if ($res['error']) {
                $errors[] = $res['error'];
            }
        }

        $searchRes = $this->performGroundedWebSearch($business);
        $sourcesProcessed++;
        $factsExtracted += $searchRes['facts_created'];
        if ($searchRes['error']) {
            $errors[] = $searchRes['error'];
        }

        $this->factVerificationService->reconcileConflicts($business);

        return [
            'sources_processed' => $sourcesProcessed,
            'facts_extracted' => $factsExtracted,
            'blocked_sources' => $blockedSources,
            'errors' => $errors,
        ];
    }

    /**
     * @return array{facts_created: int, blocked: bool, label: string, error: string|null}
     */
    public function fetchPublicUrlSource(
        Business $business,
        string $url,
        string $sourceType,
        string $label,
        bool $isSocial = false
    ): array {
        $timeout = (int) config('services.web_research.timeout', 15);
        $fetch = $this->urlSafetyService->safeFetch($url, $timeout);

        $blocked = false;
        $status = BusinessSource::STATUS_FAILED;
        $errorMessage = $fetch['error'];
        $cleanText = null;
        $brandColors = [];
        $extractedImages = [];

        if ($fetch['success'] && is_string($fetch['body'])) {
            $body = $fetch['body'];
            if ($this->looksLikeLoginOrAntibotWall($body, $fetch['final_url'], $isSocial)) {
                $blocked = true;
                $status = BusinessSource::STATUS_BLOCKED;
                $errorMessage = 'Access restricted by login wall or anti-bot protection. Please enter details manually or upload supporting PDFs/screenshots.';
            } else {
                $cleanText = $this->extractReadableHtmlText($body);
                if (strlen($cleanText) < 40 && $isSocial) {
                    $blocked = true;
                    $status = BusinessSource::STATUS_BLOCKED;
                    $errorMessage = 'Social page requires login or JavaScript rendering to view details. Please provide details manually.';
                } else {
                    $status = $cleanText !== '' ? BusinessSource::STATUS_SUCCESS : BusinessSource::STATUS_PARTIAL;
                    $errorMessage = $cleanText === '' ? 'Page returned no readable text content.' : null;

                    if (! $isSocial && $sourceType === BusinessSource::TYPE_EXISTING_WEBSITE) {
                        $resolvedBaseUrl = (string) ($fetch['final_url'] ?: $url);
                        $brandColors = $this->extractBrandingColors($body);
                        $extractedImages = $this->extractPermittedWebsiteImages($body, $resolvedBaseUrl, $label);
                    }
                }
            }
        } elseif (in_array($fetch['status'], [401, 403, 429], true)) {
            $blocked = true;
            $status = BusinessSource::STATUS_BLOCKED;
            $errorMessage = "Source blocked automated access (HTTP {$fetch['status']}). Please provide missing details manually.";
        }

        $source = BusinessSource::updateOrCreate(
            [
                'business_id' => $business->id,
                'source_type' => $sourceType,
                'source_url' => $url,
            ],
            [
                'source_label' => $label,
                'retrieval_status' => $status,
                'retrieved_content' => $cleanText,
                'retrieval_metadata' => [
                    'http_status' => $fetch['status'],
                    'final_url' => $fetch['final_url'],
                    'content_type' => $fetch['content_type'],
                    'branding_colors' => $brandColors,
                    'extracted_images' => $extractedImages,
                ],
                'error_message' => $errorMessage,
                'retrieved_at' => Carbon::now(),
            ]
        );

        $factsCreated = 0;
        if ($status === BusinessSource::STATUS_SUCCESS && $cleanText) {
            $extract = $this->factExtractionService->extractFromSource($business, $source);
            $factsCreated = $extract['facts_created'];
        }

        return [
            'facts_created' => $factsCreated,
            'blocked' => $blocked,
            'label' => $label,
            'error' => $status === BusinessSource::STATUS_FAILED ? $errorMessage : null,
        ];
    }

    /**
     * @return array{facts_created: int, blocked: bool, error: string|null}
     */
    public function processGoogleBusinessUrl(Business $business, string $url): array
    {
        $identifiers = $this->parseGoogleMapsUrlIdentifiers($url);
        $timeout = (int) config('services.web_research.timeout', 15);
        $fetch = $this->urlSafetyService->safeFetch($url, $timeout);

        $status = BusinessSource::STATUS_BLOCKED;
        $blocked = true;
        $retrievedText = null;
        $errorMessage = 'Google Business / Maps listing content could not be retrieved directly (dynamic or restricted endpoint). Only URL identifiers were parsed.';

        if ($fetch['success'] && is_string($fetch['body']) && ! $this->looksLikeLoginOrAntibotWall($fetch['body'], $fetch['final_url'], true)) {
            $meta = $this->extractHtmlMeta($fetch['body']);
            $summary = trim(implode("\n", array_filter([
                $meta['title'] ? 'Listing Title: ' . $meta['title'] : null,
                $meta['description'] ? 'Listing Description: ' . $meta['description'] : null,
                ! empty($identifiers['place_query']) ? 'Parsed Place Identifier: ' . $identifiers['place_query'] : null,
            ])));

            if ($summary !== '' && ! str_contains(strtolower($meta['title'] ?? ''), 'before you continue')) {
                $status = BusinessSource::STATUS_PARTIAL;
                $blocked = false;
                $retrievedText = $summary;
                $errorMessage = 'Retrieved public listing metadata only; verify address, hours, and phone against owner records.';
            }
        }

        $source = BusinessSource::updateOrCreate(
            [
                'business_id' => $business->id,
                'source_type' => BusinessSource::TYPE_GOOGLE_BUSINESS,
                'source_url' => $url,
            ],
            [
                'source_label' => 'Google Business / Maps Listing',
                'retrieval_status' => $status,
                'retrieved_content' => $retrievedText,
                'retrieval_metadata' => [
                    'http_status' => $fetch['status'],
                    'parsed_identifiers' => $identifiers,
                ],
                'error_message' => $errorMessage,
                'retrieved_at' => Carbon::now(),
            ]
        );

        $factsCreated = 0;
        if ($retrievedText) {
            $extract = $this->factExtractionService->extractFromSource($business, $source);
            $factsCreated = $extract['facts_created'];
        }

        return [
            'facts_created' => $factsCreated,
            'blocked' => $blocked,
            'error' => null,
        ];
    }

    /**
     * @return array{facts_created: int, error: string|null}
     */
    public function performGroundedWebSearch(Business $business): array
    {
        $provider = strtolower((string) config('services.web_research.provider', 'tavily'));

        if ($provider === 'gemini') {
            $search = $this->geminiService->searchBusinessOnWeb($business);
            $sourceLabel = 'Live Web Search (Gemini Grounding)';
            $hasResults = $search['success'] && (trim((string) $search['summary']) !== '' || $search['chunks'] !== []);
            $discardedCount = 0;
        } else {
            $search = $this->tavilySearchService->searchBusiness($business);
            $sourceLabel = 'Live Web Search (Tavily)';
            $hasResults = (bool) ($search['has_results'] ?? false);
            $discardedCount = (int) ($search['discarded_irrelevant_count'] ?? 0);
        }

        $identityMeta = null;

        if (! $search['success']) {
            $status = BusinessSource::STATUS_FAILED;
            $errorMessage = $search['error'];
            $content = null;
        } elseif (! $hasResults) {
            $status = BusinessSource::STATUS_PARTIAL;
            $errorMessage = $discardedCount > 0
                ? "Tavily search ran, but {$discardedCount} unrelated result(s) were discarded because they did not match \"{$business->name}\". Identity remains unverified."
                : 'Web search completed, but no matching public web results were found for this business.';
            $content = null;
            $identityMeta = [
                'matched' => false,
                'confidence' => 'low',
                'reason' => $errorMessage,
            ];
        } else {
            $status = BusinessSource::STATUS_SUCCESS;
            $errorMessage = null;
            $content = $search['summary'];
        }

        $firstUrl = $search['chunks'][0]['url'] ?? null;

        $metadata = [
            'provider' => $provider,
            'queries' => $search['queries'],
            'grounding_chunks' => $search['chunks'],
            'results_count' => count($search['chunks']),
            'discarded_irrelevant_count' => $discardedCount,
        ];
        if ($identityMeta !== null) {
            $metadata['identity_match'] = $identityMeta;
        }

        $source = BusinessSource::updateOrCreate(
            [
                'business_id' => $business->id,
                'source_type' => BusinessSource::TYPE_WEB_SEARCH,
            ],
            [
                'source_url' => $firstUrl,
                'source_label' => $sourceLabel,
                'retrieval_status' => $status,
                'retrieved_content' => $content,
                'retrieval_metadata' => $metadata,
                'error_message' => $errorMessage,
                'retrieved_at' => Carbon::now(),
            ]
        );

        $factsCreated = 0;
        if ($status === BusinessSource::STATUS_SUCCESS && $content) {
            $extract = $this->factExtractionService->extractFromSource($business, $source);
            $factsCreated = $extract['facts_created'];

            if (! ($extract['identity_match']['matched'] ?? false)) {
                $reason = (string) ($extract['identity_match']['reason'] ?? 'Business identity could not be verified.');
                $source->update([
                    'retrieval_status' => BusinessSource::STATUS_PARTIAL,
                    'error_message' => "Identity unverified: {$reason}",
                ]);
                $errorMessage = $source->error_message;
            }
        }

        return [
            'facts_created' => $factsCreated,
            'error' => $errorMessage,
        ];
    }

    /**
     * @return array{place_query: string|null}
     */
    private function parseGoogleMapsUrlIdentifiers(string $url): array
    {
        $parts = parse_url($url);
        $placeQuery = null;

        if (! empty($parts['query'])) {
            parse_str($parts['query'], $qs);
            if (! empty($qs['q']) && is_string($qs['q'])) {
                $placeQuery = trim($qs['q']);
            }
        }

        if ($placeQuery === null && ! empty($parts['path']) && preg_match('#/maps/place/([^/]+)#', $parts['path'], $m)) {
            $placeQuery = trim(urldecode(str_replace('+', ' ', $m[1])));
        }

        return ['place_query' => $placeQuery];
    }

    private function looksLikeLoginOrAntibotWall(string $html, string $finalUrl, bool $isSocial): bool
    {
        $lowerUrl = strtolower($finalUrl);
        if (str_contains($lowerUrl, '/accounts/login') || str_contains($lowerUrl, '/login') || str_contains($lowerUrl, 'authwall') || str_contains($lowerUrl, 'checkpoint')) {
            return true;
        }

        $lowerBody = strtolower(substr($html, 0, 12000));
        $patterns = [
            'cf-browser-verification',
            'captcha',
            'verify you are human',
            'enable javascript and cookies',
            'access denied',
        ];
        if ($isSocial) {
            $patterns[] = 'log in to continue';
            $patterns[] = 'sign in to view';
            $patterns[] = 'join linkedin';
        }

        foreach ($patterns as $pattern) {
            if (str_contains($lowerBody, $pattern)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{title: string|null, description: string|null}
     */
    private function extractHtmlMeta(string $html): array
    {
        $title = null;
        $description = null;

        if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $m)) {
            $title = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }
        if (preg_match('/<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']*)["\']/is', $html, $m)
            || preg_match('/<meta[^>]+content=["\']([^"\']*)["\'][^>]+name=["\']description["\']/is', $html, $m)) {
            $description = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        return ['title' => $title, 'description' => $description];
    }

    private function extractReadableHtmlText(string $html): string
    {
        $meta = $this->extractHtmlMeta($html);
        $stripped = preg_replace('/<(script|style|noscript|svg|iframe)[^>]*>[\s\S]*?<\/\1>/i', ' ', $html);
        $text = strip_tags((string) $stripped);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[ \t]+/', ' ', $text);
        $text = preg_replace('/\R{3,}/', "\n\n", (string) $text);

        $parts = array_filter([
            $meta['title'] ? 'Page Title: ' . $meta['title'] : null,
            $meta['description'] ? 'Meta Description: ' . $meta['description'] : null,
            trim((string) $text),
        ]);

        return mb_substr(implode("\n\n", $parts), 0, 15000);
    }

    /**
     * Extract dominant non-neutral hex brand colors declared on the business's official website.
     *
     * @return list<string>
     */
    private function extractBrandingColors(string $html): array
    {
        $candidates = [];

        if (preg_match('/<meta[^>]+name=["\']theme-color["\'][^>]+content=["\'](#[0-9a-fA-F]{6})["\']/i', $html, $m)
            || preg_match('/<meta[^>]+content=["\'](#[0-9a-fA-F]{6})["\'][^>]+name=["\']theme-color["\']/i', $html, $m)) {
            $candidates[] = strtoupper($m[1]);
        }

        if (preg_match_all('/--(?:primary|brand|accent|theme)[a-z0-9_-]*\s*:\s*(#[0-9a-fA-F]{6})\b/i', $html, $varMatches)) {
            foreach ($varMatches[1] as $hex) {
                $candidates[] = strtoupper($hex);
            }
        }

        if (preg_match_all('/#([0-9a-fA-F]{6})\b/', substr($html, 0, 60000), $hexMatches)) {
            $freq = [];
            foreach ($hexMatches[1] as $hexBody) {
                $hex = '#' . strtoupper($hexBody);
                if (in_array($hex, ['#FFFFFF', '#000000', '#F8FAFC', '#F9FAFB', '#F3F4F6', '#E5E7EB', '#111827', '#1F2937', '#374151', '#6B7280'], true)) {
                    continue;
                }
                $freq[$hex] = ($freq[$hex] ?? 0) + 1;
            }
            arsort($freq);
            foreach (array_slice(array_keys($freq), 0, 5) as $hex) {
                $candidates[] = $hex;
            }
        }

        return array_values(array_slice(array_unique($candidates), 0, 4));
    }

    /**
     * Extract permitted public photograph URLs from an official business website (skipping noimageindex pages, icons, trackers, and unsafe hosts).
     *
     * @return list<array{image_url: string, alt_text: string, attribution_text: string, source_page_url: string, is_logo: bool}>
     */
    private function extractPermittedWebsiteImages(string $html, string $baseUrl, string $siteLabel): array
    {
        if (preg_match('/<meta[^>]+name=["\']robots["\'][^>]+content=["\'][^"\']*noimageindex/i', $html)) {
            return [];
        }

        $baseParts = parse_url($baseUrl);
        $baseHost = strtolower((string) ($baseParts['host'] ?? ''));
        $results = [];
        $seen = [];

        $addCandidate = function (string $rawUrl, string $alt, bool $isLogo = false) use (&$results, &$seen, $baseUrl, $baseHost, $siteLabel): void {
            if (count($results) >= 8) {
                return;
            }

            $resolved = $this->resolveAbsoluteUrl(trim(html_entity_decode($rawUrl, ENT_QUOTES | ENT_HTML5, 'UTF-8')), $baseUrl);
            if ($resolved === null || isset($seen[$resolved])) {
                return;
            }

            $lower = strtolower($resolved);
            if (str_starts_with($lower, 'data:')
                || preg_match('/\.(svg|ico|gif)(\?|$)/i', $lower)
                || preg_match('/(favicon|sprite|pixel|spacer|tracking|analytics|1x1|badge|emoji)/i', $lower)) {
                return;
            }

            $check = $this->urlSafetyService->validatePublicUrl($resolved, resolveDns: ! app()->runningUnitTests());
            if (! ($check['safe'] ?? false)) {
                return;
            }

            $imgHost = strtolower((string) (parse_url($resolved, PHP_URL_HOST) ?? ''));
            // Only reuse images hosted on the business's own domain (or CDN subdomain) or explicit meta preview images.
            if ($baseHost !== '' && $imgHost !== '' && $imgHost !== $baseHost && ! str_ends_with($imgHost, '.' . ltrim($baseHost, 'www.'))) {
                return;
            }

            $seen[$resolved] = true;
            $cleanAlt = trim(preg_replace('/\s+/', ' ', html_entity_decode($alt, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');

            $results[] = [
                'image_url' => $resolved,
                'alt_text' => $cleanAlt !== '' ? mb_substr($cleanAlt, 0, 180) : ($siteLabel . ' official photograph'),
                'attribution_text' => 'Official business website (' . ($baseHost ?: $siteLabel) . ')',
                'source_page_url' => $baseUrl,
                'is_logo' => $isLogo,
            ];
        };

        if (preg_match_all('/<meta[^>]+(?:property|name)=["\'](?:og:image|twitter:image)["\'][^>]+content=["\']([^"\']+)["\']/is', $html, $metaMatches)) {
            foreach ($metaMatches[1] as $src) {
                $addCandidate($src, $siteLabel . ' featured image', false);
            }
        }

        if (preg_match_all('/<img\b([^>]*)>/is', $html, $imgMatches)) {
            foreach (array_slice($imgMatches[1], 0, 30) as $attrs) {
                if (! preg_match('/\bsrc=["\']([^"\']+)["\']/i', $attrs, $srcMatch)) {
                    continue;
                }

                $alt = '';
                if (preg_match('/\balt=["\']([^"\']*)["\']/i', $attrs, $altMatch)) {
                    $alt = $altMatch[1];
                }

                if (preg_match('/\bwidth=["\']?(\d+)["\']?/i', $attrs, $wm) && (int) $wm[1] < 120) {
                    continue;
                }
                if (preg_match('/\bheight=["\']?(\d+)["\']?/i', $attrs, $hm) && (int) $hm[1] < 90) {
                    continue;
                }

                $isLogo = (bool) preg_match('/\b(logo|brand)\b/i', $attrs . ' ' . $srcMatch[1] . ' ' . $alt);
                $addCandidate($srcMatch[1], $alt, $isLogo);
            }
        }

        return $results;
    }

    private function resolveAbsoluteUrl(string $candidate, string $baseUrl): ?string
    {
        if ($candidate === '' || str_starts_with($candidate, '#') || str_starts_with(strtolower($candidate), 'javascript:')) {
            return null;
        }
        if (preg_match('#^https?://#i', $candidate)) {
            return $candidate;
        }

        $parts = parse_url($baseUrl);
        if (empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }

        $origin = $parts['scheme'] . '://' . $parts['host'] . (! empty($parts['port']) ? ':' . $parts['port'] : '');
        if (str_starts_with($candidate, '//')) {
            return $parts['scheme'] . ':' . $candidate;
        }
        if (str_starts_with($candidate, '/')) {
            return $origin . $candidate;
        }

        $basePath = (string) ($parts['path'] ?? '/');
        $dir = rtrim(str_replace('\\', '/', dirname($basePath)), '/');

        return $origin . ($dir !== '' ? $dir : '') . '/' . ltrim($candidate, './');
    }
}

