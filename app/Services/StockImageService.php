<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class StockImageService
{
    /**
     * Retrieve royalty-free or Creative Commons / Public Domain stock photographs for a query,
     * applying strict metadata, visual type, quality, and topic-relevance checks so unrelated
     * historical prints, wildlife, logos, or competing storefronts are never returned.
     *
     * @param array{
     *   must_match_any?: list<string>,
     *   avoid_terms?: list<string>,
     *   preferred_terms?: list<string>
     * } $relevanceCriteria
     *
     * @return array{
     *   success: bool,
     *   provider: string|null,
     *   images: list<array{
     *     image_url: string,
     *     thumbnail_url: string,
     *     alt_text: string,
     *     provider: string,
     *     license: string,
     *     attribution_text: string,
     *     source_page_url: string
     *   }>,
     *   error: string|null
     * }
     */
    public function searchImages(string $query, int $limit = 3, array $relevanceCriteria = []): array
    {
        if (! config('services.stock_images.enabled', true)) {
            return ['success' => false, 'provider' => null, 'images' => [], 'error' => 'Stock image retrieval is disabled.'];
        }

        $cleanQuery = trim((string) preg_replace('/\s+/', ' ', $query));
        if ($cleanQuery === '') {
            return ['success' => false, 'provider' => null, 'images' => [], 'error' => 'Empty stock image query.'];
        }

        $safeLimit = max(1, min(10, $limit));
        $normalizedCriteria = $this->normalizeCriteria($cleanQuery, $relevanceCriteria);
        $cacheKey = 'stock_images:v2:' . sha1(
            mb_strtolower($cleanQuery)
            . '|' . $safeLimit
            . '|' . json_encode($normalizedCriteria)
            . '|' . (string) config('services.stock_images.pexels_api_key', '')
            . '|' . (string) config('services.stock_images.unsplash_access_key', '')
        );

        $cached = Cache::get($cacheKey);
        if (is_array($cached) && ($cached['success'] ?? false) === true && ! empty($cached['images'])) {
            return $cached;
        }

        $result = null;

        $pexelsKey = trim((string) config('services.stock_images.pexels_api_key'));
        if ($pexelsKey !== '') {
            $res = $this->searchPexels($cleanQuery, $safeLimit, $pexelsKey, $normalizedCriteria);
            if ($res['success'] && $res['images'] !== []) {
                $result = $res;
            }
        }

        if ($result === null) {
            $unsplashKey = trim((string) config('services.stock_images.unsplash_access_key'));
            if ($unsplashKey !== '') {
                $res = $this->searchUnsplash($cleanQuery, $safeLimit, $unsplashKey, $normalizedCriteria);
                if ($res['success'] && $res['images'] !== []) {
                    $result = $res;
                }
            }
        }

        if ($result === null) {
            $result = $this->searchWikimediaCommons($cleanQuery, $safeLimit, $normalizedCriteria);
        }

        if (($result['success'] ?? false) === true && ! empty($result['images'])) {
            Cache::put($cacheKey, $result, now()->addHours(6));
        }

        return $result;
    }

    /**
     * @param array{must_match_any: list<string>, avoid_terms: list<string>, preferred_terms: list<string>} $criteria
     * @return array{success: bool, provider: string, images: list<array<string, string>>, error: string|null}
     */
    private function searchPexels(string $query, int $limit, string $apiKey, array $criteria): array
    {
        $timeout = max(5, (int) config('services.stock_images.timeout', 12));

        try {
            $response = Http::withHeaders([
                'Authorization' => $apiKey,
            ])->timeout($timeout)->get('https://api.pexels.com/v1/search', [
                'query' => $query,
                'per_page' => max(4, min(15, $limit * 3)),
                'orientation' => 'landscape',
            ]);
        } catch (\Throwable $e) {
            Log::warning('Pexels stock search exception', ['message' => $e->getMessage()]);

            return ['success' => false, 'provider' => 'pexels', 'images' => [], 'error' => 'Unable to reach Pexels API.'];
        }

        if (! $response->successful()) {
            return ['success' => false, 'provider' => 'pexels', 'images' => [], 'error' => 'Pexels API returned HTTP ' . $response->status()];
        }

        $scored = [];
        foreach ($response->json('photos', []) as $photo) {
            $url = (string) data_get($photo, 'src.large');
            $thumb = (string) data_get($photo, 'src.medium', $url);
            $photographer = trim((string) ($photo['photographer'] ?? 'Pexels Contributor'));
            $pageUrl = (string) ($photo['url'] ?? 'https://www.pexels.com');
            $alt = trim((string) ($photo['alt'] ?? ''));
            if ($url === '') {
                continue;
            }

            $score = $this->scoreCandidateRelevance($alt !== '' ? $alt : $query, $criteria, allowMissingMetadataFallback: $alt === '');
            if ($score < 1) {
                continue;
            }

            $scored[] = [
                'score' => $score,
                'data' => [
                    'image_url' => $url,
                    'thumbnail_url' => $thumb,
                    'alt_text' => $alt ?: $query,
                    'provider' => 'pexels',
                    'license' => 'Pexels License (Free for commercial use)',
                    'attribution_text' => "Illustrative stock photo by {$photographer} on Pexels",
                    'source_page_url' => $pageUrl,
                ],
            ];
        }

        usort($scored, fn ($a, $b) => $b['score'] <=> $a['score']);
        $images = array_slice(array_column($scored, 'data'), 0, $limit);

        return [
            'success' => $images !== [],
            'provider' => 'pexels',
            'images' => $images,
            'error' => $images === [] ? 'No relevant Pexels photos matched the query.' : null,
        ];
    }

    /**
     * @param array{must_match_any: list<string>, avoid_terms: list<string>, preferred_terms: list<string>} $criteria
     * @return array{success: bool, provider: string, images: list<array<string, string>>, error: string|null}
     */
    private function searchUnsplash(string $query, int $limit, string $accessKey, array $criteria): array
    {
        $timeout = max(5, (int) config('services.stock_images.timeout', 12));

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Client-ID ' . $accessKey,
            ])->timeout($timeout)->get('https://api.unsplash.com/search/photos', [
                'query' => $query,
                'per_page' => max(4, min(15, $limit * 3)),
                'orientation' => 'landscape',
            ]);
        } catch (\Throwable $e) {
            Log::warning('Unsplash stock search exception', ['message' => $e->getMessage()]);

            return ['success' => false, 'provider' => 'unsplash', 'images' => [], 'error' => 'Unable to reach Unsplash API.'];
        }

        if (! $response->successful()) {
            return ['success' => false, 'provider' => 'unsplash', 'images' => [], 'error' => 'Unsplash API returned HTTP ' . $response->status()];
        }

        $scored = [];
        foreach ($response->json('results', []) as $photo) {
            $url = (string) data_get($photo, 'urls.regular');
            $thumb = (string) data_get($photo, 'urls.small', $url);
            $author = trim((string) data_get($photo, 'user.name', 'Unsplash Contributor'));
            $pageUrl = (string) data_get($photo, 'links.html', 'https://unsplash.com');
            $alt = trim((string) ($photo['alt_description'] ?? $photo['description'] ?? ''));
            if ($url === '') {
                continue;
            }

            $score = $this->scoreCandidateRelevance($alt !== '' ? $alt : $query, $criteria, allowMissingMetadataFallback: $alt === '');
            if ($score < 1) {
                continue;
            }

            $scored[] = [
                'score' => $score,
                'data' => [
                    'image_url' => $url,
                    'thumbnail_url' => $thumb,
                    'alt_text' => $alt ?: $query,
                    'provider' => 'unsplash',
                    'license' => 'Unsplash License (Free to use)',
                    'attribution_text' => "Illustrative stock photo by {$author} on Unsplash",
                    'source_page_url' => $pageUrl,
                ],
            ];
        }

        usort($scored, fn ($a, $b) => $b['score'] <=> $a['score']);
        $images = array_slice(array_column($scored, 'data'), 0, $limit);

        return [
            'success' => $images !== [],
            'provider' => 'unsplash',
            'images' => $images,
            'error' => $images === [] ? 'No relevant Unsplash photos matched the query.' : null,
        ];
    }

    /**
     * Query Wikimedia Commons API for openly licensed photographs (CC0, Public domain, CC BY, CC BY-SA)
     * and filter out non-photographic prints, wildlife, vintage ads, unrelated locations, and off-topic results.
     *
     * @param array{must_match_any: list<string>, avoid_terms: list<string>, preferred_terms: list<string>} $criteria
     * @return array{success: bool, provider: string, images: list<array<string, string>>, error: string|null}
     */
    private function searchWikimediaCommons(string $query, int $limit, array $criteria): array
    {
        $timeout = max(5, (int) config('services.stock_images.timeout', 12));

        try {
            $response = Http::withHeaders([
                'User-Agent' => 'AIBuildsMyWebsite/1.0 (https://localhost; support@example.com)',
            ])->timeout($timeout)->get('https://commons.wikimedia.org/w/api.php', [
                'action' => 'query',
                'format' => 'json',
                'generator' => 'search',
                'gsrsearch' => 'filetype:bitmap ' . $query,
                'gsrnamespace' => 6,
                'gsrlimit' => max(8, min(25, $limit * 6)),
                'prop' => 'imageinfo',
                'iiprop' => 'url|extmetadata|mime|size',
                'iiurlwidth' => 1000,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Wikimedia Commons search exception', ['message' => $e->getMessage()]);

            return ['success' => false, 'provider' => 'wikimedia_commons', 'images' => [], 'error' => 'Unable to reach Wikimedia Commons image API.'];
        }

        if (! $response->successful()) {
            return ['success' => false, 'provider' => 'wikimedia_commons', 'images' => [], 'error' => 'Wikimedia Commons returned HTTP ' . $response->status()];
        }

        $pages = $response->json('query.pages', []);
        if (! is_array($pages) || $pages === []) {
            return ['success' => false, 'provider' => 'wikimedia_commons', 'images' => [], 'error' => 'No openly licensed images found for query.'];
        }

        $scored = [];
        foreach ($pages as $page) {
            $ii = $page['imageinfo'][0] ?? null;
            if (! is_array($ii)) {
                continue;
            }

            $mime = strtolower((string) ($ii['mime'] ?? ''));
            if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                continue;
            }

            $width = (int) ($ii['width'] ?? 0);
            $height = (int) ($ii['height'] ?? 0);
            if ($width < 500 || $height < 350) {
                continue;
            }

            $ratio = $width / max(1, $height);
            if ($ratio < 0.6 || $ratio > 2.6) {
                continue;
            }

            $meta = $ii['extmetadata'] ?? [];
            $licenseRaw = trim(strip_tags((string) data_get($meta, 'LicenseShortName.value', '')));
            if (! $this->isPermittedCommercialLicense($licenseRaw)) {
                continue;
            }

            $imageUrl = (string) ($ii['thumburl'] ?? $ii['url'] ?? '');
            $pageUrl = (string) ($ii['descriptionurl'] ?? 'https://commons.wikimedia.org');
            if ($imageUrl === '') {
                continue;
            }

            $title = (string) ($page['title'] ?? '');
            $description = trim(strip_tags((string) data_get($meta, 'ImageDescription.value', '')));
            $objectName = trim(strip_tags((string) data_get($meta, 'ObjectName.value', '')));
            $categories = trim(strip_tags((string) data_get($meta, 'Categories.value', '')));
            $metadataText = trim("{$title} {$objectName} {$description} {$categories}");

            $score = $this->scoreCandidateRelevance($metadataText, $criteria, allowMissingMetadataFallback: false);
            if ($score < 1) {
                continue;
            }

            $artist = trim(strip_tags((string) data_get($meta, 'Artist.value', 'Wikimedia Contributor')));
            $artist = preg_replace('/\s+/', ' ', $artist) ?: 'Wikimedia Contributor';
            $artist = mb_substr($artist, 0, 120);

            $cleanDesc = preg_replace('/\s+/', ' ', $description);
            $alt = $cleanDesc !== '' && strlen($cleanDesc) > 5
                ? mb_substr($cleanDesc, 0, 180)
                : mb_substr($query . ' (illustrative stock photo)', 0, 180);

            $scored[] = [
                'score' => $score,
                'data' => [
                    'image_url' => $imageUrl,
                    'thumbnail_url' => $imageUrl,
                    'alt_text' => $alt,
                    'provider' => 'wikimedia_commons',
                    'license' => $licenseRaw,
                    'attribution_text' => "Illustrative photo by {$artist} via Wikimedia Commons ({$licenseRaw})",
                    'source_page_url' => $pageUrl,
                ],
            ];
        }

        usort($scored, fn ($a, $b) => $b['score'] <=> $a['score']);
        $images = array_slice(array_column($scored, 'data'), 0, $limit);

        return [
            'success' => $images !== [],
            'provider' => 'wikimedia_commons',
            'images' => $images,
            'error' => $images === [] ? 'No suitably relevant and licensed photos found for query.' : null,
        ];
    }

    /**
     * @param array<string, mixed> $criteria
     * @return array{must_match_any: list<string>, avoid_terms: list<string>, preferred_terms: list<string>}
     */
    private function normalizeCriteria(string $query, array $criteria): array
    {
        $must = array_values(array_filter(array_map(
            fn ($v) => mb_strtolower(trim((string) $v)),
            is_array($criteria['must_match_any'] ?? null) ? $criteria['must_match_any'] : []
        )));

        if ($must === []) {
            $stopWords = ['the', 'and', 'for', 'with', 'from', 'into', 'photo', 'image', 'picture', 'stock', 'modern', 'professional', 'best'];
            foreach (preg_split('/[^a-zA-Z0-9]+/', mb_strtolower($query)) ?: [] as $token) {
                if (strlen($token) >= 3 && ! in_array($token, $stopWords, true)) {
                    $must[] = $token;
                }
            }
            $must = array_values(array_unique($must));
        }

        $avoid = array_values(array_filter(array_map(
            fn ($v) => mb_strtolower(trim((string) $v)),
            is_array($criteria['avoid_terms'] ?? null) ? $criteria['avoid_terms'] : []
        )));

        $preferred = array_values(array_filter(array_map(
            fn ($v) => mb_strtolower(trim((string) $v)),
            is_array($criteria['preferred_terms'] ?? null) ? $criteria['preferred_terms'] : []
        )));

        return [
            'must_match_any' => $must,
            'avoid_terms' => $avoid,
            'preferred_terms' => $preferred,
        ];
    }

    /**
     * Score candidate image metadata; return <= 0 to reject irrelevant, historical, animal, diagram, or competing-brand artifacts.
     *
     * @param array{must_match_any: list<string>, avoid_terms: list<string>, preferred_terms: list<string>} $criteria
     */
    private function scoreCandidateRelevance(string $rawText, array $criteria, bool $allowMissingMetadataFallback = false): int
    {
        $text = ' ' . mb_strtolower(str_replace(['_', '-', ',', '|', '.'], ' ', $rawText)) . ' ';

        // Reject historical etchings, old ads, wildlife, maps, logos, icons, screenshots, and unrelated geographic shopfronts
        $globalRejectTerms = [
            '15th century', '16th century', '17th century', '18th century', '19th century',
            ' 188', ' 189', ' 190', ' 191', ' 192', ' 193', ' 194', ' 195',
            'advertisment', 'advertisement', 'engraving', 'etching', 'woodcut', 'lithograph',
            'manuscript', 'postage stamp', 'postal card', 'postcard', 'newspaper', 'brochure scan',
            'diagram', 'flowchart', 'coat of arms', 'flag of', 'map of', 'locator map',
            'screenshot', 'wikipedia', 'wikidata', 'vector graphic', 'clipart',
            'jabiru', 'heron', 'stork', 'nest', 'babies', 'wildlife', 'ornithology', 'bird ', 'birds ',
            'butterfly', 'beetle', 'insect', 'spider', 'fungus', 'mushroom',
            'cemetery', 'grave', 'tomb', 'funeral', 'monument', 'statue of', 'cathedral',
            'geograph org uk', 'cromer', 'damascus', 'syria', 'scharnstein', 'almtaler', 'betty s burgers',
        ];

        foreach ($globalRejectTerms as $bad) {
            if (str_contains($text, $bad)) {
                return -100;
            }
        }

        foreach ($criteria['avoid_terms'] as $avoid) {
            if ($avoid !== '' && str_contains($text, $avoid)) {
                return -50;
            }
        }

        if ($allowMissingMetadataFallback) {
            return 1;
        }

        $matchCount = 0;
        foreach ($criteria['must_match_any'] as $required) {
            if ($required !== '' && str_contains($text, $required)) {
                $matchCount++;
            }
        }

        if ($criteria['must_match_any'] !== [] && $matchCount === 0) {
            return 0;
        }

        $score = $matchCount * 10;

        foreach ($criteria['preferred_terms'] as $pref) {
            if ($pref !== '' && str_contains($text, $pref)) {
                $score += 4;
            }
        }

        if (str_contains($text, 'illustrative stock') || str_contains($text, 'photo') || str_contains($text, 'food') || str_contains($text, 'interior')) {
            $score += 1;
        }

        return $score;
    }

    private function isPermittedCommercialLicense(string $license): bool
    {
        if ($license === '') {
            return false;
        }

        $upper = strtoupper($license);
        if (str_contains($upper, 'NC') || str_contains($upper, 'ND') || str_contains($upper, 'FAIR USE')) {
            return false;
        }

        return str_contains($upper, 'CC0')
            || str_contains($upper, 'PUBLIC DOMAIN')
            || str_contains($upper, 'CC BY')
            || str_contains($upper, 'CC-BY');
    }
}
